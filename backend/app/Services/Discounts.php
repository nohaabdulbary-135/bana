<?php

namespace App\Services;

use App\Models\Discount;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Running percentage discounts applied to prices as the customer sees and pays them. Discounts never stack:
 * the largest one that covers an option wins.
 */
class Discounts
{
    /**
     * Put today's prices on the product's loaded variants, in memory only (never save them afterwards).
     * Works from the stored values, so calling it twice changes nothing.
     */
    public function apply(Product $product, ?ProductVariant $variant = null): void
    {
        foreach ($variant ? [$variant] : $product->variants as $option) {
            $price = (int) $option->getRawOriginal('price');
            $before = $option->getRawOriginal('compare_at_price');
            $reduced = $before !== null && $before > $price;

            $percent = $this->running()
                ->filter(fn (Discount $discount): bool => $discount->covers($product) && ($discount->include_discounted || ! $reduced))
                ->max('percent');

            if ($percent) {
                $option->price = intdiv($price * (100 - $percent), 100);
                $option->compare_at_price = $reduced ? (int) $before : $price;
            }
        }
    }

    /**
     * Widen an «on sale» condition with the products a running discount covers.
     *
     * @param  Builder<Product>  $query
     */
    public function orCovered(Builder $query): void
    {
        foreach ($this->running() as $discount) {
            $query->orWhere(function (Builder $covered) use ($discount): void {
                $covered->whereHas('variants', fn (Builder $v) => $v->where('is_active', true));
                $discount->constrain($covered);
            });
        }
    }

    /**
     * A variant's price after discounts, for sorting a products query (used inside its variants subquery).
     * Only integers and the fixed product kinds reach the SQL.
     */
    public function sortPrice(): string|Expression
    {
        $cases = '';
        foreach ($this->running()->sortByDesc('percent') as $discount) {
            $when = [];
            if ($discount->kinds) {
                $when[] = "products.kind in ('".implode("','", array_intersect($discount->kinds, array_keys(Product::KINDS)))."')";
            }
            if ($discount->brand_ids) {
                $when[] = 'products.brand_id in ('.implode(',', array_map('intval', $discount->brand_ids)).')';
            }
            if ($discount->product_ids) {
                $when[] = 'products.id in ('.implode(',', array_map('intval', $discount->product_ids)).')';
            }
            if (! $discount->include_discounted) {
                $when[] = '(product_variants.compare_at_price is null or product_variants.compare_at_price <= product_variants.price)';
            }
            $cases .= ' when '.($when ? implode(' and ', $when) : '1 = 1').' then '.(100 - (int) $discount->percent);
        }

        return $cases === '' ? 'price' : DB::raw("product_variants.price * (case{$cases} else 100 end)");
    }

    /**
     * @return Collection<int, Discount>
     */
    private function running(): Collection
    {
        // Once per request: a product list asks for every card.
        $attributes = request()->attributes;
        if (! $attributes->has('discounts')) {
            $attributes->set('discounts', Discount::query()->running()->get());
        }

        return $attributes->get('discounts');
    }
}

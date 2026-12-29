<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Discounts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Product card: the first variant with an image is the cover; the price shown is the lowest variant price.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Running discounts first: every price below is then what the customer pays today.
        app(Discounts::class)->apply($this->resource);
        $variants = ProductVariantResource::collection($this->listedVariants())->resolve($request);
        $cheapest = $this->variants->sortBy('price')->first();
        $cheapestDiscount = $this->discountPercent($cheapest?->price, $cheapest?->compare_at_price);
        // A reduction on any option counts, so whatever the offers filter lists also carries the badge.
        $discountPercent = $this->variants
            ->map(fn (ProductVariant $variant): ?int => $this->discountPercent($variant->price, $variant->compare_at_price))
            ->max();

        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'name' => $this->name,
            'slug' => $this->slug,
            'brand' => [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
            ],
            'category_slugs' => $this->categories->pluck('slug')->values(),
            'image_url' => collect($variants)->pluck('image_url')->filter()->first(),
            'thumb_url' => collect($variants)->pluck('thumb_url')->filter()->first(),
            'price' => $cheapest?->price,
            // The struck-through price must belong to the price shown.
            'compare_at_price' => $cheapestDiscount ? $cheapest->compare_at_price : null,
            'discount_percent' => $discountPercent,
            // Display order of the card badges; labels and styles live in the app.
            'badges' => array_values(array_filter([
                $discountPercent ? 'sale' : null,
                $this->is_new ? 'new' : null,
                $this->is_bestseller ? 'bestseller' : null,
            ])),
            // Sold out products stay listed; the app says they are coming back.
            'in_stock' => $this->variants->contains(fn (ProductVariant $variant): bool => (int) $variant->stock_total > 0),
            'variants' => $variants,
        ];
    }

    /**
     * A card only needs one variant per color: a contact lens may have a hundred powers of each.
     *
     * @return Collection<int, ProductVariant>
     */
    protected function listedVariants(): Collection
    {
        return $this->kind === 'contact' ? $this->variants->unique('color_name')->values() : $this->variants;
    }

    /**
     * Whole-number discount, or null when there is no real reduction.
     */
    private function discountPercent(?int $price, ?int $compareAt): ?int
    {
        if (! $price || ! $compareAt || $compareAt <= $price) {
            return null;
        }

        return (int) round(($compareAt - $price) / $compareAt * 100);
    }
}

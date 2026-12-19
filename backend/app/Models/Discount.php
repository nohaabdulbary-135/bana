<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A percentage off many products at once, for a period. Stored prices are never changed: the discount is
 * worked out when a price is read (App\Services\Discounts), so it ends by itself.
 */
#[Fillable(['name', 'percent', 'starts_on', 'ends_on', 'kinds', 'brand_ids', 'product_ids', 'include_discounted', 'is_active'])]
class Discount extends Model
{
    protected $attributes = ['include_discounted' => false, 'is_active' => true];

    /**
     * Running today, in the business's timezone.
     *
     * @param  Builder<Discount>  $query
     */
    public function scopeRunning(Builder $query): void
    {
        $today = CarbonImmutable::now(config('bana.timezone'))->toDateString();

        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today));
    }

    public function covers(Product $product): bool
    {
        return (! $this->kinds || in_array($product->kind, $this->kinds, true))
            && (! $this->brand_ids || in_array($product->brand_id, array_map('intval', $this->brand_ids), true))
            && (! $this->product_ids || in_array($product->id, array_map('intval', $this->product_ids), true));
    }

    /**
     * The same rule as covers(), for a products query.
     *
     * @param  Builder<Product>  $query
     */
    public function constrain(Builder $query): void
    {
        $query->when($this->kinds, fn (Builder $q) => $q->whereIn('products.kind', $this->kinds))
            ->when($this->brand_ids, fn (Builder $q) => $q->whereIn('products.brand_id', $this->brand_ids))
            ->when($this->product_ids, fn (Builder $q) => $q->whereIn('products.id', $this->product_ids));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'percent' => 'integer', 'include_discounted' => 'boolean', 'is_active' => 'boolean',
            'starts_on' => 'date', 'ends_on' => 'date', 'kinds' => 'array', 'brand_ids' => 'array', 'product_ids' => 'array',
        ];
    }
}

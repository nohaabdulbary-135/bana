<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A frame model; colors/SKUs live in its variants.
 */
#[Fillable([
    'brand_id', 'name', 'slug', 'description', 'shape', 'material',
    'lens_width', 'bridge_width', 'temple_length', 'is_new', 'is_bestseller', 'is_active',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order');
    }

    /**
     * Order lines and stock holds keep their variant (restrictOnDelete), so such a product can only be deactivated.
     */
    public function hasOrderHistory(): bool
    {
        $variantIds = ProductVariant::query()->where('product_id', $this->getKey())->select('id');

        return OrderItem::query()->whereIn('product_variant_id', $variantIds)->exists()
            || StockHold::query()->whereIn('product_variant_id', $variantIds)->exists();
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->whereHas('brand', fn (Builder $brand) => $brand->where('is_active', true));
    }

    /**
     * Products the customer app may show: active, with an active brand and at least one active variant.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeListable(Builder $query): void
    {
        $query->active()->whereHas('variants', fn (Builder $variant) => $variant->where('is_active', true));
    }

    /**
     * Eager-loads what a product card (ProductResource) renders: only active categories and variants.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeWithCardRelations(Builder $query): void
    {
        $safety = Setting::safetyStock();

        $query->with([
            'brand',
            'categories' => fn ($categories) => $categories->active(),
            'variants' => fn (HasMany $variants) => $variants->where('is_active', true)->withSum(
                // Only branches holding more than the safety stock count, so the app never shows a color it cannot sell.
                ['stocks as stock_total' => fn (Builder $stock) => $stock->where('quantity', '>', $safety)->whereHas('branch', fn (Builder $branch) => $branch->active())],
                'quantity',
            ),
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_new' => 'boolean',
            'is_bestseller' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}

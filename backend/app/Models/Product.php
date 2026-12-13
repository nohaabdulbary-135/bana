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
 * A frame model, contact lens or accessory (`kind`); colors, powers and SKUs live in its variants.
 */
#[Fillable([
    'kind', 'wear_period', 'lens_design', 'pack_size', 'brand_id', 'name', 'slug', 'description', 'shape', 'material',
    'lens_width', 'bridge_width', 'temple_length', 'is_new', 'is_bestseller', 'is_active',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    public const KINDS = ['frame' => 'إطار', 'contact' => 'عدسة لاصقة', 'accessory' => 'محلول أو ملحق'];

    public const WEAR_PERIODS = ['daily' => 'يومية', 'biweekly' => 'أسبوعان', 'monthly' => 'شهرية', 'quarterly' => 'ثلاثة أشهر', 'yearly' => 'سنوية'];

    public const LENS_DESIGNS = ['sphere' => 'قصر وطول النظر (أو ملونة)', 'toric' => 'انحراف (Toric)', 'multifocal' => 'متعددة البؤر'];

    protected $attributes = ['kind' => 'frame'];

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
                // Only branches with more than the safety stock left after open orders count, so the app never
                // shows a color it cannot sell.
                ['stocks as stock_total' => fn (Builder $stock) => $stock->whereRaw(
                    'quantity - (select coalesce(sum(h.quantity), 0) from stock_holds h where h.product_variant_id = branch_stock.product_variant_id'
                    .' and h.branch_id = branch_stock.branch_id and h.released_at is null) > ?',
                    [$safety],
                )->whereHas('branch', fn (Builder $branch) => $branch->active())],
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
            'pack_size' => 'integer',
            'is_new' => 'boolean',
            'is_bestseller' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}

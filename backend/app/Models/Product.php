<?php

namespace App\Models;

use Closure;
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
     * Narrows variants (or their stock sum) to what can be sold now: more than the safety stock in an active branch.
     */
    public static function sellableStock(): Closure
    {
        $safety = Setting::safetyStock();

        return fn (Builder $stock) => $stock->where('quantity', '>', $safety)->whereHas('branch', fn (Builder $branch) => $branch->active());
    }

    /**
     * Products the customer app may show: active, with an active brand and at least one active variant. Contact lenses
     * and accessories must also have something in stock, so they disappear when sold out and return when restocked.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeListable(Builder $query): void
    {
        $sellable = self::sellableStock();

        $query->active()->where(fn (Builder $shelf) => $shelf
            ->where(fn (Builder $frame) => $frame->where('kind', 'frame')->whereHas('variants', fn (Builder $variant) => $variant->where('is_active', true)))
            ->orWhere(fn (Builder $other) => $other->where('kind', '!=', 'frame')->whereHas(
                'variants',
                fn (Builder $variant) => $variant->where('is_active', true)->whereHas('stocks', $sellable),
            )));
    }

    /**
     * Eager-loads what a product card (ProductResource) renders: only active categories and variants.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeWithCardRelations(Builder $query): void
    {
        $query->with([
            'brand',
            'categories' => fn ($categories) => $categories->active(),
            'variants' => fn (HasMany $variants) => $variants->where('is_active', true)->withSum(
                // Only branches holding more than the safety stock count, so the app never shows a color it cannot sell.
                ['stocks as stock_total' => self::sellableStock()],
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

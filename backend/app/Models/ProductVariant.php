<?php

namespace App\Models;

use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One color of a product (for contact lenses: one color and power), with its own SKU, image and price.
 */
#[Fillable(['product_id', 'sku', 'color_name', 'color_hex', 'sph', 'cyl', 'axis', 'add_power', 'image_path', 'price', 'compare_at_price', 'sort_order', 'is_active'])]
class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory;

    // Accessories have no color; the column is required.
    protected $attributes = ['color_hex' => '#FFFFFF'];

    /**
     * A color or power that was ever ordered can't be deleted (orders point at it): it is switched off instead.
     */
    protected static function booted(): void
    {
        static::deleting(function (ProductVariant $variant): ?bool {
            $ordered = OrderItem::query()->where('product_variant_id', $variant->getKey())->exists()
                || StockHold::query()->where('product_variant_id', $variant->getKey())->exists();
            if (! $ordered) {
                return null;
            }
            $variant->update(['is_active' => false]);

            return false;
        });
    }

    /**
     * Colors on sale that no active branch holds any unit of (includes those whose stock was never entered).
     *
     * @param  Builder<ProductVariant>  $query
     */
    public function scopeSoldOut(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereHas('product', fn (Builder $product) => $product->active())
            ->whereDoesntHave('stocks', fn (Builder $stock) => $stock->where('quantity', '>', 0)->whereHas('branch', fn (Builder $branch) => $branch->active()));
    }

    /** A lens that corrects sight (not a plain or colored one with no power): selling it needs a prescription. */
    public function isCorrective(): bool
    {
        return (float) $this->sph !== 0.0 || (float) $this->cyl !== 0.0 || (float) $this->add_power !== 0.0;
    }

    /** e.g. "SPH -2.00 CYL -0.75 AXIS 180"; empty when the variant has no power. */
    public function powerLabel(): string
    {
        return collect([
            $this->sph === null ? null : 'SPH '.sprintf('%+.2f', $this->sph),
            $this->cyl === null ? null : 'CYL '.sprintf('%+.2f', $this->cyl),
            $this->axis === null ? null : 'AXIS '.$this->axis,
            $this->add_power === null ? null : 'ADD '.sprintf('%+.2f', $this->add_power),
        ])->filter()->implode(' ');
    }

    /** Color plus power, for staff picking a variant. */
    public function displayName(): string
    {
        return collect([$this->color_name, $this->powerLabel()])->filter()->implode(' · ');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<BranchStock, $this>
     */
    public function stocks(): HasMany
    {
        return $this->hasMany(BranchStock::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'sph' => 'float',
            'cyl' => 'float',
            'axis' => 'integer',
            'add_power' => 'float',
            'compare_at_price' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}

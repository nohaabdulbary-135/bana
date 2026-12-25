<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'product_variant_id', 'product_name', 'brand_name', 'sku', 'color_name', 'quantity', 'frame_price', 'lens_name', 'lens_price', 'addons', 'addons_price', 'is_estimated', 'rx_mode', 'prescription', 'prescription_id', 'rx_consented_at'])]
class OrderItem extends Model
{
    /** The prescription is medical data: never serialized by accident. */
    protected $hidden = ['prescription'];

    public function unitTotal(): int
    {
        return $this->frame_price + $this->lens_price + $this->addons_price;
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Prescription, $this>
     */
    public function prescriptionRecord(): BelongsTo
    {
        return $this->belongsTo(Prescription::class, 'prescription_id');
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['addons' => 'array', 'is_estimated' => 'boolean', 'prescription' => 'encrypted:array', 'rx_consented_at' => 'datetime'];
    }
}

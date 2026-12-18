<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Units set aside for an order at one branch until it is completed or cancelled (SRS §5, no overselling).
 */
#[Fillable(['order_id', 'product_variant_id', 'branch_id', 'quantity', 'released_at'])]
class StockHold extends Model
{
    /**
     * Units of a variant currently held at a branch.
     */
    public static function heldAt(int $variantId, int $branchId, bool $lock = true): int
    {
        // A locking read: on MariaDB a plain sum would reuse the transaction's older snapshot and miss
        // a hold that another order committed while this one waited for the stock rows.
        $query = static::query()->where('product_variant_id', $variantId)->where('branch_id', $branchId)->whereNull('released_at');

        return (int) ($lock ? $query->lockForUpdate() : $query)->sum('quantity');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['released_at' => 'datetime'];
    }
}

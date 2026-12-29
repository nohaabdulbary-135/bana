<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer order. Statuses only move along STATUSES' transitions; amounts are frozen at placement.
 */
#[Fillable(['number', 'customer_id', 'status', 'fulfillment', 'branch_id', 'address', 'payment_method', 'deposit_percent', 'currency_code', 'currency_decimals', 'subtotal', 'coupon_id', 'coupon_code', 'discount_amount', 'delivery_fee', 'deposit_amount', 'is_estimated', 'notes', 'cancelled_at', 'completed_at'])]
class Order extends Model
{
    public const STATUSES = [
        'pending' => 'بانتظار التأكيد',
        'confirmed' => 'تم تأكيد التوفر',
        'preparing' => 'قيد التجهيز',
        'ready' => 'جاهز للاستلام أو التوصيل',
        'completed' => 'مكتمل',
        'cancelled' => 'ملغي',
    ];

    /** Where each status may go next. */
    public const TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['preparing', 'cancelled'],
        'preparing' => ['ready', 'cancelled'],
        'ready' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public const FULFILLMENTS = ['delivery' => 'توصيل', 'pickup' => 'استلام من الفرع'];

    public function canMoveTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function isCancellableByCustomer(): bool
    {
        return $this->status === 'pending';
    }

    public function total(): int
    {
        return $this->subtotal - (int) $this->discount_amount + (int) $this->delivery_fee;
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** What the customer has paid so far, less what was given back. */
    public function paidAmount(): int
    {
        $settled = $this->payments->where('status', 'paid');

        return (int) $settled->where('type', 'payment')->sum('amount') - (int) $settled->where('type', 'refund')->sum('amount');
    }

    /**
     * What the customer can pay online now: the deposit first, then the rest. An estimated price waits until staff
     * confirm the order.
     */
    public function dueNow(): int
    {
        if ($this->is_estimated && $this->status === 'pending') {
            return 0;
        }

        $deposit = $this->deposit_amount - $this->paidAmount();

        return $deposit > 0 ? min($deposit, $this->remainingAmount()) : $this->remainingAmount();
    }

    public function money(int $amount): string
    {
        return number_format($amount / 10 ** $this->currency_decimals, $this->currency_decimals).' '.$this->currency_code;
    }

    /** A cancelled order asks for nothing more. */
    public function remainingAmount(): int
    {
        return $this->status === 'cancelled' ? 0 : max($this->total() - $this->paidAmount(), 0);
    }

    /**
     * @return HasMany<StockHold, $this>
     */
    public function holds(): HasMany
    {
        return $this->hasMany(StockHold::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['address' => 'array', 'is_estimated' => 'boolean', 'cancelled_at' => 'datetime', 'completed_at' => 'datetime'];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An amount received for an order, or given back. Rows are never edited: a mistake is corrected with a refund row.
 */
#[Fillable(['order_id', 'type', 'amount', 'method', 'status', 'provider', 'provider_reference', 'provider_url', 'user_id', 'note', 'paid_at'])]
class Payment extends Model
{
    public const TYPES = ['payment' => 'دفعة', 'refund' => 'استرجاع'];

    /** `review`: the provider took a different amount or currency than asked; staff settle it by hand. */
    public const STATUSES = ['paid' => 'مدفوع', 'pending' => 'لم يكتمل بعد', 'failed' => 'لم تنجح', 'review' => 'يحتاج مراجعة: المبلغ لا يطابق المطلوب'];

    /** Ways staff receive money themselves. An online payment stores its payment_methods key instead. */
    public const MANUAL_METHODS = [
        'cash' => 'نقدًا',
        'card_terminal' => 'شبكة (جهاز نقاط البيع)',
        'bank_transfer' => 'تحويل بنكي',
    ];

    /** Money given back on the provider's own dashboard, then recorded here. */
    public const REFUND_METHODS = [...self::MANUAL_METHODS, 'online' => 'إلى وسيلة الدفع الإلكترونية (من لوحة بوابة الدفع)'];

    public function methodLabel(): string
    {
        return self::REFUND_METHODS[$this->method] ?? PaymentMethod::where('key', $this->method)->value('name') ?? $this->method;
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_at' => 'datetime'];
    }
}

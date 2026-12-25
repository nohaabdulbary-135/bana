<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only record of who touched medical data and when. Never put medical values in `meta`.
 */
#[Fillable(['user_id', 'action', 'subject_type', 'subject_id', 'ip', 'meta'])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = [
        'conversation.viewed' => 'اطّلع على محادثة',
        'conversation.image_viewed' => 'اطّلع على صورة في محادثة',
        'conversation.assigned' => 'أسند محادثة',
        'prescription.viewed' => 'اطّلع على وصفة',
        'prescription.image_viewed' => 'اطّلع على صورة وصفة',
        'prescription.assigned' => 'أسند وصفة',
        'prescription.approved' => 'اعتمد وصفة',
        'prescription.rejected' => 'رفض وصفة',
        'order.prescription_viewed' => 'اطّلع على وصفة في طلب',
        'order.payment_recorded' => 'سجّل دفعة لطلب',
        'order.refund_recorded' => 'سجّل استرجاع مبلغ لطلب',
        'customer.deleted' => 'حذف العميل حسابه',
    ];

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function record(string $action, Model $subject, ?User $user = null, array $meta = []): self
    {
        return static::create([
            'user_id' => ($user ?? auth()->user())?->getKey(),
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'ip' => request()->ip(),
            'meta' => $meta ?: null,
        ]);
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
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }
}

<?php

namespace App\Models;

use Database\Factories\PrescriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer's saved prescription: typed values and/or a photo, reviewed by an assigned doctor or technician.
 * The values are medical data: encrypted, hidden from serialization, never logged.
 */
#[Fillable(['customer_id', 'label', 'values', 'image_path', 'status', 'assigned_to', 'consented_at'])]
class Prescription extends Model
{
    /** @use HasFactory<PrescriptionFactory> */
    use HasFactory;

    public const STATUSES = ['pending' => 'قيد المراجعة', 'approved' => 'معتمدة', 'rejected' => 'مرفوضة'];

    protected $hidden = ['values', 'image_path'];

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return HasMany<PrescriptionReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(PrescriptionReview::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['values' => 'encrypted:array', 'consented_at' => 'datetime'];
    }
}

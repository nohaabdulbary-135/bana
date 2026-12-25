<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Log of one applied Excel import: who, which file, and what changed (SRS §5).
 */
#[Fillable(['user_id', 'type', 'filename', 'created_count', 'updated_count', 'unchanged_count', 'failed_count', 'failures'])]
class ImportRun extends Model
{
    public const TYPES = ['stock' => 'تعديل الكميات', 'prices' => 'تعديل الأسعار', 'frames' => 'إضافة إطارات جديدة', 'contacts' => 'إضافة عدسات لاصقة جديدة', 'accessories' => 'إضافة محاليل وملحقات جديدة'];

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
        return ['failures' => 'array'];
    }
}

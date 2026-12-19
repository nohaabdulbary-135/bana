<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An offer message the company wrote and sent to its customers. Kept as sent: never edited.
 */
#[Fillable(['user_id', 'title', 'body', 'opens_sale', 'recipients', 'devices'])]
class Broadcast extends Model
{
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
        return ['opens_sale' => 'boolean', 'recipients' => 'integer', 'devices' => 'integer'];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One chat message. The text and photo are private (possibly medical): hidden from serialization, never logged.
 */
#[Fillable(['conversation_id', 'sender', 'user_id', 'body', 'image_path', 'read_at'])]
class Message extends Model
{
    public const UPDATED_AT = null;

    public const MAX_BODY = 2000;

    protected $hidden = ['body', 'image_path'];

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'created_at' => 'datetime'];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['customer_id', 'topic', 'staff_id', 'assigned_to', 'last_message_at'])]
class Conversation extends Model
{
    public const TOPICS = ['technician' => 'فني البصريات', 'doctor' => 'الطبيب'];

    /** The role whose members customers may pick for each topic. */
    public const TOPIC_ROLES = ['technician' => 'optics_technician', 'doctor' => 'doctor'];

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
     * With a customer message that staff have not opened yet.
     *
     * @param  Builder<Conversation>  $query
     */
    public function scopeUnread(Builder $query): void
    {
        $query->whereHas('messages', fn (Builder $message) => $message->where('sender', 'customer')->whereNull('read_at'));
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }
}

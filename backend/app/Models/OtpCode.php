<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A one-time login code sent to a phone. Only the hash is stored; the rules are fixed (SRS §8):
 * 6 digits, valid 5 minutes, one send per 60 seconds, 5 wrong tries lock the number.
 */
#[Fillable(['phone', 'code_hash', 'attempts', 'expires_at', 'locked_until', 'consumed_at'])]
class OtpCode extends Model
{
    public const UPDATED_AT = null;

    public const VALID_MINUTES = 5;

    public const RESEND_SECONDS = 60;

    public const MAX_ATTEMPTS = 5;

    public const LOCK_MINUTES = 15;

    /**
     * The newest code issued to the phone, used or not.
     */
    public static function latestFor(string $phone): ?self
    {
        return static::query()->where('phone', $phone)->latest('id')->first();
    }

    /**
     * @param  Builder<OtpCode>  $query
     */
    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('consumed_at')->where('expires_at', '>', now());
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'locked_until' => 'datetime', 'consumed_at' => 'datetime', 'created_at' => 'datetime'];
    }
}

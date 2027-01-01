<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * An app customer, identified by a verified phone number (SRS §8, §9). Staff accounts are `User`.
 */
#[Fillable(['phone', 'name', 'phone_verified_at', 'offers_opt_in'])]
class Customer extends Authenticatable
{
    /** @use HasFactory<CustomerFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Normalize a phone typed by a customer to E.164, or null when it is not a valid number.
     * Saudi local forms (05xxxxxxxx, 5xxxxxxxx, 9665xxxxxxxx, 00966…) are accepted; other countries need the + prefix.
     */
    public static function normalizePhone(string $input): ?string
    {
        $digits = preg_replace('/[^\d+]/', '', strtr($input, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        $plus = str_starts_with($digits, '+');
        $digits = ltrim($digits, '+');

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $plus = true;
        }

        if (! $plus) {
            $country = config('bana.phone.default_country');
            $digits = match (true) {
                str_starts_with($digits, '0') => $country.substr($digits, 1),
                str_starts_with($digits, $country) => $digits,
                default => $country.$digits,
            };
        }

        return preg_match('/^\d{8,15}$/', $digits) === 1 && $digits[0] !== '0' ? '+'.$digits : null;
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * @return HasMany<Favorite, $this>
     */
    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /**
     * @return HasMany<PushToken, $this>
     */
    public function pushTokens(): HasMany
    {
        return $this->hasMany(PushToken::class);
    }

    /**
     * @return HasMany<Prescription, $this>
     */
    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<Address, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['phone_verified_at' => 'datetime', 'deleted_at' => 'datetime', 'deletion_requested_at' => 'datetime', 'offers_opt_in' => 'boolean'];
    }
}

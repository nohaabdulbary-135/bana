<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A single business value edited from the dashboard. Values are JSON-encoded.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    /** Units kept back in every branch for each color (SRS §5): the app never sells them. */
    public const SAFETY_STOCK = 'stock.safety_quantity';

    /** A color with at most this many sellable units in a branch is listed as running low in the reports. */
    public const LOW_STOCK = 'stock.low_quantity';

    public const EMAIL_ALERTS = 'alerts.email';

    /** Offer customers their login code on WhatsApp beside SMS. Shown to them only once the account is linked too. */
    public const WHATSAPP_LOGIN_CODES = 'login.whatsapp_codes';

    public const WHATSAPP_ALERTS = 'alerts.whatsapp';

    /** Hours an order may wait for confirmation before staff are reminded; 0 switches the reminder off. */
    public const PENDING_REMINDER_HOURS = 'alerts.pending_order_hours';

    /** Charged on a delivery, in the base currency's smallest unit; the same for every branch. */
    public const DELIVERY_FEE = 'delivery.fee';

    /** Delivery is free from this amount; null never waives the fee. */
    public const DELIVERY_FREE_FROM = 'delivery.free_from';

    /** Cities the shop delivers to; an empty list means everywhere. */
    public const DELIVERY_CITIES = 'delivery.cities';

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = static::query()->where('key', $key)->value('value');

        return $value === null ? $default : json_decode($value, true);
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
    }

    public static function emailAlerts(): bool
    {
        return (bool) static::get(self::EMAIL_ALERTS, true);
    }

    public static function whatsAppAlerts(): bool
    {
        return (bool) static::get(self::WHATSAPP_ALERTS, true);
    }

    public static function whatsAppLoginCodes(): bool
    {
        return (bool) static::get(self::WHATSAPP_LOGIN_CODES, false);
    }

    public static function pendingReminderHours(): int
    {
        return max(0, (int) static::get(self::PENDING_REMINDER_HOURS, 2));
    }

    public static function deliveryFee(): int
    {
        return max(0, (int) static::get(self::DELIVERY_FEE, 0));
    }

    public static function deliveryFreeFrom(): ?int
    {
        $amount = static::get(self::DELIVERY_FREE_FROM);

        return $amount === null ? null : (int) $amount;
    }

    /**
     * @return list<string>
     */
    public static function deliveryCities(): array
    {
        return array_values((array) static::get(self::DELIVERY_CITIES, []));
    }

    public static function lowStock(): int
    {
        return max(0, (int) static::get(self::LOW_STOCK, 2));
    }

    public static function safetyStock(): int
    {
        return max(0, (int) static::get(self::SAFETY_STOCK, 0));
    }
}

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

    public const WHATSAPP_ALERTS = 'alerts.whatsapp';

    /** Hours an order may wait for confirmation before staff are reminded; 0 switches the reminder off. */
    public const PENDING_REMINDER_HOURS = 'alerts.pending_order_hours';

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

    public static function pendingReminderHours(): int
    {
        return max(0, (int) static::get(self::PENDING_REMINDER_HOURS, 2));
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

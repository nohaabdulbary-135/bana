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

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = static::query()->where('key', $key)->value('value');

        return $value === null ? $default : json_decode($value, true);
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
    }

    public static function safetyStock(): int
    {
        return max(0, (int) static::get(self::SAFETY_STOCK, 0));
    }
}

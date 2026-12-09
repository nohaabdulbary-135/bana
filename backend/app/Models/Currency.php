<?php

namespace App\Models;

use Database\Factories\CurrencyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A currency with its exchange rate against the base currency (SRS §6, §9).
 * Exactly one currency is the base: catalog prices are stored in its smallest unit.
 */
#[Fillable(['code', 'name', 'decimals', 'exchange_rate', 'rounding', 'is_base', 'is_active', 'sort_order'])]
class Currency extends Model
{
    /** @use HasFactory<CurrencyFactory> */
    use HasFactory;

    /**
     * The base currency as `['code' => ..., 'decimals' => ...]`.
     * Falls back to config('bana.currency') until one is marked as base in the admin panel.
     *
     * @return array{code: string, decimals: int}
     */
    public static function base(): array
    {
        $base = static::query()->where('is_base', true)->first(['code', 'decimals']);

        return $base
            ? ['code' => $base->code, 'decimals' => (int) $base->decimals]
            : config('bana.currency');
    }

    /**
     * Only one base currency may exist: marking this one demotes the others.
     */
    protected static function booted(): void
    {
        static::saved(function (Currency $currency): void {
            if ($currency->is_base) {
                static::query()->whereKeyNot($currency->getKey())->where('is_base', true)->update(['is_base' => false]);
            }
        });
    }

    /**
     * @param  Builder<Currency>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_base' => 'boolean', 'is_active' => 'boolean', 'exchange_rate' => 'decimal:6'];
    }
}

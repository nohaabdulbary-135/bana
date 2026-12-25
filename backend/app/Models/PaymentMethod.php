<?php

namespace App\Models;

use App\Payments\Gateways;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A way to pay, switched on or off from the panel. One with a `provider` is paid online (App\Payments).
 */
#[Fillable(['key', 'name', 'provider', 'fulfillment', 'deposit_percent', 'sort_order', 'is_active'])]
class PaymentMethod extends Model
{
    /**
     * What customers can use now: an online method also needs its provider's keys.
     *
     * @param  Builder<PaymentMethod>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('provider')->orWhereIn('provider', Gateways::configured()))
            ->orderBy('sort_order');
    }

    /**
     * @param  Builder<PaymentMethod>  $query
     */
    public function scopeFor(Builder $query, string $fulfillment): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('fulfillment')->orWhere('fulfillment', $fulfillment));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}

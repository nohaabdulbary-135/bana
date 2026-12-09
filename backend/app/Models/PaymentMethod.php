<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A way to pay, switched on or off from the panel. Online gateways are added as adapters later (SRS §6).
 */
#[Fillable(['key', 'name', 'fulfillment', 'deposit_percent', 'sort_order', 'is_active'])]
class PaymentMethod extends Model
{
    /**
     * @param  Builder<PaymentMethod>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort_order');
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

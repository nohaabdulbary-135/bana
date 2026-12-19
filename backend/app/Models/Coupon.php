<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A discount code the company defines entirely from the dashboard.
 */
#[Fillable(['code', 'type', 'value', 'max_discount', 'min_order', 'starts_on', 'ends_on', 'usage_limit', 'per_customer_limit', 'first_order_only', 'include_discounted', 'include_lenses', 'kinds', 'brand_ids', 'customer_ids', 'is_active'])]
class Coupon extends Model
{
    public const TYPES = ['percent' => 'نسبة مئوية', 'fixed' => 'مبلغ ثابت'];

    protected $attributes = ['include_discounted' => true, 'include_lenses' => true, 'first_order_only' => false, 'is_active' => true];

    /**
     * Codes are typed by people: stored and matched in capitals without surrounding spaces.
     */
    protected function code(): Attribute
    {
        return Attribute::set(fn (string $value): string => mb_strtoupper(trim($value)));
    }

    /**
     * Orders that used it. A cancelled order gives its use back.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'integer', 'max_discount' => 'integer', 'min_order' => 'integer', 'usage_limit' => 'integer', 'per_customer_limit' => 'integer',
            'first_order_only' => 'boolean', 'include_discounted' => 'boolean', 'include_lenses' => 'boolean', 'is_active' => 'boolean',
            'starts_on' => 'date', 'ends_on' => 'date', 'kinds' => 'array', 'brand_ids' => 'array', 'customer_ids' => 'array',
        ];
    }
}

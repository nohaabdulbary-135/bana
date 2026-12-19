<?php

namespace App\Http\Requests;

/**
 * Pricing the cart, with or without a code, before ordering: the same lines the order would send.
 */
class CheckCouponRequest extends PlaceOrderRequest
{
    public function rules(): array
    {
        return ['coupon' => ['nullable', 'string', 'max:40']]
            + array_filter(parent::rules(), fn (string $key): bool => str_starts_with($key, 'items'), ARRAY_FILTER_USE_KEY);
    }

    public function after(): array
    {
        return [];
    }
}

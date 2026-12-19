<?php

namespace App\Http\Requests;

/**
 * Trying a code on the cart before ordering: the same lines the order would send.
 */
class CheckCouponRequest extends PlaceOrderRequest
{
    public function rules(): array
    {
        return ['coupon' => ['required', 'string', 'max:40']]
            + array_filter(parent::rules(), fn (string $key): bool => str_starts_with($key, 'items'), ARRAY_FILTER_USE_KEY);
    }

    public function after(): array
    {
        return [];
    }
}

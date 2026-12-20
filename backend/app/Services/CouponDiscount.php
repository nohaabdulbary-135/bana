<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Currency;
use App\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Whether a code applies to this customer's priced cart, and how much it takes off. The server is the only
 * judge: the app never sends an amount.
 */
class CouponDiscount
{
    /**
     * @param  list<array<string, mixed>>  $lines  Priced by OrderPlacer (each carries its `variant`).
     * @param  bool  $lock  Inside the order's transaction: two orders must not share the last use.
     * @return array{coupon: Coupon, amount: int}
     */
    public function for(string $code, Customer $customer, array $lines, bool $lock = false): array
    {
        // Guessing codes gets nowhere: only unknown ones count against the limit.
        $key = "coupon-miss:{$customer->id}";
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->fail('محاولات كثيرة، حاول بعد قليل.');
        }

        $query = Coupon::query()->where('code', mb_strtoupper(trim($code)))->where('is_active', true);
        $coupon = ($lock ? $query->lockForUpdate() : $query)->first();
        $mine = $coupon && (! $coupon->customer_ids || in_array($customer->id, array_map('intval', $coupon->customer_ids), true));
        if (! $mine) {
            RateLimiter::hit($key, 900);
            $this->fail('رمز الكوبون غير صحيح.');
        }

        $today = CarbonImmutable::now(config('bana.timezone'))->toDateString();
        if ($coupon->starts_on && $today < $coupon->starts_on->toDateString()) {
            $this->fail('لم يبدأ هذا الكوبون بعد.');
        }
        if ($coupon->ends_on && $today > $coupon->ends_on->toDateString()) {
            $this->fail('انتهت مدة هذا الكوبون.');
        }

        // A locking read for the same reason as StockHold::heldAt.
        $uses = function () use ($coupon, $lock) {
            $query = $coupon->orders()->where('status', '!=', 'cancelled');

            return $lock ? $query->lockForUpdate() : $query;
        };
        if ($coupon->usage_limit !== null && $uses()->count() >= $coupon->usage_limit) {
            $this->fail('استُنفدت مرات استخدام هذا الكوبون.');
        }
        if ($coupon->per_customer_limit !== null && $uses()->where('customer_id', $customer->id)->count() >= $coupon->per_customer_limit) {
            $this->fail('استخدمت هذا الكوبون من قبل.');
        }
        if ($coupon->first_order_only) {
            // Locking (current) read too: a plain read inside the transaction sees the snapshot from before
            // the coupon lock, so a second checkout racing the first would still count as a first order.
            $earlier = $customer->orders()->where('status', '!=', 'cancelled');
            if (($lock ? $earlier->lockForUpdate() : $earlier)->exists()) {
                $this->fail('هذا الكوبون للطلب الأول فقط.');
            }
        }

        $subtotal = 0;
        $eligible = 0;
        foreach ($lines as $line) {
            $lenses = $line['lens_price'] + $line['addons_price'];
            $subtotal += ($line['frame_price'] + $lenses) * $line['quantity'];
            $variant = $line['variant'];

            if (($coupon->kinds && ! in_array($variant->product->kind, $coupon->kinds, true))
                || ($coupon->brand_ids && ! in_array($variant->product->brand_id, array_map('intval', $coupon->brand_ids), true))
                || (! $coupon->include_discounted && $variant->compare_at_price > $variant->price)) {
                continue;
            }
            $eligible += ($line['frame_price'] + ($coupon->include_lenses ? $lenses : 0)) * $line['quantity'];
        }

        if ($coupon->min_order !== null && $subtotal < $coupon->min_order) {
            $currency = Currency::base();
            $this->fail('أقل قيمة طلب لهذا الكوبون '.number_format($coupon->min_order / 10 ** $currency['decimals']).' '.$currency['code'].'.');
        }
        if ($eligible === 0) {
            $this->fail('هذا الكوبون لا يشمل منتجات سلتك.');
        }

        $amount = $coupon->type === 'percent' ? intdiv($eligible * min($coupon->value, 100), 100) : min($coupon->value, $eligible);
        if ($coupon->max_discount !== null) {
            $amount = min($amount, $coupon->max_discount);
        }

        return ['coupon' => $coupon, 'amount' => $amount];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['coupon' => $message]);
    }
}

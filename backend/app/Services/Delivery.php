<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Where the shop delivers and what it charges, from the dashboard's general settings. One rule for every branch.
 */
class Delivery
{
    /**
     * @param  int  $amount  What the customer pays for the items, after any coupon.
     */
    public static function feeFor(int $amount): int
    {
        $freeFrom = Setting::deliveryFreeFrom();

        return $freeFrom !== null && $amount >= $freeFrom ? 0 : Setting::deliveryFee();
    }

    /** No cities listed means everywhere. */
    public static function reaches(string $city): bool
    {
        $cities = Setting::deliveryCities();

        return $cities === [] || in_array(self::plain($city), array_map(self::plain(...), $cities), true);
    }

    /** Customers type «جده» for «جدة» and «الریاض » with stray spaces: compare without those differences. */
    private static function plain(string $city): string
    {
        $city = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $city) ?? $city;

        return str_replace(['أ', 'إ', 'آ', 'ة', 'ى', 'ی'], ['ا', 'ا', 'ا', 'ه', 'ي', 'ي'], mb_strtolower(trim(preg_replace('/\s+/u', ' ', $city) ?? $city)));
    }
}

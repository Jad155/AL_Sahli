<?php

namespace App\Support;

/**
 * الاسم القديم للتقريب. القاعدة صارت كلها بـ MoneyRounding، وهالكلاس ضل
 * لأنو مستعمل بـ migration قديمة (2026_12_12_100004).
 */
final class SypRounding
{
    public static function round(float $amount): float
    {
        return MoneyRounding::syp($amount);
    }

    public static function unitPrice(float|string|null $usd, float $rate): float
    {
        return MoneyRounding::unitSyp($usd, $rate);
    }
}

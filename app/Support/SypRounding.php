<?php

namespace App\Support;

/**
 * تقريب الليرة السورية (الدولار ما بيتقرب):
 * - تحت النص  => للأصغر   (18.4  => 18)
 * - فوق النص  => للأكبر   (18.6  => 19)
 * - النص بالضبط يضل نص    (18.5  => 18.5)
 * وحدة التقريب من config('pricing.syp_rounding_unit'):
 *   10 (الافتراضي) => 396 تصير 400 و 392 تصير 390 و 395 بتضل 395
 *   1    => 18.6 تصير 19
 *   1000 => 18600 تصير 19000
 */
final class SypRounding
{
    private const EPSILON = 0.000001;

    public static function round(float $amount, ?float $unit = null): float
    {
        $unit = $unit ?? (float) config('pricing.syp_rounding_unit', 1);

        if ($unit <= 0) {
            return round($amount, 2);
        }

        $units = $amount / $unit;
        $whole = floor($units);
        $fraction = $units - $whole;

        if (abs($fraction - 0.5) < self::EPSILON) {
            return round(($whole + 0.5) * $unit, 2);
        }

        return round(round($units) * $unit, 2);
    }

    /** سعر وحدة بالليرة من سعر بالدولار (مقرّب) */
    public static function unitPrice(float|string|null $usd, float $rate): float
    {
        return self::round((float) $usd * $rate);
    }
}

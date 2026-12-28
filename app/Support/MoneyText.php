<?php

namespace App\Support;

use App\Enums\Currency;

/** المبالغ جوّا الرسائل: $1,040.50 و 526,500 ل.س */
final class MoneyText
{
    public static function usd(float|int|string|null $amount): string
    {
        return ($amount < 0 ? '-' : '').'$'.number_format(abs(MoneyRounding::usd($amount)), 2);
    }

    /** الكسور بتطلع بس إذا موجودة (منتج مسعّر بالليرة) */
    public static function syp(float|int|string|null $amount): string
    {
        $value = round((float) $amount, 2);
        $text = number_format($value, 2);

        return rtrim(rtrim($text, '0'), '.').' ل.س';
    }

    /** $40.50 (6,080 ل.س) */
    public static function both(float|int|string|null $usd, float|int|string|null $syp): string
    {
        return self::usd($usd).' ('.self::syp($syp).')';
    }

    public static function in(Currency $currency, float|int|string|null $amount): string
    {
        return $currency === Currency::Syp ? self::syp($amount) : self::usd($amount);
    }

    /** ملخص الدفع يلي بيظهر على الفاتورة والديون */
    public static function paidOf(float $paidUsd, float $totalUsd, float $paidSyp, float $totalSyp): string
    {
        return sprintf(
            'المدفوع %s من أصل %s (%s من أصل %s)',
            self::usd($paidUsd), self::usd($totalUsd), self::syp($paidSyp), self::syp($totalSyp)
        );
    }
}

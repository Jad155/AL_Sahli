<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * المكان الوحيد لتقريب وحساب المبالغ (brick/math، بدون float بالحساب):
 * - الليرة: لأقرب 10 (آحاد أقل من 5 => لتحت، 5 وأكثر => لفوق): 665 => 670 و 664 => 660.
 *   الوحدة من config('pricing.syp_rounding_unit').
 * - الدولار: خانتين عشريتين بالضبط.
 */
final class MoneyRounding
{
    /** سعر المنتج بالدولار محفوظ بـ 4 خانات: أكبر فرق بيصير لما ينكتب السعر بالليرة وينحفظ بالدولار */
    private const STORED_USD_HALF_STEP = '0.00005';

    public static function dec(BigDecimal|float|int|string|null $value): BigDecimal
    {
        return $value === null || $value === '' ? BigDecimal::zero() : BigDecimal::of(is_float($value) ? (string) $value : $value);
    }

    /** مبلغ بالليرة مقرّب لأقرب 10 */
    public static function syp(BigDecimal|float|int|string|null $amount): float
    {
        $unit = self::unit();

        if ($unit->isNegativeOrZero()) {
            return self::dec($amount)->toScale(2, RoundingMode::HALF_UP)->toFloat();
        }

        return self::dec($amount)
            ->dividedBy($unit, 0, RoundingMode::HALF_UP)
            ->multipliedBy($unit)
            ->toFloat();
    }

    /**
     * سعر وحدة بالليرة من سعر محفوظ بالدولار (4 خانات).
     * 665 ل.س على سعر 150 بتنحفظ 4.4333 $ وبترجع 664.995: منعوّض فرق التخزين قبل التقريب حتى تطلع 670 مو 660.
     */
    public static function unitSyp(BigDecimal|float|int|string|null $usd, BigDecimal|float|int|string $rate): float
    {
        $exact = self::dec($usd)->multipliedBy(self::dec($rate));
        $unit = self::unit();

        if ($unit->isPositive() && $exact->isPositive()) {
            $noise = BigDecimal::min(
                self::dec($rate)->multipliedBy(self::STORED_USD_HALF_STEP),
                $unit->multipliedBy('0.05'),
            );

            return self::syp($exact->plus($noise));
        }

        return self::syp($exact);
    }

    /** مبلغ بالدولار بخانتين عشريتين */
    public static function usd(BigDecimal|float|int|string|null $amount): float
    {
        return self::dec($amount)->toScale(2, RoundingMode::HALF_UP)->toFloat();
    }

    /** تحويل ليرة => دولار بخانتين */
    public static function sypToUsd(BigDecimal|float|int|string $syp, BigDecimal|float|int|string $rate): float
    {
        return self::dec($syp)->dividedBy(self::dec($rate), 2, RoundingMode::HALF_UP)->toFloat();
    }

    public static function times(BigDecimal|float|int|string|null $a, BigDecimal|float|int|string|null $b): float
    {
        return self::dec($a)->multipliedBy(self::dec($b))->toFloat();
    }

    public static function plus(BigDecimal|float|int|string|null ...$values): float
    {
        return array_reduce($values, fn (BigDecimal $sum, $v) => $sum->plus(self::dec($v)), BigDecimal::zero())->toFloat();
    }

    public static function minus(BigDecimal|float|int|string|null $a, BigDecimal|float|int|string|null $b): float
    {
        return self::dec($a)->minus(self::dec($b))->toFloat();
    }

    public static function unit(): BigDecimal
    {
        return self::dec(config('pricing.syp_rounding_unit', 10));
    }
}

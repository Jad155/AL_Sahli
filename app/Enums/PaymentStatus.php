<?php

namespace App\Enums;

use App\Support\Amount;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'دين',
            self::Partial => 'مدفوعة جزئياً',
            self::Paid => 'مدفوعة',
        };
    }

    /** فرق مسموح (بالدولار) بسبب تقريب الليرة السورية */
    public const TOLERANCE = 0.01;

    /** paid = ما ضل شي بالعملتين، partial = اندفع شي وضل شي */
    public static function resolve(Amount $total, Amount $paid): self
    {
        if ($total->minus($paid)->isSettled()) {
            return self::Paid;
        }

        return $paid->usd > 0 || $paid->syp > 0 ? self::Partial : self::Unpaid;
    }
}
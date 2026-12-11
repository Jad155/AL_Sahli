<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case Paid = 'paid';

    /** فرق مسموح (بالدولار) بسبب تقريب الليرة السورية */
    public const TOLERANCE = 0.01;

    public static function resolve(float $total, float $paid): self
    {
        if ($total - $paid <= self::TOLERANCE) {
            return self::Paid;
        }

        return $paid > self::TOLERANCE ? self::Partial : self::Unpaid;
    }
}
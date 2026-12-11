<?php

namespace App\Enums;

/**
 * فئة السعر = دور الزبون (طالب، طبيب، صيدلي، عموم).
 * كل منتج له سعر لكل فئة، والفاتورة تاخد سعر فئة الزبون تلقائياً.
 */
enum PriceTier: string
{
    case Student = 'student';
    case Doctor = 'doctor';
    case Pharmacist = 'pharmacist';
    case Public = 'public';

    public function label(): string
    {
        return match ($this) {
            self::Student => 'طالب',
            self::Doctor => 'طبيب',
            self::Pharmacist => 'صيدلي',
            self::Public => 'عموم',
        };
    }

    /** اسم عمود السعر بجدول المنتجات */
    public function priceColumn(): string
    {
        return $this->value.'_price_usd';
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

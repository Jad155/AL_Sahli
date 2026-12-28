<?php

namespace App\Enums;

/**
 * فئة السعر: كل منتج إلو سعر أول وسعر ثاني (وسعر تكلفة للسوبر أدمن بس).
 * الزبون إلو فئة سعر (أول أو ثاني)، والفاتورة بتاخد سعر فئة الزبون تلقائياً.
 */
enum PriceTier: string
{
    case First = 'first';
    case Second = 'second';

    /** اسم عام (فاتورة أو زبون بلا منتج محدد). بالرسائل عن منتج استعمل App\Support\PriceName */
    public function label(): string
    {
        return match ($this) {
            self::First => 'سعر 1',
            self::Second => 'سعر 2',
        };
    }

    /** اسم عمود السعر بجدول المنتجات */
    public function priceColumn(Currency $currency = Currency::Usd): string
    {
        return "{$this->value}_price_{$currency->value}";
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

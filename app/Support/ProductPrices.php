<?php

namespace App\Support;

use App\Enums\Currency;
use App\Enums\PriceTier;
use App\Models\Product;
use App\Models\ProductUnit;

/**
 * أعمدة سعر المنتج. كل منتج مسعّر بعملة وحدة (price_currency) وسعره محفوظ فيها بس:
 * - usd: السعر بـ *_price_usd، والليرة بتنحسب من سعر الصرف الحالي مقرّبة لأقرب 10.
 * - syp: السعر بـ *_price_syp متل ما انكتب بالضبط، والدولار بينحسب من سعر الصرف الحالي.
 */
final class ProductPrices
{
    /**
     * @param  array<string, ?float>  $typed  الأسعار يلي انبعتت بس [first|second => المبلغ]، وصفر أو null = بلا سعر
     */
    public static function columns(?Product $product, Currency $priced, Currency $typedIn, array $typed, float $rate): array
    {
        $columns = ['price_currency' => $priced];

        foreach (PriceTier::cases() as $tier) {
            [$amount, $currency] = array_key_exists($tier->value, $typed)
                ? [$typed[$tier->value], $typedIn]
                : [$product?->storedPrice($tier), $product?->price_currency ?? $priced];

            foreach (Currency::cases() as $column) {
                $columns[$tier->priceColumn($column)] = $column === $priced ? self::convert($amount, $currency, $priced, $rate) : null;
            }
        }

        return $columns;
    }

    /** أسعار وحدة بعد ما تغيّرت عملة المنتج */
    public static function converted(ProductUnit $unit, Currency $to, float $rate): array
    {
        $from = $to === Currency::Usd ? Currency::Syp : Currency::Usd;
        $columns = [];

        foreach (PriceTier::cases() as $tier) {
            $stored = $unit->{$tier->priceColumn($from)};
            $columns[$tier->priceColumn($to)] = self::convert($stored === null ? null : (float) $stored, $from, $to, $rate);
            $columns[$tier->priceColumn($from)] = null;
        }

        return $columns;
    }

    private static function convert(?float $amount, Currency $from, Currency $to, float $rate): ?float
    {
        $amount = (float) $amount;
        $value = match (true) {
            $from === $to => round($amount, $to === Currency::Syp ? 2 : 4),
            $to === Currency::Usd => round($amount / $rate, 4),
            // منتج رخيص كتير بيصير صفر بالتقريب لأقرب 10: منحفظه بدون تقريب
            default => MoneyRounding::unitSyp($amount, $rate) ?: round($amount * $rate, 2),
        };

        return $value > 0 ? $value : null;
    }
}

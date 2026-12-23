<?php

namespace App\Support;

use App\Enums\Currency;
use App\Enums\PriceTier;
use App\Models\InvoiceItem;
use App\Models\Product;

/** سعر وحدة على سطر فاتورة: بالدولار (خانتين) وبالليرة (مقرّب لأقرب 10)، والتنين بينحفظوا على السطر. */
final readonly class LinePrice
{
    private function __construct(public float $usd, public float $syp) {}

    /** سعر المنتج من القائمة (أول/ثاني) */
    public static function fromProduct(Product $product, PriceTier $tier, float $rate): self
    {
        return self::fromUsd($product->priceFor($tier), $rate);
    }

    /** سعر انكتب بالإيد بالدولار أو بالليرة */
    public static function typed(float $amount, Currency $currency, float $rate): self
    {
        return $currency === Currency::Syp
            ? new self(MoneyRounding::sypToUsd($amount, $rate), MoneyRounding::syp($amount))
            : self::fromUsd($amount, $rate);
    }

    public static function fromUsd(float $usd, float $rate): self
    {
        return new self(MoneyRounding::usd($usd), MoneyRounding::unitSyp($usd, $rate));
    }

    /** أعمدة السعر قبل الزيادة */
    public function real(): array
    {
        return ['real_unit_price_usd' => $this->usd, 'real_unit_price_syp' => $this->syp];
    }

    /** أعمدة سعر البيع */
    public function adjusted(): array
    {
        return ['adjusted_unit_price_usd' => $this->usd, 'adjusted_unit_price_syp' => $this->syp];
    }

    /** السطر لسا على سعر القائمة (ما حدا عدّلو بالإيد) */
    public static function isListPrice(InvoiceItem $item): bool
    {
        return MoneyRounding::dec($item->adjusted_unit_price_usd)->isEqualTo($item->real_unit_price_usd)
            && MoneyRounding::dec($item->adjusted_unit_price_syp)->isEqualTo($item->real_unit_price_syp);
    }

    /**
     * أسعار سطر مسودة بعد ما تغيّر سعر الصرف.
     * سعر القائمة بينحسب من سعر المنتج الأصلي (4 خانات) حتى ما يضيع التقريب.
     */
    public static function atNewRate(InvoiceItem $item, float $rate): array
    {
        $real = self::fromUsd((float) $item->real_unit_price_usd, $rate);

        if ($item->product !== null) {
            $list = self::fromProduct($item->product, $item->price_tier, $rate);
            $real = $list->usd === $real->usd ? $list : $real;
        }

        $adjusted = self::isListPrice($item) ? $real : self::fromUsd((float) $item->adjusted_unit_price_usd, $rate);

        return $real->real() + $adjusted->adjusted();
    }
}

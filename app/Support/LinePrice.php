<?php

namespace App\Support;

use App\Enums\Currency;
use App\Enums\PriceTier;
use App\Exceptions\BusinessException;
use App\Models\InvoiceItem;
use App\Models\Product;

/**
 * سعر وحدة على سطر فاتورة: بالدولار (خانتين) وبالليرة، والتنين بينحفظوا على السطر.
 * الليرة مقرّبة لأقرب 10، إلا المنتج المسعّر بالليرة: سعره بيضل متل ما انكتب.
 */
final readonly class LinePrice
{
    private function __construct(public float $usd, public float $syp) {}

    /** سعر المنتج من القائمة (أول/ثاني). null = المنتج ما إلو هالسعر */
    public static function listPrice(Product $product, PriceTier $tier, float $rate): ?self
    {
        $price = $product->storedPrice($tier);

        return $price === null ? null : self::typed($price, $product->price_currency, $rate, $product);
    }

    /** سعر القائمة للبيع: إذا ناقص => price_missing (ما منبيع بصفر أبداً) */
    public static function fromProduct(Product $product, PriceTier $tier, float $rate): self
    {
        return self::listPrice($product, $tier, $rate) ?? throw BusinessException::rule(
            ErrorCode::PRICE_MISSING, 'price_tier',
            'المنتج «'.$product->name.'» ليس له '.PriceName::ofProduct($product, $tier)
                .'. اختر السعر الآخر إن وُجد، أو اطلب من المدير العام تحديد هذا السعر.'
        );
    }

    /** سعر انكتب بالإيد بالدولار أو بالليرة */
    public static function typed(float $amount, Currency $currency, float $rate, ?Product $product = null): self
    {
        return $currency === Currency::Syp
            ? new self(MoneyRounding::sypToUsd($amount, $rate), self::roundSyp($amount, $product))
            : self::fromUsd($amount, $rate);
    }

    /** السعر المحفوظ على السطر: سعر القائمة وقت البيع، أو سعر البيع (adjusted) */
    public static function ofLine(InvoiceItem $item, bool $adjusted = false): self
    {
        $prefix = $adjusted ? 'adjusted' : 'real';

        return new self((float) $item->{"{$prefix}_unit_price_usd"}, (float) $item->{"{$prefix}_unit_price_syp"});
    }

    /** أقل سعر مسموح بعد أقصى خصم. null = بلا حد */
    public function lowest(Product $product, PriceTier $tier): ?self
    {
        $percent = $product->maxDiscountPercent($tier);
        if ($percent === null) {
            return null;
        }

        $left = MoneyRounding::minus(1, $percent / 100);

        return new self(
            MoneyRounding::usd(MoneyRounding::times($this->usd, $left)),
            self::roundSyp(MoneyRounding::times($this->syp, $left), $product),
        );
    }

    /** السعر مسموح؟ أقل سعر بالضبط مسموح. بدون عملة: يكفي يكون مقبول بعملة وحدة (فرق التقريب بينهم) */
    public function isAllowed(?self $lowest, ?Currency $currency = null): bool
    {
        return $lowest === null || array_filter(
            $currency === null ? Currency::cases() : [$currency],
            fn (Currency $c) => $this->in($c) >= $lowest->in($c),
        ) !== [];
    }

    private static function roundSyp(float $amount, ?Product $product): float
    {
        return $product?->price_currency === Currency::Syp ? round($amount, 2) : MoneyRounding::syp($amount);
    }

    public function in(Currency $currency): float
    {
        return $currency === Currency::Syp ? $this->syp : $this->usd;
    }

    /** شكل السعر بالـ JSON. السعر الناقص بيطلع صفر (الواجهات بتتوقع أرقام) وبيتعلّم بـ missing_prices */
    public static function json(?self $price): array
    {
        return ['usd' => UsdAmount::of($price?->usd), 'syp' => $price?->syp ?? 0];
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
     * المنتج المسعّر بالليرة بتضل ليرته متل ما هي وبيتغيّر الدولار بس.
     */
    public static function atNewRate(InvoiceItem $item, float $rate): array
    {
        $product = $item->pricedProduct();

        if ($product?->price_currency === Currency::Syp) {
            return self::typed((float) $item->real_unit_price_syp, Currency::Syp, $rate, $product)->real()
                + self::typed((float) $item->adjusted_unit_price_syp, Currency::Syp, $rate, $product)->adjusted();
        }

        $real = self::fromUsd((float) $item->real_unit_price_usd, $rate);
        $list = $product === null ? null : self::listPrice($product, $item->price_tier, $rate);
        $real = $list?->usd === $real->usd ? $list : $real;

        $adjusted = self::isListPrice($item) ? $real : self::fromUsd((float) $item->adjusted_unit_price_usd, $rate);

        // سعر كان مسموح ما بينزل تحت أقل سعر بس لأن التقريب اختلف مع السعر الجديد
        if ($product !== null) {
            $lowestBefore = self::ofLine($item)->lowest($product, $item->price_tier);
            $lowest = $real->lowest($product, $item->price_tier);

            if ($lowest !== null && self::ofLine($item, adjusted: true)->isAllowed($lowestBefore) && ! $adjusted->isAllowed($lowest)) {
                $adjusted = $lowest;
            }
        }

        return $real->real() + $adjusted->adjusted();
    }
}

<?php

namespace App\Support;

use App\Enums\PriceTier;
use App\Models\Category;
use App\Models\Product;

/** اسم السعر بالرسائل حسب الفئة الرئيسية للمنتج: سعر الطبيب، سعر الطالب، سعر العموم... */
final class PriceName
{
    /** أسماء عامة ما بتفيد البائع: منعتبرها ناقصة (نفس قاعدة التطبيق) */
    private const GENERIC = ['', 'السعر الأول', 'السعر الثاني'];

    public static function ofProduct(?Product $product, PriceTier $tier): string
    {
        return self::ofCategory($product?->category, $tier);
    }

    public static function ofCategory(?Category $category, PriceTier $tier): string
    {
        $label = self::label($category, $tier);

        return match (true) {
            // بلا فئة أو الفئة بلا أسماء: نفس الاسم يلي بيستعمله التطبيق
            $label === null => $tier->label(),
            str_starts_with($label, 'سعر') => $label,
            // اسم من أكتر من كلمة: أل التعريف على أول كلمة بس بتطلع غلط
            str_contains($label, ' ') => "سعر «{$label}»",
            str_starts_with($label, 'ال') => "سعر {$label}",
            default => "سعر ال{$label}",
        };
    }

    /** الاسم متل ما هو محفوظ بالفئة الرئيسية (طبيب، طالب...)، أو null */
    public static function label(?Category $category, PriceTier $tier): ?string
    {
        $label = trim((string) ($category?->priceLabels()["{$tier->value}_price_label"] ?? ''));

        return in_array($label, self::GENERIC, true) ? null : $label;
    }
}

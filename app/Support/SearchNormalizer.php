<?php

namespace App\Support;

/**
 * توحيد النص قبل البحث (للمخزّن وللي بيكتبو المستخدم بنفس الطريقة):
 * - حروف صغيرة، بدون تشكيل ولا تطويل
 * - أ إ آ ٱ => ا ، ة => ه ، ى => ي ، ؤ => و ، ئ => ي
 * - الأرقام العربية/الفارسية => 0-9
 * - الرموز => مسافة (P-00012 => p 00012)
 * - "ال" التعريف: الكلمة بتنخزن بالشكلين (الباراسيتامول + باراسيتامول)
 */
final class SearchNormalizer
{
    private const MAP = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    /** نص موحّد (بدون إضافة الأشكال البديلة) */
    public static function normalize(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $text = mb_strtolower($text, 'UTF-8');
        // التشكيل + التطويل
        $text = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $text);
        $text = strtr($text, self::MAP);
        // كل شي مو حرف أو رقم => مسافة
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /** كلمات النص الموحّد مع حذف "ال" من أولها إذا الكلمة طويلة */
    public static function words(?string $text): array
    {
        $words = [];

        foreach (explode(' ', self::normalize($text)) as $word) {
            if ($word === '') {
                continue;
            }

            $words[] = self::stripArticle($word);
        }

        return array_values(array_unique($words));
    }

    /** النص يلي بينخزن بعمود search_text: الكلمات الأصلية + بدون "ال" */
    public static function forIndex(?string ...$parts): string
    {
        $tokens = [];

        foreach ($parts as $part) {
            foreach (explode(' ', self::normalize($part)) as $word) {
                if ($word === '') {
                    continue;
                }

                $tokens[] = $word;
                $stripped = self::stripArticle($word);

                if ($stripped !== $word) {
                    $tokens[] = $stripped;
                }
            }
        }

        return implode(' ', array_values(array_unique($tokens)));
    }

    private static function stripArticle(string $word): string
    {
        return mb_strlen($word) > 4 && str_starts_with($word, 'ال') ? mb_substr($word, 2) : $word;
    }
}

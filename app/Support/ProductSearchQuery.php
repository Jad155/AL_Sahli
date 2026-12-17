<?php

namespace App\Support;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * البحث عن المنتجات على عمود search_text:
 * - MySQL/MariaDB: FULLTEXT بوضع BOOLEAN مع بادئة (+بانادو*) => بيستخدم الفهرس بدل مسح كل الجدول
 * - غيرها: LIKE على عمود واحد موحّد
 * الترتيب: تطابق تام للباركود/الرمز أولاً، ثم الاسم يلي بيبدأ بالكلمة، ثم أبجدياً.
 */
final class ProductSearchQuery
{
    /** كلمات MySQL الافتراضية يلي FULLTEXT بيتجاهلها (innodb_ft_default_stopword) */
    private const STOPWORDS = [
        'a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from', 'how',
        'i', 'in', 'is', 'it', 'la', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'what',
        'when', 'where', 'who', 'will', 'with', 'und', 'www',
    ];

    public static function usesFullText(): bool
    {
        $driver = (string) config('products.search.driver', 'auto');

        return match ($driver) {
            'fulltext' => true,
            'like' => false,
            default => in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true),
        };
    }

    /** كل الكلمات لازم تكون موجودة (AND) */
    public static function apply(Builder $query, ?string $term): void
    {
        $words = SearchNormalizer::words($term);

        if ($words === []) {
            return;
        }

        [$indexed, $rest] = self::split($words);

        if (self::usesFullText() && $indexed !== []) {
            $query->whereFullText(
                'search_text',
                implode(' ', array_map(fn (string $w) => '+'.$w.'*', $indexed)),
                ['mode' => 'boolean'],
            );
        } else {
            $rest = $words;
        }

        // الكلمات القصيرة: فلتر إضافي على النتائج (بعد ما الفهرس صغّرها)
        foreach ($rest as $word) {
            $query->where('search_text', 'like', '%'.self::escapeLike($word).'%');
        }

        $raw = trim((string) $term);

        $query->orderByRaw(
            'CASE WHEN barcode = ? OR product_code = ? THEN 0 WHEN search_text LIKE ? THEN 1 ELSE 2 END',
            [$raw, $raw, self::escapeLike($words[0]).'%'],
        );
    }

    /** أي كلمة من الكلمات (OR) - مرتبة حسب الأقرب (لتضييق كتالوج الذكاء الاصطناعي) */
    public static function applyAny(Builder $query, array $keywords): bool
    {
        $words = SearchNormalizer::words(implode(' ', $keywords));
        [$indexed, $rest] = self::split($words);

        if (self::usesFullText() && $indexed !== []) {
            $against = implode(' ', array_map(fn (string $w) => $w.'*', $indexed));
            $query->whereFullText('search_text', $against, ['mode' => 'boolean'])
                ->orderByRaw('MATCH (search_text) AGAINST (? IN BOOLEAN MODE) DESC', [$against]);

            return true;
        }

        $words = array_values(array_filter($words, fn (string $w) => mb_strlen($w) >= 2));

        if ($words === []) {
            return false;
        }

        $query->where(function ($q) use ($words) {
            foreach ($words as $word) {
                $q->orWhere('search_text', 'like', '%'.self::escapeLike($word).'%');
            }
        });

        return true;
    }

    /** @return array{0: list<string>, 1: list<string>} [كلمات بالفهرس, كلمات قصيرة/مستثناة] */
    private static function split(array $words): array
    {
        $min = max(1, (int) config('products.search.min_token', 3));
        $indexed = [];
        $rest = [];

        foreach ($words as $word) {
            if (mb_strlen($word) >= $min && ! in_array($word, self::STOPWORDS, true)) {
                $indexed[] = $word;
            } else {
                $rest[] = $word;
            }
        }

        return [$indexed, $rest];
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}

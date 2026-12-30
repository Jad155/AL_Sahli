<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * قواعد recognition_texts: النصوص المكتوبة على المنتج (رموز، REF، موديلات) للتعرّف عليه من الصورة.
 * مو اسم للمنتج، وما بتطلع على الفواتير. بالإكسل كلها بخانة وحدة مفصولة بـ " | ".
 */
final class RecognitionTexts
{
    public const MAX = 5;

    public const SEPARATOR = ' | ';

    private const MIN_LENGTH = 2;

    private const MAX_LENGTH = 100;

    /** بلا فراغات بالأطراف، والفراغات المتكررة بالنص بتصير فراغ واحد */
    public static function clean(string $text): string
    {
        return Str::squish($text);
    }

    /**
     * بلا المكرر (الحروف الكبيرة والصغيرة نفس الشي)، وأول كتابة هي يلي بتضل
     *
     * @param  list<string>  $texts
     * @return list<string>
     */
    public static function unique(array $texts): array
    {
        $unique = [];
        foreach ($texts as $text) {
            $unique[self::key($text)] ??= $text;
        }

        return array_values($unique);
    }

    /** نصين نفس الشي إذا إلهم نفس المفتاح */
    public static function key(string $text): string
    {
        return 'k'.mb_strtolower($text); // k: حتى ما يصير "123" مفتاح رقمي
    }

    /** رسالة الخطأ لنص واحد (بعد clean)، أو null */
    public static function textError(string $text): ?string
    {
        $length = mb_strlen($text);

        return match (true) {
            $length < self::MIN_LENGTH || $length > self::MAX_LENGTH => 'طول كل نص من نصوص التعرّف يجب أن يكون بين '.self::MIN_LENGTH.' و '.self::MAX_LENGTH.' حرف.',
            preg_match('/\p{Cc}/u', $text) === 1 => 'نص التعرّف يحتوي على رمز غير مرئي غير مسموح.',
            // وإلا بينقسم لنصين لما يرجع من الإكسل
            str_contains(" {$text} ", self::SEPARATOR) => 'لا يمكن استعمال الرمز | وحوله فراغات داخل نص التعرّف، لأنه الفاصل بين النصوص في ملف إكسل.',
            default => null,
        };
    }

    /** @param  list<string>  $texts */
    public static function countError(array $texts): ?string
    {
        return count(self::unique($texts)) > self::MAX ? 'لكل منتج '.self::MAX.' نصوص تعرّف كحد أقصى.' : null;
    }

    /** @return list<string> خانة الإكسل => النصوص. فاضية = [] */
    public static function fromCell(?string $cell): array
    {
        // متل SEPARATOR، بس بيمشي كمان مع فاصل زايد بأول الخانة أو آخرها أو مكرر
        $texts = array_map(self::clean(...), preg_split('/(?<=\s)\|(?=\s)/u', ' '.self::clean((string) $cell).' '));

        return self::unique(array_values(array_filter($texts, fn (string $text) => $text !== '')));
    }

    /** @param  list<string>  $texts  من fromCell */
    public static function cellError(array $texts): ?string
    {
        foreach ($texts as $text) {
            if (($error = self::textError($text)) !== null) {
                return $error;
            }
        }

        return self::countError($texts);
    }

    /** @param  list<string>|null  $texts */
    public static function toCell(?array $texts): ?string
    {
        return $texts ? implode(self::SEPARATOR, $texts) : null;
    }
}

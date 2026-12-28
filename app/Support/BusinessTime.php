<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * يوم الشغل بتوقيت دمشق (config app.business_timezone).
 * الأوقات بالقاعدة وبالـ JSON بتضل UTC. هون بس منحدد إيمتى بيبدأ وبيخلص اليوم:
 * بيعة الساعة 00:30 بدمشق (21:30 UTC من اليوم يلي قبله) بتنحسب لليوم الجديد.
 */
final class BusinessTime
{
    public static function timezone(): string
    {
        return config('app.business_timezone');
    }

    public static function now(): Carbon
    {
        return now(self::timezone());
    }

    /** تاريخ اليوم بدمشق YYYY-MM-DD (للمقارنة مع أعمدة date متل due_date) */
    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /** أول لحظة من اليوم، محوّلة لـ UTC حتى تنقارن مع القاعدة. null = اليوم */
    public static function startOfDay(?string $day = null): Carbon
    {
        return self::parse($day)->startOfDay()->setTimezone(config('app.timezone'));
    }

    /** آخر لحظة من اليوم، محوّلة لـ UTC */
    public static function endOfDay(?string $day = null): Carbon
    {
        return self::parse($day)->endOfDay()->setTimezone(config('app.timezone'));
    }

    /** تاريخ يوم الشغل يلي بتوقع فيه هاللحظة */
    public static function date(CarbonInterface $instant): string
    {
        return $instant->copy()->setTimezone(self::timezone())->toDateString();
    }

    /** فلتر date_from و date_to (أيام دمشق) على عمود وقت محفوظ بـ UTC */
    public static function filter($query, string $column, array $filters): void
    {
        $query
            ->when($filters['date_from'] ?? null, fn ($q, $day) => $q->where($column, '>=', self::startOfDay($day)))
            ->when($filters['date_to'] ?? null, fn ($q, $day) => $q->where($column, '<=', self::endOfDay($day)));
    }

    /** تعبير SQL: يوم الشغل من عمود UTC. إزاحة ثابتة (سوريا بلا توقيت صيفي) لأن جداول المناطق ممكن تكون ناقصة بـ MySQL */
    public static function sqlDate(string $column, string $driver): string
    {
        $minutes = self::now()->utcOffset();

        return $driver === 'sqlite'
            ? "DATE({$column}, '{$minutes} minutes')"
            : "DATE(DATE_ADD({$column}, INTERVAL {$minutes} MINUTE))";
    }

    private static function parse(?string $day): Carbon
    {
        return $day === null ? self::now() : Carbon::parse($day, self::timezone())->setTimezone(self::timezone());
    }
}

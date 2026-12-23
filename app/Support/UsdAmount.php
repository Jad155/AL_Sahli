<?php

namespace App\Support;

use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * مبلغ بالدولار بيطلع بالـ JSON رقم بخانتين بالضبط: 1.80 مو 1.8 ومو "1.80".
 * json_encode ما بتحافظ على الأصفار، لهيك منحط علامة خاصة و ApiResponse بيشيلها بعد التحويل.
 */
final class UsdAmount implements JsonSerializable
{
    private const OPEN = "\u{F8F0}";
    private const CLOSE = "\u{F8F1}";

    private function __construct(private readonly string $value) {}

    public static function of(float|int|string|null $amount): self
    {
        return new self((string) MoneyRounding::dec($amount)->toScale(2, RoundingMode::HALF_UP));
    }

    /** null بيضل null */
    public static function orNull(float|int|string|null $amount): ?self
    {
        return $amount === null ? null : self::of($amount);
    }

    public function jsonSerialize(): string
    {
        return self::OPEN.$this->value.self::CLOSE;
    }

    /** يشيل العلامات (وعلامات الاقتباس حولها) من نص الـ JSON */
    public static function unwrap(string $json): string
    {
        return (string) preg_replace('/"'.self::OPEN.'(-?\d+\.\d{2})'.self::CLOSE.'"/u', '$1', $json);
    }
}

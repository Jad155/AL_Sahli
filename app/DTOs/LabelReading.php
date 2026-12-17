<?php

namespace App\DTOs;

/** النص المقروء من علبة المنتج بالصورة (الخطوة الأولى لما يكون الكتالوج كبير) */
final readonly class LabelReading
{
    /** @param list<string> $keywords */
    public function __construct(
        public ?string $barcode,
        public array $keywords,
    ) {}
}

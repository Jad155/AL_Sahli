<?php

namespace App\DTOs;

/**
 * وحدة منتج متل ما انبعتت. $sent = الحقول الاختيارية يلي انبعتت فعلاً:
 * يلي ما انبعت بيضل متل ما هو على الوحدة الموجودة (نفس unit_id).
 */
final readonly class ProductUnitData
{
    /**
     * @param  array<string, ?float>  $prices  [first|second => السعر] يلي انبعتوا بس
     * @param  array<string, mixed>  $sent  barcode ونسب الخصم يلي انبعتوا بس
     */
    public function __construct(
        public int $unitId,
        public int $factor,
        public bool $isBase,
        public int $sortOrder,
        public array $prices = [],
        public array $sent = [],
    ) {}
}

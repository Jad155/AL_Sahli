<?php

namespace App\DTOs;

/** بند بفاتورة شراء. الأسعار بالعملة يلي انكتبت فيها الفاتورة (بتتحول للدولار بالخدمة). */
final readonly class PurchaseItemData
{
    public function __construct(
        public ?int $productId,
        public ?string $barcode,
        public int $quantity,
        public ?float $unitCost,    // سعر الشراء للقطعة (مطلوب بالطلب)
        public ?float $firstPrice,  // اختياري: سعر أول جديد للمنتج
        public ?float $secondPrice, // اختياري: سعر ثاني جديد للمنتج
    ) {}
}

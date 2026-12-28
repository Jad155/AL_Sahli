<?php

namespace App\DTOs;

/** بند بفاتورة شراء. الأسعار بالعملة يلي انكتبت فيها الفاتورة (بتتحول للدولار بالخدمة). */
final readonly class PurchaseItemData
{
    public function __construct(
        public ?int $productId,
        public ?string $barcode,
        public int $quantity,       // بوحدة السطر
        public ?float $unitCost,    // سعر الشراء لوحدة السطر (مطلوب بالطلب)
        public ?float $firstPrice,  // اختياري: سعر أول جديد لوحدة السطر
        public ?float $secondPrice, // اختياري: سعر ثاني جديد لوحدة السطر
        public ?int $productUnitId = null, // null = وحدة الباركود، وإلا الوحدة الأساسية
    ) {}
}

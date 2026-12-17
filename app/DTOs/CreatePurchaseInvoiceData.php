<?php

namespace App\DTOs;

use App\Enums\Currency;

final readonly class CreatePurchaseInvoiceData
{
    /** @param list<PurchaseItemData> $items */
    public function __construct(
        public ?string $supplierName,
        public ?string $supplierInvoiceNumber,
        public string $purchasedAt,
        public Currency $currency,
        public bool $updateCostPrice,
        public ?string $notes,
        public array $items,
        public int $actorId,
    ) {}
}

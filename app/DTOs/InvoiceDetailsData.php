<?php

namespace App\DTOs;

final readonly class InvoiceDetailsData
{
    /** @param array{customer_id?: int|null, notes?: string|null, price_tier?: string} $changes */
    public function __construct(
        public array $changes,
        public int $actorId,
        public ?string $reason = null,
    ) {}
}
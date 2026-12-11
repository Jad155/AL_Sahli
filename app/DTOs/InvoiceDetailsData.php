<?php

namespace App\DTOs;

final readonly class InvoiceDetailsData
{
    /** @param array{customer_id?: int|null, notes?: string|null} $changes */
    public function __construct(public array $changes) {}
}
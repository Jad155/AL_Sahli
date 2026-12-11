<?php

namespace App\DTOs;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\ReturnSettlement;

final readonly class CreateReturnData
{
    /** @param list<ReturnItemData> $items */
    public function __construct(
        public array $items,
        public ReturnSettlement $settlement,
        public Currency $refundCurrency,
        public PaymentMethod $refundMethod,
        public ?string $reason,
        public bool $overrideWindow,
        public bool $canOverrideWindow,
        public int $processedBy,
    ) {}

    /** @param list<ReturnItemData> $items */
    public function withItems(array $items): self
    {
        return new self(
            $items,
            $this->settlement,
            $this->refundCurrency,
            $this->refundMethod,
            $this->reason,
            $this->overrideWindow,
            $this->canOverrideWindow,
            $this->processedBy,
        );
    }
}

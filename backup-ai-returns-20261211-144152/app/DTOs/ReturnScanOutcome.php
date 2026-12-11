<?php

namespace App\DTOs;

use App\Enums\ReturnScanStatus;
use App\Models\InvoiceItem;
use App\Models\InvoiceReturn;
use Illuminate\Support\Collection;

final readonly class ReturnScanOutcome
{
    /** @param Collection<int, InvoiceItem> $candidateItems */
    public function __construct(
        public ReturnScanStatus $status,
        public ProductMatch $match,
        public int $quantity,
        public ?InvoiceReturn $return = null,
        public Collection $candidateItems = new Collection,
    ) {}
}

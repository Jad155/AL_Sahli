<?php

namespace App\DTOs;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\ReturnSettlement;

/**
 * إصدار فاتورة جديدة بعد المرتجع:
 * settlement = شو منعمل بالمبلغ الزايد إذا الزبون كان دافع أكتر من قيمة الفاتورة الجديدة
 * (refund = منرجعلو كاش، store_credit = رصيد عحسابو)
 */
final readonly class ReissueInvoiceData
{
    /** @param list<ReturnItemData> $items عناصر بترجع بنفس الطلب (اختياري) */
    public function __construct(
        public ReturnSettlement $settlement,
        public Currency $refundCurrency,
        public PaymentMethod $refundMethod,
        public ?string $reason,
        public int $actorId,
        public array $items = [],
        public bool $overrideWindow = false,
        public bool $canOverrideWindow = false,
    ) {}

    public function toDeferredReturn(): CreateReturnData
    {
        return new CreateReturnData(
            items: $this->items,
            settlement: ReturnSettlement::Deferred,
            refundCurrency: $this->refundCurrency,
            refundMethod: $this->refundMethod,
            reason: $this->reason,
            overrideWindow: $this->overrideWindow,
            canOverrideWindow: $this->canOverrideWindow,
            processedBy: $this->actorId,
        );
    }
}

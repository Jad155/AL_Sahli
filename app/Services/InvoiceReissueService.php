<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Contracts\Repositories\InvoiceRepositoryInterface;
use App\DTOs\CreateReturnData;
use App\DTOs\PaymentData;
use App\DTOs\ReissueInvoiceData;
use App\DTOs\ReturnItemData;
use App\DTOs\SettleInvoiceData;
use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReissueReason;
use App\Enums\ReturnSettlement;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceReturn;
use App\Support\Amount;
use App\Support\ErrorCode;
use Illuminate\Database\ConnectionInterface;

/**
 * الفاتورة البديلة:
 * 1) المرتجع: الزبون بيكبس على العنصر => بيرجع عالمخزون (returnItem)،
 *    ولما يخلص => الفاتورة القديمة بتنلغى وبتطلع فاتورة جديدة بالعناصر الباقية (reissueAfterReturn)
 * 2) تسديد الدين: الزبون بيدفع الباقي => بتنلغى القديمة وبتطلع جديدة فيها الدفع (settle)
 * بالحالتين: الفاتورة الجديدة ما بتنقّص شي من المخزون (البضاعة منباعة من قبل).
 */
class InvoiceReissueService
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly ReturnService $returns,
        private readonly PaymentService $payments,
        private readonly ConnectionInterface $db,
    ) {}

    /** كبسة على عنصر: بيرجع عالمخزون وبينشال من الفاتورة (الحساب لما تطلع الفاتورة الجديدة) */
    public function returnItem(Invoice $invoice, InvoiceItem $item, ?int $quantity, bool $restock, CreateReturnData $base): InvoiceReturn
    {
        abort_unless((int) $item->invoice_id === (int) $invoice->id, 404, 'البند لا يتبع هذه الفاتورة.');

        $available = $item->quantity - $item->returned_quantity;

        if ($available <= 0) {
            throw BusinessException::rule(
                ErrorCode::RETURN_QUANTITY_EXCEEDED, 'item', "«{$item->displayName()}» أُرجع بالكامل مسبقاً."
            );
        }

        return $this->returns->create($invoice, new CreateReturnData(
            items: [new ReturnItemData($item->id, $quantity ?? $available, $restock)],
            settlement: ReturnSettlement::Deferred,
            refundCurrency: $base->refundCurrency,
            refundMethod: $base->refundMethod,
            reason: $base->reason,
            overrideWindow: $base->overrideWindow,
            canOverrideWindow: $base->canOverrideWindow,
            processedBy: $base->processedBy,
        ));
    }

    /**
     * الزبون خلص ترجيع: بتنلغى الفاتورة القديمة وبتطلع جديدة بالعناصر يلي ما رجعها.
     * إذا رجّع كل شي: بتنلغى القديمة بدون فاتورة جديدة.
     */
    public function reissueAfterReturn(Invoice $invoice, ReissueInvoiceData $data): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $data) {
            if ($data->items !== []) {
                $this->returns->create($invoice, $data->toDeferredReturn());
            }

            $invoice = $this->invoices->lockForUpdate($invoice->id);
            $this->assertFinal($invoice);

            if ((int) $invoice->items()->sum('returned_quantity') === 0) {
                throw BusinessException::rule(
                    ErrorCode::NOTHING_TO_REISSUE, 'invoice', 'لا توجد أصناف مرتجعة من هذه الفاتورة. سجّل صنفاً مرتجعاً أولاً.'
                );
            }

            if ($data->settlement === ReturnSettlement::StoreCredit && $invoice->customer_id === null) {
                throw BusinessException::rule(
                    ErrorCode::CUSTOMER_REQUIRED, 'settlement', 'الرصيد يتطلب فاتورة مرتبطة بزبون. اختر إعادة المبلغ إلى الزبون.'
                );
            }

            return $this->reissue($invoice, ReissueReason::Return, $data);
        });
    }

    /** تسديد الباقي (أو جزء منه) وطباعة فاتورة جديدة بدون تنقيص المخزون */
    public function settle(Invoice $invoice, SettleInvoiceData $data): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $data) {
            $invoice = $this->invoices->lockForUpdate($invoice->id);
            $this->assertFinal($invoice);

            if ($invoice->customer_id === null) {
                throw BusinessException::rule(ErrorCode::CUSTOMER_REQUIRED, 'invoice', 'هذه الفاتورة غير مرتبطة بزبون.');
            }

            $due = $invoice->due();

            if ($due->isSettled()) {
                throw BusinessException::rule(
                    ErrorCode::ALREADY_PAID, 'invoice', 'هذه الفاتورة مدفوعة بالكامل ولا دين عليها.'
                );
            }

            $amount = $data->amount ?? $this->payments->fullAmount($due, $data->currency);

            $this->payments->payInvoice($invoice, new PaymentData(
                $amount, $data->currency, $data->method, $data->note ?? "تسديد دين فاتورة {$invoice->invoice_number}", $data->actorId
            ));

            return $this->reissue(
                $invoice->refresh(),
                ReissueReason::Settlement,
                new ReissueInvoiceData(ReturnSettlement::Refund, Currency::Usd, $data->method, null, $data->actorId),
            );
        });
    }

    private function reissue(Invoice $old, ReissueReason $reason, ReissueInvoiceData $data): Invoice
    {
        $old->load('items');
        $rate = (float) $old->exchange_rate;

        $remaining = $old->items
            ->map(fn (InvoiceItem $i) => ['item' => $i, 'qty' => $i->quantity - (int) $i->returned_quantity])
            ->filter(fn (array $r) => $r['qty'] > 0)
            ->values();

        $newTotal = $remaining->reduce(
            fn (Amount $sum, array $r) => $sum->plus($r['item']->adjustedTotal($r['qty'])),
            Amount::zero()
        );

        // الدفعات الحقيقية على القديمة، والمبالغ يلي انردت/انحسبت رصيد بمرتجعات عادية سابقة
        $realPaid = $this->payments->realPaid($old);
        $alreadyGivenBack = $old->returns()->where('deferred', false)->get()->reduce(
            fn (Amount $sum, InvoiceReturn $r) => $sum
                ->plus(new Amount((float) $r->refund_usd, (float) $r->refund_syp))
                ->plus(new Amount((float) $r->store_credit_usd, (float) $r->store_credit_syp)),
            Amount::zero()
        );

        $settles = $realPaid->usd >= $newTotal->usd || $realPaid->syp >= $newTotal->syp;
        $move = $settles ? $newTotal : $realPaid;
        $excess = $settles ? $realPaid->minus($newTotal)->minus($alreadyGivenBack) : Amount::zero();

        if ($excess->usd <= PaymentStatus::TOLERANCE || $excess->syp <= 0) {
            $excess = Amount::zero();
        }

        $new = null;

        if ($remaining->isNotEmpty()) {
            $new = $this->createReplacement($old, $reason, $remaining->all(), $rate);
        }

        $release = $data->settlement === ReturnSettlement::StoreCredit ? $excess : Amount::zero();

        if ($new !== null) {
            $this->payments->transferToReissuedInvoice($old, $new, $move, $release, $settles);
        } elseif (! $release->isSettled()) {
            // ما ضل شي: كل الزايد بيصير رصيد
            $this->payments->transferToReissuedInvoice($old, $old, Amount::zero(), $release);
        }

        $this->settleDeferredReturns($old, $new, $data, $excess);

        $this->invoices->update($old, [
            'status' => $new !== null ? InvoiceStatus::Replaced : InvoiceStatus::Cancelled,
            'replaced_by_invoice_id' => $new?->id,
            'reissue_reason' => $reason,
        ]);

        return $this->invoices->loadDetails(($new ?? $old)->refresh());
    }

    /** @param list<array{item: InvoiceItem, qty: int}> $remaining */
    private function createReplacement(Invoice $old, ReissueReason $reason, array $remaining, float $rate): Invoice
    {
        $new = $this->invoices->create([
            'customer_id' => $old->customer_id,
            'seller_id' => $old->seller_id,
            'price_tier' => $old->price_tier,
            'exchange_rate' => $rate,
            'status' => InvoiceStatus::Final,
            'notes' => trim(($old->notes ? $old->notes.' | ' : '')."بدلاً من الفاتورة {$old->invoice_number} ({$reason->label()})"),
            // تاريخ البيع الأصلي (مدة الإرجاع والتقارير ما بتتغير)
            'finalized_at' => $old->finalized_at,
            'due_date' => $old->due_date,
            'replaces_invoice_id' => $old->id,
            'reissue_reason' => $reason,
        ]);

        $real = $adjusted = Amount::zero();

        foreach ($remaining as ['item' => $item, 'qty' => $qty]) {
            // بدون أي حركة مخزون، ونفس أسعار السطر القديم
            $this->invoices->createItem($new, [
                'quantity' => $qty,
            ] + $item->only([
                'product_id', 'product_name', 'product_unit_id', 'unit_name', 'unit_factor', 'price_tier', 'cost_price_usd',
                'real_unit_price_usd', 'real_unit_price_syp', 'adjusted_unit_price_usd', 'adjusted_unit_price_syp',
            ]));

            $real = $real->plus($item->realTotal($qty));
            $adjusted = $adjusted->plus($item->adjustedTotal($qty));
        }

        return $this->invoices->update($new, [
            'real_total_usd' => $real->usd,
            'adjusted_total_usd' => $adjusted->usd,
            'real_total_syp' => $real->syp,
            'adjusted_total_syp' => $adjusted->syp,
            'payment_status' => PaymentStatus::resolve($adjusted, Amount::zero()),
        ]);
    }

    /** المرتجعات المؤجلة صار إلها حساب: منسجّل المبلغ الزايد (كاش أو رصيد) على آخر مرتجع */
    private function settleDeferredReturns(Invoice $old, ?Invoice $new, ReissueInvoiceData $data, Amount $excess): void
    {
        $deferred = $old->returns()->where('deferred', true)->orderBy('id')->get();

        foreach ($deferred as $index => $return) {
            $isLast = $index === $deferred->count() - 1;
            $changes = ['deferred' => false, 'reissued_invoice_id' => $new?->id];

            if ($isLast && ! $excess->isSettled()) {
                if ($data->settlement === ReturnSettlement::StoreCredit) {
                    $changes += ['store_credit_usd' => $excess->usd, 'store_credit_syp' => $excess->syp];
                } else {
                    $changes += [
                        'refund_usd' => $excess->usd,
                        'refund_syp' => $excess->syp,
                        'refund_currency' => $data->refundCurrency->value,
                        'refund_method' => $data->refundMethod->value,
                        'refund_amount' => $data->refundCurrency === Currency::Syp
                            ? $excess->syp
                            : $excess->usd,
                    ];
                }
            }

            $return->update($changes);
        }
    }

    private function assertFinal(Invoice $invoice): void
    {
        if ($invoice->status === InvoiceStatus::Replaced) {
            throw BusinessException::rule(
                ErrorCode::INVOICE_REPLACED, 'invoice', 'أُلغيت هذه الفاتورة وصدرت بدلاً منها فاتورة جديدة.'
            );
        }

        if ($invoice->status !== InvoiceStatus::Final) {
            throw BusinessException::rule(ErrorCode::INVOICE_NOT_FINAL, 'invoice', 'هذه العملية متاحة للفواتير النهائية فقط.');
        }
    }
}

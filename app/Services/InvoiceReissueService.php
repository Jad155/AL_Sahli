<?php

namespace App\Services;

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
use App\Support\SypRounding;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;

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
            throw ValidationException::withMessages([
                'item' => "«{$item->product_name}» راجع كلو من قبل.",
            ]);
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
                throw ValidationException::withMessages([
                    'invoice' => 'ما في ولا عنصر مرتجع من هي الفاتورة. رجّع عنصر أولاً أو ابعت items.',
                ]);
            }

            if ($data->settlement === ReturnSettlement::StoreCredit && $invoice->customer_id === null) {
                throw ValidationException::withMessages([
                    'settlement' => 'الرصيد بدو فاتورة مربوطة بزبون. استخدم refund.',
                ]);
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
                throw ValidationException::withMessages(['invoice' => 'هي الفاتورة مو مربوطة بزبون.']);
            }

            $dueUsd = max(0.0, round((float) $invoice->adjusted_total_usd - (float) $invoice->paid_usd, 4));

            if ($dueUsd <= PaymentStatus::TOLERANCE) {
                throw ValidationException::withMessages(['invoice' => 'هي الفاتورة مدفوعة بالكامل، ما عليها دين.']);
            }

            // كل الباقي: بالليرة = مجموع الفاتورة المقرّب - المدفوع بالليرة (بدون فروقات تقريب)
            $dueSyp = max(0.0, round(
                (float) $invoice->adjusted_total_syp - round((float) $invoice->paid_usd * $invoice->sypRate(), 2), 2
            ));
            $amount = $data->amount ?? ($data->currency === Currency::Syp ? $dueSyp : $dueUsd);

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

        $newTotal = round($remaining->sum(fn (array $r) => $r['qty'] * (float) $r['item']->adjusted_unit_price_usd), 4);

        // الدفعات الحقيقية على القديمة، والمبالغ يلي انردت/انحسبت رصيد بمرتجعات عادية سابقة
        $realPaid = $this->payments->realPaidUsd($old);
        $settledReturns = $old->returns()->where('deferred', false)->get();
        $alreadyGivenBack = round(
            (float) $settledReturns->sum('refund_usd') + (float) $settledReturns->sum('store_credit_usd'), 4
        );

        $moveUsd = min($realPaid, $newTotal);
        $excessUsd = max(0.0, round($realPaid - $newTotal - $alreadyGivenBack, 4));

        if ($excessUsd <= PaymentStatus::TOLERANCE) {
            $excessUsd = 0.0;
        }

        $new = null;

        if ($remaining->isNotEmpty()) {
            $new = $this->createReplacement($old, $reason, $remaining->all(), $rate);
        }

        $releaseUsd = $data->settlement === ReturnSettlement::StoreCredit ? $excessUsd : 0.0;

        if ($new !== null) {
            $this->payments->transferToReissuedInvoice($old, $new, $moveUsd, $releaseUsd);
        } elseif ($releaseUsd > 0) {
            // ما ضل شي: كل الزايد بيصير رصيد
            $this->payments->transferToReissuedInvoice($old, $old, 0.0, $releaseUsd);
        }

        $this->settleDeferredReturns($old, $new, $data, $excessUsd, $rate);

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
            'notes' => trim(($old->notes ? $old->notes.' | ' : '')."بدل الفاتورة {$old->invoice_number} ({$reason->label()})"),
            // تاريخ البيع الأصلي (مدة الإرجاع والتقارير ما بتتغير)
            'finalized_at' => $old->finalized_at,
            'due_date' => $old->due_date,
            'replaces_invoice_id' => $old->id,
            'reissue_reason' => $reason,
        ]);

        $realUsd = $adjustedUsd = $realSyp = $adjustedSyp = 0.0;

        foreach ($remaining as ['item' => $item, 'qty' => $qty]) {
            // بدون أي حركة مخزون
            $this->invoices->createItem($new, [
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'quantity' => $qty,
                'cost_price_usd' => $item->cost_price_usd,
                'real_unit_price_usd' => $item->real_unit_price_usd,
                'adjusted_unit_price_usd' => $item->adjusted_unit_price_usd,
            ]);

            $realUsd += $qty * (float) $item->real_unit_price_usd;
            $adjustedUsd += $qty * (float) $item->adjusted_unit_price_usd;
            $realSyp += $qty * SypRounding::unitPrice($item->real_unit_price_usd, $rate);
            $adjustedSyp += $qty * SypRounding::unitPrice($item->adjusted_unit_price_usd, $rate);
        }

        return $this->invoices->update($new, [
            'real_total_usd' => round($realUsd, 4),
            'adjusted_total_usd' => round($adjustedUsd, 4),
            'real_total_syp' => round($realSyp, 2),
            'adjusted_total_syp' => round($adjustedSyp, 2),
            'payment_status' => PaymentStatus::resolve(round($adjustedUsd, 4), 0.0),
        ]);
    }

    /** المرتجعات المؤجلة صار إلها حساب: منسجّل المبلغ الزايد (كاش أو رصيد) على آخر مرتجع */
    private function settleDeferredReturns(Invoice $old, ?Invoice $new, ReissueInvoiceData $data, float $excessUsd, float $rate): void
    {
        $deferred = $old->returns()->where('deferred', true)->orderBy('id')->get();

        foreach ($deferred as $index => $return) {
            $isLast = $index === $deferred->count() - 1;
            $changes = ['deferred' => false, 'reissued_invoice_id' => $new?->id];

            if ($isLast && $excessUsd > 0) {
                if ($data->settlement === ReturnSettlement::StoreCredit) {
                    $changes['store_credit_usd'] = $excessUsd;
                } else {
                    $changes += [
                        'refund_usd' => $excessUsd,
                        'refund_currency' => $data->refundCurrency->value,
                        'refund_method' => $data->refundMethod->value,
                        'refund_amount' => $data->refundCurrency === Currency::Syp
                            ? SypRounding::round($excessUsd * $rate)
                            : round($excessUsd, 4),
                    ];
                }
            }

            $return->update($changes);
        }
    }

    private function assertFinal(Invoice $invoice): void
    {
        if ($invoice->status === InvoiceStatus::Replaced) {
            throw ValidationException::withMessages([
                'invoice' => 'هي الفاتورة انلغت وطلعت بدالها فاتورة جديدة.',
            ]);
        }

        if ($invoice->status !== InvoiceStatus::Final) {
            throw ValidationException::withMessages(['invoice' => 'هالعملية بس للفواتير النهائية.']);
        }
    }
}

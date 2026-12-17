<?php

namespace App\Services;

use App\Contracts\Repositories\InvoiceRepositoryInterface;
use App\Contracts\Repositories\PaymentRepositoryInterface;
use App\DTOs\PaymentData;
use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private readonly PaymentRepositoryInterface $payments,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly CurrencyConverter $converter,
        private readonly ConnectionInterface $db,
    ) {}

    /** دفعة على فاتورة محددة (تُحوَّل العملة بسعر صرف الفاتورة نفسه) */
    public function payInvoice(Invoice $invoice, PaymentData $data): Payment
    {
        return $this->db->transaction(function () use ($invoice, $data) {
            $invoice = $this->invoices->lockForUpdate($invoice->id);

            if ($invoice->status !== InvoiceStatus::Final) {
                throw ValidationException::withMessages([
                    'invoice' => 'يمكن تسجيل الدفعات على الفواتير النهائية فقط.',
                ]);
            }

            if ($invoice->returns()->where('deferred', true)->exists()) {
                throw ValidationException::withMessages([
                    'invoice' => 'في عناصر مرتجعة من هي الفاتورة لسا ما طلعتلها فاتورة جديدة، طلّع الفاتورة الجديدة أولاً.',
                ]);
            }

            // دفعات الليرة بتتحول بسعر الفاتورة الفعلي (مجموع الليرة المقرّب ÷ مجموع الدولار)
            $rate = $data->currency === Currency::Syp ? $invoice->sypRate() : (float) $invoice->exchange_rate;
            $usd = $this->converter->toUsd($data->amount, $data->currency, $rate);
            $due = $this->dueUsd($invoice);

            if ($usd > $due + PaymentStatus::TOLERANCE) {
                throw ValidationException::withMessages([
                    'amount' => sprintf(
                        'المبلغ أكبر من المتبقي على الفاتورة (%s $ = %s ل.س).',
                        number_format($due, 2),
                        number_format($due * $invoice->sypRate(), 2)
                    ),
                ]);
            }

            // دفع المتبقي بالليرة بالضبط = تسديد كامل (بدون فروقات تقريب)
            if ($due - $usd <= PaymentStatus::TOLERANCE * 5 && $data->currency === Currency::Syp) {
                $usd = $due;
            }

            $payment = $this->record($invoice->customer_id, $data, $rate, $usd);
            $this->allocate($payment, $invoice, min($usd, $due));

            return $payment->load(['allocations.invoice:id,invoice_number']);
        });
    }

    /** دفعة عامة على حساب الزبون: توزَّع على الأقدم أولاً والباقي رصيد له */
    public function payOnAccount(Customer $customer, PaymentData $data): Payment
    {
        return $this->db->transaction(function () use ($customer, $data) {
            $rate = $this->converter->rate();
            $usd = $this->converter->toUsd($data->amount, $data->currency, $rate);

            $payment = $this->record($customer->id, $data, $rate, $usd);
            $remaining = $usd;

            foreach ($this->payments->openInvoicesForUpdate($customer->id) as $invoice) {
                if ($remaining <= 0.0001) {
                    break;
                }

                $allocation = min($remaining, $this->dueUsd($invoice));

                if ($allocation <= 0) {
                    continue;
                }

                $this->allocate($payment, $invoice, $allocation);
                $remaining -= $allocation;
            }

            return $payment->load(['customer:id,name', 'allocations.invoice:id,invoice_number']);
        });
    }

    /** استخدام رصيد الزبون (دفعات زائدة أو رصيد مرتجعات) لتسديد فواتيره المفتوحة */
    public function applyCredit(Customer $customer): array
    {
        return $this->db->transaction(function () use ($customer) {
            $credits = $this->payments->unallocatedPayments($customer->id);
            $remaining = $credits
                ->mapWithKeys(fn (Payment $p) => [$p->id => round((float) $p->unallocated_usd, 4)])
                ->all();

            $applied = 0.0;
            $touched = [];

            foreach ($this->payments->openInvoicesForUpdate($customer->id) as $invoice) {
                $due = $this->dueUsd($invoice);

                foreach ($credits as $payment) {
                    if ($due <= 0.0001) {
                        break;
                    }

                    $available = $remaining[$payment->id] ?? 0.0;

                    if ($available <= 0.0001) {
                        continue;
                    }

                    $take = min($available, $due);

                    $this->allocate($payment, $invoice, $take);

                    $remaining[$payment->id] -= $take;
                    $due -= $take;
                    $applied += $take;
                    $touched[$invoice->id] = true;
                }
            }

            return [
                'applied' => [
                    'usd' => round($applied, 2),
                    'syp' => $this->converter->usdToSyp($applied),
                ],
                'invoices_touched' => count($touched),
            ];
        });
    }

    /** قيد خصم من دين فاتورة ناتج عن مرتجع (يُستدعى داخل transaction المرتجع) */
    public function applyReturnCredit(Invoice $invoice, float $usd, int $userId, string $note): Payment
    {
        $payment = $this->record(
            $invoice->customer_id,
            new PaymentData($usd, Currency::Usd, PaymentMethod::ReturnCredit, $note, $userId),
            (float) $invoice->exchange_rate,
            $usd
        );

        $this->allocate($payment, $invoice, $usd);

        return $payment;
    }

    /** رصيد لصالح الزبون ناتج عن مرتجع (بدون تخصيص لفاتورة) */
    public function grantStoreCredit(int $customerId, float $usd, float $rate, int $userId, string $note): Payment
    {
        return $this->record(
            $customerId,
            new PaymentData($usd, Currency::Usd, PaymentMethod::ReturnCredit, $note, $userId),
            $rate,
            $usd
        );
    }

    /**
     * تغيير حالة الدفع لفاتورة (أدمن + سوبر أدمن):
     * - paid   => بيسجّل دفعة بكل الباقي (بالدولار أو بالليرة المقرّبة)
     * - unpaid => بيبطل الدفعات المسجّلة على هالفاتورة لحالها، فبترجع دين كامل
     */
    public function markInvoicePaid(Invoice $invoice, Currency $currency, PaymentMethod $method, ?string $note, int $userId): Invoice
    {
        $due = $this->dueUsd($invoice);

        if ($due <= PaymentStatus::TOLERANCE) {
            throw ValidationException::withMessages(['payment_status' => 'الفاتورة مدفوعة بالكامل أصلاً.']);
        }

        $amount = $currency === Currency::Syp ? round($due * $invoice->sypRate(), 2) : $due;

        $this->payInvoice($invoice, new PaymentData($amount, $currency, $method, $note ?? 'تسديد كامل الباقي', $userId));

        return $invoice->refresh();
    }

    public function markInvoiceUnpaid(Invoice $invoice, string $reason, int $userId): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $reason, $userId) {
            $invoice = $this->invoices->lockForUpdate($invoice->id);

            if ($invoice->status !== InvoiceStatus::Final) {
                throw ValidationException::withMessages(['payment_status' => 'يمكن تغيير حالة الدفع للفواتير النهائية فقط.']);
            }

            $allocations = $this->payments->realAllocationsForUpdate($invoice->id);

            if ($allocations->isEmpty()) {
                throw ValidationException::withMessages(['payment_status' => 'ما في دفعات على هالفاتورة، هي أصلاً دين.']);
            }

            $payments = Payment::query()->with('allocations')->whereIn('id', $allocations->pluck('payment_id')->unique())->get();

            foreach ($payments as $payment) {
                $onlyThisInvoice = $payment->allocations->every(fn ($a) => (int) $a->invoice_id === (int) $invoice->id);
                $fullyAllocated = abs((float) $payment->amount_usd - (float) $payment->allocations->sum('amount_usd')) <= PaymentStatus::TOLERANCE;

                if (! $onlyThisInvoice || ! $fullyAllocated) {
                    throw ValidationException::withMessages([
                        'payment_status' => "الدفعة رقم {$payment->id} موزّعة على فواتير تانية أو رصيد للزبون، أبطلها من قائمة الدفعات (سوبر أدمن).",
                    ]);
                }
            }

            foreach ($payments as $payment) {
                $this->void($payment, $reason, $userId);
            }

            return $invoice->refresh();
        });
    }

    /** إبطال دفعة (تصحيح خطأ): تبقى في السجل وتعود الفواتير غير مسدّدة */
    public function void(Payment $payment, string $reason, int $userId): Payment
    {
        return $this->db->transaction(function () use ($payment, $reason, $userId) {
            $payment = $this->payments->lockForUpdate($payment);

            if ($payment->method === PaymentMethod::ReturnCredit) {
                throw ValidationException::withMessages([
                    'payment' => 'هذا القيد ناتج عن مرتجع ولا يُبطل مباشرة.',
                ]);
            }

            if ($payment->voided_at !== null) {
                throw ValidationException::withMessages(['payment' => 'هذه الدفعة مُبطلة مسبقاً.']);
            }

            $this->payments->update($payment, [
                'voided_at' => now(),
                'voided_by' => $userId,
                'void_reason' => $reason,
            ]);

            $payment->load('allocations');

            foreach ($payment->allocations->pluck('invoice_id')->unique() as $invoiceId) {
                $this->refreshInvoice($this->invoices->lockForUpdate((int) $invoiceId));
            }

            return $payment->load(['customer:id,name', 'receiver:id,name', 'allocations.invoice:id,invoice_number']);
        });
    }

    /**
     * بعد إصدار فاتورة بديلة: ننقل الدفعات الحقيقية من الفاتورة القديمة للجديدة لحد $moveUsd،
     * وبعدها نحرر $releaseUsd (بيصير رصيد للزبون). الباقي بيضل عالقديمة (انرد للزبون كاش).
     */
    public function transferToReissuedInvoice(Invoice $old, Invoice $new, float $moveUsd, float $releaseUsd): void
    {
        $toMove = round($moveUsd, 4);
        $toRelease = round($releaseUsd, 4);

        foreach ($this->payments->realAllocationsForUpdate($old->id) as $allocation) {
            $available = (float) $allocation->amount_usd;

            if ($toMove > 0.00005) {
                $take = min($available, $toMove);
                $this->payments->moveAllocation($allocation, $new->id, $take);
                $toMove = round($toMove - $take, 4);
                $available = round($available - $take, 4);

                if ($available <= 0.00005) {
                    continue;
                }

                $allocation->refresh();
            }

            if ($toRelease > 0.00005) {
                $take = min($available, $toRelease);
                $this->payments->releaseAllocation($allocation, $take);
                $toRelease = round($toRelease - $take, 4);
            }
        }

        $this->refresh($old);
        $this->refresh($new);
    }

    /** إعادة حساب المدفوع وحالة الدفع لفاتورة */
    public function refresh(Invoice $invoice): void
    {
        $this->refreshInvoice($invoice);
    }

    /** مجموع الدفعات الحقيقية (مو قيود مرتجعات) على فاتورة */
    public function realPaidUsd(Invoice $invoice): float
    {
        return round((float) $this->payments->realAllocationsForUpdate($invoice->id)->sum('amount_usd'), 4);
    }

    private function record(?int $customerId, PaymentData $data, float $rate, float $usd): Payment
    {
        return $this->payments->create([
            'customer_id' => $customerId !== null ? (int) $customerId : null,
            'received_by' => $data->receivedBy,
            'currency' => $data->currency,
            'amount' => $data->amount,
            'exchange_rate' => $rate,
            'amount_usd' => $usd,
            'method' => $data->method,
            'note' => $data->note,
            'paid_at' => now(),
        ]);
    }

    private function allocate(Payment $payment, Invoice $invoice, float $amountUsd): void
    {
        $this->payments->createAllocation($payment, $invoice, $amountUsd);
        $this->refreshInvoice($invoice);
    }

    private function refreshInvoice(Invoice $invoice): void
    {
        $paid = round($this->payments->allocatedToInvoice($invoice->id), 4);

        $this->invoices->update($invoice, [
            'paid_usd' => $paid,
            'payment_status' => PaymentStatus::resolve((float) $invoice->adjusted_total_usd, $paid),
        ]);
    }

    private function dueUsd(Invoice $invoice): float
    {
        return max(0.0, round((float) $invoice->adjusted_total_usd - (float) $invoice->paid_usd, 4));
    }
}
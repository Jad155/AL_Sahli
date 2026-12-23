<?php

namespace App\Services;

use App\Contracts\Repositories\InvoiceRepositoryInterface;
use App\Contracts\Repositories\PaymentRepositoryInterface;
use App\DTOs\PaymentData;
use App\Enums\Currency;
use App\Enums\InvoiceAuditAction;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessException;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Support\Amount;
use App\Support\ErrorCode;
use App\Support\MoneyRounding;
use App\Support\UsdAmount;
use Illuminate\Database\ConnectionInterface;

class PaymentService
{
    public function __construct(
        private readonly PaymentRepositoryInterface $payments,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly CurrencyConverter $converter,
        private readonly ConnectionInterface $db,
    ) {}

    /** دفعة على فاتورة محددة (المبلغ بيتسجّل بعملتو بالضبط، ليرة أو دولار) */
    public function payInvoice(Invoice $invoice, PaymentData $data): Payment
    {
        return $this->db->transaction(function () use ($invoice, $data) {
            $invoice = $this->invoices->lockForUpdate($invoice->id);

            if ($invoice->status !== InvoiceStatus::Final) {
                throw BusinessException::rule(
                    ErrorCode::INVOICE_NOT_FINAL, 'invoice', 'يمكن تسجيل الدفعات على الفواتير النهائية فقط.'
                );
            }

            if ($invoice->returns()->where('deferred', true)->exists()) {
                throw BusinessException::rule(
                    ErrorCode::DEFERRED_RETURN_PENDING, 'invoice', 'في عناصر مرتجعة من هي الفاتورة لسا ما طلعتلها فاتورة جديدة، طلّع الفاتورة الجديدة أولاً.'
                );
            }

            $due = $invoice->due();

            // المقارنة بنفس العملة يلي اندفعت، بدون تحويل
            if ($data->amount > ($data->currency === Currency::Usd ? MoneyRounding::usd($due->usd) : $due->syp)) {
                throw BusinessException::rule(
                    ErrorCode::AMOUNT_EXCEEDS_DUE,
                    'amount',
                    sprintf(
                    'المبلغ أكبر من المتبقي على الفاتورة (%s $ = %s ل.س).',
                    number_format($due->usd, 2),
                    number_format($due->syp)
                )
                );
            }

            $value = $due->take($data->amount, $data->currency, $invoice->sypRate());
            $payment = $this->record($invoice->customer_id, $data, (float) $invoice->exchange_rate, $value);
            $this->allocate($payment, $invoice, $value);

            return $payment->load(['allocations.invoice:id,invoice_number']);
        });
    }

    /** دفعة عامة على حساب الزبون: توزَّع على الأقدم أولاً والباقي رصيد له */
    public function payOnAccount(Customer $customer, PaymentData $data): Payment
    {
        return $this->db->transaction(function () use ($customer, $data) {
            $rate = $this->converter->rate();
            $payment = $this->record($customer->id, $data, $rate, $this->value($data, $rate));
            $allocated = 0.0; // بالدولار
            $left = $data->amount; // بعملة الدفعة

            foreach ($this->payments->openInvoicesForUpdate($customer->id) as $invoice) {
                if ($left <= 0) {
                    break;
                }

                $due = $invoice->due();

                // فاتورة على سعر صرف قديم: دفعة الليرة بتنحسب عليها بالدولار بسعر اليوم
                $viaUsd = $data->currency === Currency::Syp && (float) $invoice->exchange_rate !== $rate;
                $take = $viaUsd
                    ? $due->take(MoneyRounding::sypToUsd($left, $rate), Currency::Usd, $invoice->sypRate())
                    : $due->take($left, $data->currency, $invoice->sypRate());

                if ($take->isSettled()) {
                    continue;
                }

                $this->allocate($payment, $invoice, $take);
                $allocated = MoneyRounding::plus($allocated, $take->usd);
                $left = max(0.0, MoneyRounding::minus($left, $viaUsd
                    ? MoneyRounding::times($take->usd, $rate)
                    : $take->in($data->currency)));
            }

            if ($data->currency === Currency::Syp) {
                // قيمة الدفعة بالدولار = يلي توزّع فعلاً + الرصيد الباقي
                $this->payments->update($payment, [
                    'amount_usd' => MoneyRounding::plus($allocated, MoneyRounding::sypToUsd($left, $rate)),
                ]);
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

            $applied = Amount::zero();
            $touched = [];

            foreach ($this->payments->openInvoicesForUpdate($customer->id) as $invoice) {
                foreach ($credits as $payment) {
                    $due = $invoice->due();

                    if ($due->isSettled()) {
                        break;
                    }

                    $available = $remaining[$payment->id] ?? 0.0;

                    if ($available < 0.005) {
                        continue;
                    }

                    $take = $due->take($available, Currency::Usd, $invoice->sypRate());

                    $this->allocate($payment, $invoice, $take);

                    $remaining[$payment->id] = max(0.0, MoneyRounding::minus($available, $take->usd));
                    $applied = $applied->plus($take);
                    $touched[$invoice->id] = true;
                }
            }

            return [
                'applied' => [
                    'usd' => UsdAmount::of($applied->usd),
                    'syp' => $applied->syp,
                ],
                'invoices_touched' => count($touched),
            ];
        });
    }

    /** قيد خصم من دين فاتورة ناتج عن مرتجع (يُستدعى داخل transaction المرتجع) */
    public function applyReturnCredit(Invoice $invoice, Amount $credit, int $userId, string $note): Payment
    {
        $payment = $this->record(
            $invoice->customer_id,
            new PaymentData($credit->usd, Currency::Usd, PaymentMethod::ReturnCredit, $note, $userId),
            (float) $invoice->exchange_rate,
            $credit
        );

        $this->allocate($payment, $invoice, $credit);

        return $payment;
    }

    /** رصيد لصالح الزبون ناتج عن مرتجع (بدون تخصيص لفاتورة) */
    public function grantStoreCredit(int $customerId, Amount $credit, float $rate, int $userId, string $note): Payment
    {
        return $this->record(
            $customerId,
            new PaymentData($credit->usd, Currency::Usd, PaymentMethod::ReturnCredit, $note, $userId),
            $rate,
            $credit
        );
    }

    /**
     * تغيير حالة الدفع لفاتورة (أدمن + سوبر أدمن):
     * - paid   => بيسجّل دفعة بكل الباقي (بالدولار أو بالليرة المقرّبة)
     * - unpaid => بيبطل الدفعات المسجّلة على هالفاتورة لحالها، فبترجع دين كامل
     */
    public function markInvoicePaid(Invoice $invoice, Currency $currency, PaymentMethod $method, ?string $note, int $userId): Invoice
    {
        $due = $invoice->due();

        if ($due->isSettled()) {
            throw BusinessException::rule(ErrorCode::ALREADY_PAID, 'payment_status', 'الفاتورة مدفوعة بالكامل أصلاً.');
        }

        $this->payInvoice($invoice, new PaymentData($this->fullAmount($due, $currency), $currency, $method, $note ?? 'تسديد كامل الباقي', $userId));

        return $invoice->refresh();
    }

    public function markInvoiceUnpaid(Invoice $invoice, string $reason, int $userId): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $reason, $userId) {
            $invoice = $this->invoices->lockForUpdate($invoice->id);

            if ($invoice->status !== InvoiceStatus::Final) {
                throw BusinessException::rule(
                    ErrorCode::INVOICE_NOT_FINAL, 'payment_status', 'يمكن تغيير حالة الدفع للفواتير النهائية فقط.'
                );
            }

            // دين بلا زبون = ما حدا مطالب فيه
            if ($invoice->customer_id === null) {
                throw BusinessException::rule(
                    ErrorCode::CUSTOMER_REQUIRED, 'customer_id', 'اربط الفاتورة بزبون قبل ما ترجّعها دين.'
                );
            }

            $allocations = $this->payments->realAllocationsForUpdate($invoice->id);

            if ($allocations->isEmpty()) {
                throw BusinessException::rule(
                    ErrorCode::NO_PAYMENTS, 'payment_status', 'ما في دفعات على هالفاتورة، هي أصلاً دين.'
                );
            }

            $payments = Payment::query()->with('allocations')->whereIn('id', $allocations->pluck('payment_id')->unique())->get();

            foreach ($payments as $payment) {
                $onlyThisInvoice = $payment->allocations->every(fn ($a) => (int) $a->invoice_id === (int) $invoice->id);
                $fullyAllocated = abs((float) $payment->amount_usd - (float) $payment->allocations->sum('amount_usd')) < 0.01;

                if (! $onlyThisInvoice || ! $fullyAllocated) {
                    throw BusinessException::rule(
                        ErrorCode::PAYMENT_SHARED, 'payment_status', "الدفعة رقم {$payment->id} موزّعة على فواتير تانية أو رصيد للزبون، أبطلها من قائمة الدفعات (سوبر أدمن)."
                    );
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
                throw BusinessException::rule(
                    ErrorCode::PAYMENT_NOT_VOIDABLE, 'payment', 'هذا القيد ناتج عن مرتجع ولا يُبطل مباشرة.'
                );
            }

            if ($payment->voided_at !== null) {
                throw BusinessException::rule(ErrorCode::PAYMENT_ALREADY_VOIDED, 'payment', 'هذه الدفعة مُبطلة مسبقاً.');
            }

            $this->payments->update($payment, [
                'voided_at' => now(),
                'voided_by' => $userId,
                'void_reason' => $reason,
            ]);

            $payment->load('allocations');

            foreach ($payment->allocations->pluck('invoice_id')->unique() as $invoiceId) {
                $invoice = $this->invoices->lockForUpdate((int) $invoiceId);
                $this->refreshInvoice($invoice);
                $this->invoices->audit($invoice, InvoiceAuditAction::PaymentVoid, $userId, $reason, $payment->id);
            }

            return $payment->load(['customer:id,name', 'receiver:id,name', 'allocations.invoice:id,invoice_number']);
        });
    }

    /** كل الباقي بعملة الدفع */
    public function fullAmount(Amount $due, Currency $currency): float
    {
        return $currency === Currency::Syp ? $due->syp : MoneyRounding::usd($due->usd);
    }

    /**
     * بعد تعديل فاتورة نهائية عليها دفعات: كل دفعة بتضل بمبلغها بالعملة يلي اندفعت فيها،
     * والعملة التانية بتنحسب من جديد على المجموع الجديد. false = المجموع الجديد أقل من المدفوع.
     */
    public function reallocate(Invoice $invoice, Amount $total): bool
    {
        $due = $total;
        $rate = $total->usd > 0 && $total->syp > 0 ? $total->syp / $total->usd : (float) $invoice->exchange_rate;
        $changes = [];

        foreach ($this->payments->activeAllocationsForUpdate($invoice->id) as $allocation) {
            $currency = $allocation->payment->currency;
            $paid = $allocation->money()->in($currency);

            if ($paid > MoneyRounding::plus($due->in($currency), $currency === Currency::Usd ? 0.0051 : 0)) {
                return false;
            }

            $take = $due->take($paid, $currency, $rate);
            $changes[] = [$allocation, $take];
            $due = $due->minus($take);
        }

        foreach ($changes as [$allocation, $take]) {
            $old = $allocation->money();
            $payment = $allocation->payment;
            $this->payments->updateAllocation($allocation, $take);

            // قيمة الدفعة بالعملة المشتقة بتلحق التوزيع، والمبلغ المدفوع نفسه ما بيتغير
            $this->payments->update($payment, $payment->currency === Currency::Syp
                ? ['amount_usd' => MoneyRounding::plus($payment->amount_usd, $take->usd, -$old->usd)]
                : ['amount_syp' => MoneyRounding::plus($payment->amount_syp, $take->syp, -$old->syp)]);
        }

        return true;
    }

    /**
     * بعد إصدار فاتورة بديلة: ننقل الدفعات الحقيقية من الفاتورة القديمة للجديدة لحد $move،
     * وبعدها نحرر $release (بيصير رصيد للزبون). الباقي بيضل عالقديمة (انرد للزبون كاش).
     */
    public function transferToReissuedInvoice(Invoice $old, Invoice $new, Amount $move, Amount $release, bool $settles = false): void
    {
        $last = null;

        foreach ($this->payments->realAllocationsForUpdate($old->id) as $allocation) {
            $available = $allocation->money();

            if (! $move->isSettled()) {
                $take = $this->smaller($available, $move);
                $last = $this->payments->moveAllocation($allocation, $new->id, $take);
                $move = $move->minus($take);
                $available = $available->minus($take);

                if ($available->isSettled()) {
                    continue;
                }

                $allocation->refresh();
            }

            if (! $release->isSettled()) {
                $take = $this->smaller($available, $release);
                $this->payments->releaseAllocation($allocation, $take);
                $release = $release->minus($take);
            }
        }

        if ($settles && $last !== null) {
            $this->closeRoundingGap($new, $last);
        }

        $this->refresh($old);
        $this->refresh($new);
    }

    /**
     * الفاتورة البديلة مدفوعة بالكامل بعملة وحدة، والتانية المشتقة ممكن ينقصها سنتات من التقريب:
     * منكمّلها على آخر دفعة منقولة حتى ما يضل دين وهمي.
     */
    private function closeRoundingGap(Invoice $invoice, PaymentAllocation $last): void
    {
        $gap = $invoice->total()->minus($this->payments->allocatedToInvoice($invoice->id));

        if ($gap->usd <= 0 && $gap->syp <= 0) {
            return;
        }

        $this->payments->updateAllocation($last, $last->money()->plus($gap));
        $payment = $last->payment()->firstOrFail();
        $value = (new Amount((float) $payment->amount_usd, (float) $payment->amount_syp))->plus($gap);
        $this->payments->update($payment, ['amount_usd' => $value->usd, 'amount_syp' => $value->syp]);
    }

    /** إعادة حساب المدفوع وحالة الدفع لفاتورة */
    public function refresh(Invoice $invoice): void
    {
        $this->refreshInvoice($invoice);
    }

    /** المدفوع على الفاتورة (كل التخصيصات الشغّالة) */
    public function allocated(Invoice $invoice): Amount
    {
        return $this->payments->allocatedToInvoice($invoice->id);
    }

    /** مجموع الدفعات الحقيقية (مو قيود مرتجعات) على فاتورة */
    public function realPaid(Invoice $invoice): Amount
    {
        return $this->payments->realAllocationsForUpdate($invoice->id)
            ->reduce(fn (Amount $sum, $a) => $sum->plus($a->money()), Amount::zero());
    }

    private function record(?int $customerId, PaymentData $data, float $rate, Amount $value): Payment
    {
        return $this->payments->create([
            'customer_id' => $customerId !== null ? (int) $customerId : null,
            'received_by' => $data->receivedBy,
            'currency' => $data->currency,
            'amount' => $data->amount,
            'exchange_rate' => $rate,
            'amount_usd' => $value->usd,
            // دفعة الليرة بتنحفظ بالمبلغ يلي اندفع بالضبط
            'amount_syp' => $data->currency === Currency::Syp ? $data->amount : $value->syp,
            'method' => $data->method,
            'note' => $data->note,
            'paid_at' => now(),
        ]);
    }

    /** قيمة دفعة عالحساب بالعملتين بسعر اليوم */
    private function value(PaymentData $data, float $rate): Amount
    {
        return $data->currency === Currency::Syp
            ? new Amount(MoneyRounding::sypToUsd($data->amount, $rate), $data->amount)
            : new Amount($data->amount, MoneyRounding::syp(MoneyRounding::times($data->amount, $rate)));
    }

    private function smaller(Amount $a, Amount $b): Amount
    {
        return new Amount(min($a->usd, $b->usd), min($a->syp, $b->syp));
    }

    private function allocate(Payment $payment, Invoice $invoice, Amount $amount): void
    {
        $this->payments->createAllocation($payment, $invoice, $amount);
        $this->refreshInvoice($invoice);
    }

    private function refreshInvoice(Invoice $invoice): void
    {
        $paid = $this->payments->allocatedToInvoice($invoice->id);

        $this->invoices->update($invoice, [
            'paid_usd' => $paid->usd,
            'paid_syp' => $paid->syp,
            'payment_status' => PaymentStatus::resolve($invoice->total(), $paid),
        ]);
    }
}

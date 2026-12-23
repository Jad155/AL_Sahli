<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\PaymentRepositoryInterface;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Support\Amount;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EloquentPaymentRepository implements PaymentRepositoryInterface
{
    public function create(array $attributes): Payment
    {
        return Payment::create($attributes);
    }

    public function update(Payment $payment, array $attributes): Payment
    {
        $payment->update($attributes);

        return $payment;
    }

    public function createAllocation(Payment $payment, Invoice $invoice, Amount $amount): PaymentAllocation
    {
        return $payment->allocations()->create([
            'invoice_id' => $invoice->id,
            'amount_usd' => $amount->usd,
            'amount_syp' => $amount->syp,
        ]);
    }

    public function lockForUpdate(Payment $payment): Payment
    {
        return Payment::query()->lockForUpdate()->findOrFail($payment->id);
    }

    public function allocatedToInvoice(int $invoiceId): Amount
    {
        return PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payment_allocations.invoice_id', $invoiceId)
            ->whereNull('payments.voided_at')
            ->get(['payment_allocations.amount_usd', 'payment_allocations.amount_syp'])
            ->reduce(fn (Amount $sum, PaymentAllocation $a) => $sum->plus($a->money()), Amount::zero());
    }

    public function activeAllocationsForUpdate(int $invoiceId): Collection
    {
        return PaymentAllocation::query()
            ->with('payment')
            ->where('invoice_id', $invoiceId)
            ->whereHas('payment', fn ($q) => $q->whereNull('voided_at'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    public function updateAllocation(PaymentAllocation $allocation, Amount $amount): void
    {
        $allocation->update(['amount_usd' => $amount->usd, 'amount_syp' => $amount->syp]);
    }

    public function openInvoicesForUpdate(int $customerId): Collection
    {
        return $this->openInvoicesQuery($customerId)->lockForUpdate()->get();
    }

    public function openInvoices(int $customerId): Collection
    {
        return $this->openInvoicesQuery($customerId)->get();
    }

    public function unallocatedPayments(int $customerId): Collection
    {
        return Payment::query()
            ->where('customer_id', $customerId)
            ->whereNull('voided_at')
            ->selectRaw('payments.*, payments.amount_usd - COALESCE((SELECT SUM(pa.amount_usd) FROM payment_allocations pa WHERE pa.payment_id = payments.id), 0) AS unallocated_usd')
            ->havingRaw('unallocated_usd > 0.005')
            ->orderBy('paid_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    public function hasOpenDebt(int $customerId): bool
    {
        return $this->openInvoicesQuery($customerId)->exists();
    }

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return Payment::query()
            ->with(['customer:id,name', 'receiver:id,name', 'allocations.invoice:id,invoice_number'])
            ->when($filters['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($filters['received_by'] ?? null, fn ($q, $v) => $q->where('received_by', $v))
            ->when($filters['method'] ?? null, fn ($q, $v) => $q->where('method', $v))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('paid_at', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('paid_at', '<=', $v))
            ->when(isset($filters['voided']), fn ($q) => $filters['voided'] ? $q->whereNotNull('voided_at') : $q->whereNull('voided_at'))
            ->latest('paid_at')
            ->latest('id')
            ->paginate($perPage);
    }

    public function paginateForCustomer(int $customerId, int $perPage): LengthAwarePaginator
    {
        return Payment::query()
            ->with(['receiver:id,name', 'allocations.invoice:id,invoice_number'])
            ->where('customer_id', $customerId)
            ->latest('paid_at')
            ->latest('id')
            ->paginate($perPage);
    }

    public function customerAccount(int $customerId): array
    {
        $inv = DB::table('invoices')
            ->where('customer_id', $customerId)
            ->where('status', InvoiceStatus::Final->value)
            ->whereNull('deleted_at')
            ->selectRaw("
                COALESCE(SUM(adjusted_total_usd), 0) AS invoiced_usd,
                COALESCE(SUM(adjusted_total_syp), 0) AS invoiced_syp,
                COALESCE(SUM(paid_usd), 0) AS paid_usd,
                COALESCE(SUM(paid_syp), 0) AS paid_syp,
                COALESCE(SUM(CASE WHEN payment_status <> 'paid' THEN adjusted_total_usd - paid_usd ELSE 0 END), 0) AS debt_usd,
                COALESCE(SUM(CASE WHEN payment_status <> 'paid' THEN adjusted_total_syp - paid_syp ELSE 0 END), 0) AS debt_syp,
                COALESCE(SUM(CASE WHEN payment_status <> 'paid' AND due_date IS NOT NULL AND due_date < CURRENT_DATE THEN adjusted_total_usd - paid_usd ELSE 0 END), 0) AS overdue_usd,
                COALESCE(SUM(CASE WHEN payment_status <> 'paid' AND due_date IS NOT NULL AND due_date < CURRENT_DATE THEN adjusted_total_syp - paid_syp ELSE 0 END), 0) AS overdue_syp,
                COUNT(CASE WHEN payment_status <> 'paid' THEN 1 END) AS open_invoices
            ")
            ->first();

        $received = (float) DB::table('payments')
            ->where('customer_id', $customerId)
            ->whereNull('voided_at')
            ->sum('amount_usd');

        $allocated = (float) DB::table('payment_allocations')
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payments.customer_id', $customerId)
            ->whereNull('payments.voided_at')
            ->sum('payment_allocations.amount_usd');

        return [
            'invoiced_usd' => (float) $inv->invoiced_usd,
            'invoiced_syp' => (float) $inv->invoiced_syp,
            'paid_usd' => (float) $inv->paid_usd,
            'paid_syp' => (float) $inv->paid_syp,
            'debt_usd' => (float) $inv->debt_usd,
            'debt_syp' => (float) $inv->debt_syp,
            'overdue_usd' => (float) $inv->overdue_usd,
            'overdue_syp' => (float) $inv->overdue_syp,
            'open_invoices' => (int) $inv->open_invoices,
            'credit_usd' => max(0.0, round($received - $allocated, 4)),
        ];
    }

    public function debtSummary(array $filters): array
    {
        $r = DB::table('invoices')
            ->where('status', InvoiceStatus::Final->value)
            ->whereNull('deleted_at')
            ->whereNotNull('customer_id')
            ->where('payment_status', '<>', PaymentStatus::Paid->value)
            ->tap(fn ($q) => $this->debtFilters($q, $filters))
            ->selectRaw("
                COUNT(*) AS open_invoices,
                COUNT(DISTINCT customer_id) AS debtors,
                COALESCE(SUM(adjusted_total_usd - paid_usd), 0) AS debt_usd,
                COALESCE(SUM(adjusted_total_syp - paid_syp), 0) AS debt_syp,
                COALESCE(SUM(CASE WHEN due_date IS NOT NULL AND due_date < CURRENT_DATE THEN adjusted_total_usd - paid_usd ELSE 0 END), 0) AS overdue_usd,
                COALESCE(SUM(CASE WHEN due_date IS NOT NULL AND due_date < CURRENT_DATE THEN adjusted_total_syp - paid_syp ELSE 0 END), 0) AS overdue_syp,
                COALESCE(SUM(CASE WHEN due_date IS NOT NULL AND due_date < CURRENT_DATE THEN 1 ELSE 0 END), 0) AS overdue_invoices
            ")
            ->first();

        return [
            'open_invoices' => (int) $r->open_invoices,
            'debtors' => (int) $r->debtors,
            'debt_usd' => (float) $r->debt_usd,
            'debt_syp' => (float) $r->debt_syp,
            'overdue_usd' => (float) $r->overdue_usd,
            'overdue_syp' => (float) $r->overdue_syp,
            'overdue_invoices' => (int) $r->overdue_invoices,
        ];
    }

    public function debtors(array $filters, string $sort, int $perPage): LengthAwarePaginator
    {
        return DB::table('invoices')
            ->join('customers', 'customers.id', '=', 'invoices.customer_id')
            ->where('invoices.status', InvoiceStatus::Final->value)
            ->whereNull('invoices.deleted_at')
            ->where('invoices.payment_status', '<>', PaymentStatus::Paid->value)
            ->tap(fn ($q) => $this->debtFilters($q, $filters))
            ->selectRaw("
                invoices.customer_id,
                customers.name AS customer_name,
                customers.phone AS customer_phone,
                COUNT(*) AS open_invoices,
                SUM(invoices.adjusted_total_usd - invoices.paid_usd) AS debt_usd,
                SUM(invoices.adjusted_total_syp - invoices.paid_syp) AS debt_syp,
                SUM(CASE WHEN invoices.due_date IS NOT NULL AND invoices.due_date < CURRENT_DATE THEN invoices.adjusted_total_usd - invoices.paid_usd ELSE 0 END) AS overdue_usd,
                MIN(COALESCE(invoices.finalized_at, invoices.created_at)) AS oldest_invoice_at
            ")
            ->groupBy('invoices.customer_id', 'customers.name', 'customers.phone')
            ->orderByRaw($sort === 'oldest' ? 'oldest_invoice_at ASC' : 'debt_usd DESC')
            ->paginate($perPage);
    }

    /** المقبوض (بدون قيود المرتجعات غير النقدية) والمدفوع للزبائن والصافي */
    public function collections(CarbonInterface $from, CarbonInterface $to): array
    {
        $base = DB::table('payments')
            ->whereNull('voided_at')
            ->where('method', '<>', PaymentMethod::ReturnCredit->value)
            ->whereBetween('paid_at', [$from, $to]);

        $byMethod = $base->clone()
            ->selectRaw('method, currency, COUNT(*) AS payments_count, COALESCE(SUM(amount), 0) AS amount, COALESCE(SUM(amount_usd), 0) AS amount_usd')
            ->groupBy('method', 'currency')
            ->orderBy('method')
            ->get()
            ->map(fn ($r) => [
                'method' => $r->method,
                'currency' => $r->currency,
                'payments_count' => (int) $r->payments_count,
                'amount' => (float) $r->amount,
                'amount_usd' => (float) $r->amount_usd,
            ])->all();

        $refunds = DB::table('invoice_returns')
            ->whereNotNull('refund_method')
            ->whereBetween('returned_at', [$from, $to])
            ->selectRaw('refund_method AS method, refund_currency AS currency, COUNT(*) AS payments_count, COALESCE(SUM(refund_amount), 0) AS amount, COALESCE(SUM(refund_usd), 0) AS amount_usd')
            ->groupBy('refund_method', 'refund_currency')
            ->orderBy('refund_method')
            ->get()
            ->map(fn ($r) => [
                'method' => $r->method,
                'currency' => $r->currency,
                'payments_count' => (int) $r->payments_count,
                'amount' => (float) $r->amount,
                'amount_usd' => (float) $r->amount_usd,
            ])->all();

        $net = [];
        foreach ($byMethod as $row) {
            $net[$row['method'].'|'.$row['currency']] = [
                'method' => $row['method'],
                'currency' => $row['currency'],
                'amount' => $row['amount'],
                'amount_usd' => $row['amount_usd'],
            ];
        }
        foreach ($refunds as $row) {
            $key = $row['method'].'|'.$row['currency'];
            $net[$key] ??= ['method' => $row['method'], 'currency' => $row['currency'], 'amount' => 0.0, 'amount_usd' => 0.0];
            $net[$key]['amount'] -= $row['amount'];
            $net[$key]['amount_usd'] -= $row['amount_usd'];
        }

        $byDay = $base->clone()
            ->selectRaw('DATE(paid_at) AS day, COUNT(*) AS payments_count, COALESCE(SUM(amount_usd), 0) AS amount_usd')
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->map(fn ($r) => [
                'day' => $r->day,
                'payments_count' => (int) $r->payments_count,
                'amount_usd' => (float) $r->amount_usd,
            ])->all();

        return [
            'by_method' => $byMethod,
            'refunds' => $refunds,
            'net_by_method' => array_values($net),
            'by_day' => $byDay,
        ];
    }

    /** فلاتر الديون (التاريخ = تاريخ الفاتورة) */
    private function debtFilters(QueryBuilder $query, array $filters): void
    {
        $query
            ->when($filters['customer_id'] ?? null, fn ($q, $v) => $q->where('invoices.customer_id', $v))
            ->when($filters['seller_id'] ?? null, fn ($q, $v) => $q->where('invoices.seller_id', $v))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('invoices.finalized_at', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('invoices.finalized_at', '<=', $v));
    }

    private function openInvoicesQuery(int $customerId): Builder
    {
        return Invoice::query()
            ->where('customer_id', $customerId)
            ->where('status', InvoiceStatus::Final->value)
            ->where('payment_status', '!=', PaymentStatus::Paid->value)
            ->orderByRaw('COALESCE(finalized_at, created_at) ASC')
            ->orderBy('id');
    }

    public function realAllocationsForUpdate(int $invoiceId): \Illuminate\Support\Collection
    {
        return PaymentAllocation::query()
            ->select('payment_allocations.*')
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payment_allocations.invoice_id', $invoiceId)
            ->whereNull('payments.voided_at')
            ->where('payments.method', '!=', PaymentMethod::ReturnCredit->value)
            ->orderBy('payment_allocations.id')
            ->lockForUpdate()
            ->get();
    }

    public function moveAllocation(PaymentAllocation $allocation, int $toInvoiceId, Amount $amount): PaymentAllocation
    {
        $left = $allocation->money()->minus($amount);

        if ($left->isSettled()) {
            $allocation->update(['invoice_id' => $toInvoiceId]);

            return $allocation;
        }

        $this->updateAllocation($allocation, $left);

        return PaymentAllocation::create([
            'payment_id' => $allocation->payment_id,
            'invoice_id' => $toInvoiceId,
            'amount_usd' => $amount->usd,
            'amount_syp' => $amount->syp,
        ]);
    }

    public function releaseAllocation(PaymentAllocation $allocation, Amount $amount): void
    {
        $left = $allocation->money()->minus($amount);

        $left->isSettled() ? $allocation->delete() : $this->updateAllocation($allocation, $left);
    }
}

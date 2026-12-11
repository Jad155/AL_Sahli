<?php

namespace App\Contracts\Repositories;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface PaymentRepositoryInterface
{
    public function create(array $attributes): Payment;

    public function update(Payment $payment, array $attributes): Payment;

    public function createAllocation(Payment $payment, Invoice $invoice, float $amountUsd): PaymentAllocation;

    public function lockForUpdate(Payment $payment): Payment;

    /** مجموع المخصَّص لفاتورة من دفعات غير مُبطلة */
    public function allocatedToInvoice(int $invoiceId): float;

    /** فواتير زبون غير المسدّدة، الأقدم أولاً، مع قفل الصفوف */
    public function openInvoicesForUpdate(int $customerId): Collection;

    public function openInvoices(int $customerId): Collection;

    /** دفعات الزبون التي بقي منها رصيد غير مخصَّص (الأقدم أولاً) مع unallocated_usd */
    public function unallocatedPayments(int $customerId): Collection;

    public function hasOpenDebt(int $customerId): bool;

    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    public function paginateForCustomer(int $customerId, int $perPage): LengthAwarePaginator;

    public function customerAccount(int $customerId): array;

    public function debtSummary(): array;

    public function debtors(string $sort, int $perPage): LengthAwarePaginator;

    public function collections(CarbonInterface $from, CarbonInterface $to): array;
}
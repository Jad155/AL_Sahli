<?php

namespace App\Contracts\Repositories;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use App\Support\Amount;

interface PaymentRepositoryInterface
{
    public function create(array $attributes): Payment;

    public function update(Payment $payment, array $attributes): Payment;

    public function createAllocation(Payment $payment, Invoice $invoice, Amount $amount): PaymentAllocation;

    public function lockForUpdate(Payment $payment): Payment;

    /** مجموع المخصَّص لفاتورة من دفعات غير مُبطلة */
    public function allocatedToInvoice(int $invoiceId): Amount;

    /** كل التخصيصات الشغّالة على فاتورة (مع قيود المرتجعات) مع الدفعة، الأقدم أولاً */
    public function activeAllocationsForUpdate(int $invoiceId): Collection;

    public function updateAllocation(PaymentAllocation $allocation, Amount $amount): void;

    /** فواتير زبون غير المسدّدة، الأقدم أولاً، مع قفل الصفوف */
    public function openInvoicesForUpdate(int $customerId): Collection;

    public function openInvoices(int $customerId): Collection;

    /** دفعات الزبون التي بقي منها رصيد غير مخصَّص (الأقدم أولاً) مع unallocated_usd */
    public function unallocatedPayments(int $customerId): Collection;

    public function hasOpenDebt(int $customerId): bool;

    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    public function paginateForCustomer(int $customerId, int $perPage): LengthAwarePaginator;

    public function customerAccount(int $customerId): array;

    public function debtSummary(array $filters): array;

    public function debtors(array $filters, string $sort, int $perPage): LengthAwarePaginator;

    public function collections(CarbonInterface $from, CarbonInterface $to): array;

    /** تخصيصات الدفعات الحقيقية (مو قيود مرتجعات، ومو مُبطلة) على فاتورة، الأقدم أولاً */
    public function realAllocationsForUpdate(int $invoiceId): \Illuminate\Support\Collection;

    /** نقل جزء (أو كل) تخصيص لفاتورة ثانية، وبيرجع التخصيص يلي صار عالفاتورة التانية */
    public function moveAllocation(PaymentAllocation $allocation, int $toInvoiceId, Amount $amount): PaymentAllocation;

    /** تحرير جزء من تخصيص (المبلغ بيرجع رصيد للزبون) */
    public function releaseAllocation(PaymentAllocation $allocation, Amount $amount): void;
}

<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\InvoiceRepositoryInterface;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class EloquentInvoiceRepository implements InvoiceRepositoryInterface
{
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return Invoice::query()
            ->with(['customer:id,name,phone', 'seller:id,name'])
            ->when($filters['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($filters['seller_id'] ?? null, fn ($q, $v) => $q->where('seller_id', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['payment_status'] ?? null, fn ($q, $v) => $q->where('payment_status', $v))
            ->when($filters['overdue'] ?? null, fn ($q) => $q
                ->where('status', 'final')
                ->where('payment_status', '!=', PaymentStatus::Paid->value)
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<', today()))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->latest('id')
            ->paginate($perPage);
    }

    public function create(array $attributes): Invoice
    {
        $invoice = Invoice::create($attributes + ['invoice_number' => 'TMP-'.Str::uuid()]);

        $invoice->update([
            'invoice_number' => sprintf('INV-%s-%05d', now()->format('Ym'), $invoice->id),
        ]);

        return $invoice;
    }

    public function update(Invoice $invoice, array $attributes): Invoice
    {
        $invoice->update($attributes);

        return $invoice;
    }

    public function lockForUpdate(int $invoiceId): Invoice
    {
        return Invoice::query()->lockForUpdate()->findOrFail($invoiceId);
    }

    public function createItem(Invoice $invoice, array $attributes): InvoiceItem
    {
        return $invoice->items()->create($attributes);
    }

    public function findItemByProduct(Invoice $invoice, int $productId): ?InvoiceItem
    {
        return $invoice->items()->where('product_id', $productId)->first();
    }

    public function updateItem(InvoiceItem $item, array $attributes): InvoiceItem
    {
        $item->update($attributes);

        return $item;
    }

    public function deleteItem(InvoiceItem $item): void
    {
        $item->delete();
    }

    public function loadDetails(Invoice $invoice): Invoice
    {
        return $invoice->load(['customer', 'seller', 'items', 'allocations.payment']);
    }

    public function syncDraftExchangeRate(float $rate): int
    {
        return Invoice::query()
            ->where('status', InvoiceStatus::Draft->value)
            ->update(['exchange_rate' => $rate]);
    }
}

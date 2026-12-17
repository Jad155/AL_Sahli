<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\InvoiceRepositoryInterface;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use App\Support\SypRounding;
use Illuminate\Support\Str;

class EloquentInvoiceRepository implements InvoiceRepositoryInterface
{
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return Invoice::query()
            ->with(['customer:id,name,shop_name,price_tier,phone', 'seller:id,name'])
            ->when($filters['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            // البحث باسم الزبون (أو اسم محله)
            ->when($filters['customer_name'] ?? null, fn ($q, $term) => $q->whereHas(
                'customer',
                fn ($c) => $c->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('shop_name', 'like', "%{$term}%"))
            ))
            // بحث عام: رقم الفاتورة أو اسم الزبون أو اسم المحل
            ->when($filters['search'] ?? null, fn ($q, $term) => $q->where(
                fn ($q) => $q->where('invoice_number', 'like', "%{$term}%")
                    ->orWhereHas('customer', fn ($c) => $c->where(fn ($w) => $w->where('name', 'like', "%{$term}%")
                        ->orWhere('shop_name', 'like', "%{$term}%")))
            ))
            ->when($filters['invoice_number'] ?? null, fn ($q, $v) => $q->where('invoice_number', 'like', "%{$v}%"))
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

    public function findByNumber(string $number): ?Invoice
    {
        return Invoice::query()->where('invoice_number', trim($number))->first();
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
        return $invoice->load([
            'customer', 'seller', 'items', 'allocations.payment',
            'replacesInvoice:id,invoice_number', 'replacedByInvoice:id,invoice_number',
        ]);
    }

    public function syncDraftExchangeRate(float $rate): int
    {
        $count = Invoice::query()
            ->where('status', InvoiceStatus::Draft->value)
            ->update(['exchange_rate' => $rate]);

        // مجاميع الليرة المقرّبة للمسودات بالسعر الجديد
        Invoice::query()->where('status', InvoiceStatus::Draft->value)->with('items')->each(function (Invoice $invoice) use ($rate) {
            $invoice->update([
                'real_total_syp' => round($invoice->items->sum(fn (InvoiceItem $i) => $i->quantity * SypRounding::unitPrice($i->real_unit_price_usd, $rate)), 2),
                'adjusted_total_syp' => round($invoice->items->sum(fn (InvoiceItem $i) => $i->quantity * SypRounding::unitPrice($i->adjusted_unit_price_usd, $rate)), 2),
            ]);
        });

        return $count;
    }
}

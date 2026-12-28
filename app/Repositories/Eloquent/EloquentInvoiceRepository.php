<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\InvoiceRepositoryInterface;
use App\Enums\InvoiceAuditAction;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\InvoiceAudit;
use App\Models\InvoiceItem;
use App\Models\ProductUnit;
use App\Support\BusinessTime;
use App\Support\CategoryScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use App\Support\Amount;
use App\Support\LinePrice;
use Illuminate\Support\Collection;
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
            // المسودات المفتوحة بس (يلي خلصت مدتها بيلغيها الـ scheduler)
            ->when(($filters['status'] ?? null) === InvoiceStatus::Draft->value, fn ($q) => $q->where(
                fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())
            ))
            ->when($filters['payment_status'] ?? null, fn ($q, $v) => $q->whereIn('payment_status', explode(',', $v)))
            ->when($filters['category_ids'] ?? null, fn ($q, $ids) => $q->whereHas('items', fn ($i) => CategoryScope::products($i, $ids)))
            ->when($filters['overdue'] ?? null, fn ($q) => $q
                ->where('status', 'final')
                ->where('payment_status', '!=', PaymentStatus::Paid->value)
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<', BusinessTime::today()))
            ->tap(fn ($q) => BusinessTime::filter($q, 'created_at', $filters))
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
            'invoice_number' => sprintf('INV-%s-%05d', BusinessTime::now()->format('Ym'), $invoice->id),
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

    public function findItemByProduct(Invoice $invoice, int $productId, ?ProductUnit $unit): ?InvoiceItem
    {
        $factor = $unit->factor ?? 1;

        return $invoice->items()->where('product_id', $productId)->where('unit_factor', $factor)
            ->when($factor > 1, fn ($q) => $q->where('product_unit_id', $unit->id))
            ->first();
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
            'customer', 'seller', 'items.product.category.parent', 'allocations.payment', 'audits.user:id,name',
            'replacesInvoice:id,invoice_number', 'replacedByInvoice:id,invoice_number',
        ]);
    }

    public function expiredDraftIds(): Collection
    {
        return Invoice::query()
            ->where('status', InvoiceStatus::Draft->value)
            ->where('expires_at', '<=', now())
            ->pluck('id');
    }

    public function audit(Invoice $invoice, InvoiceAuditAction $action, ?int $userId, ?string $reason, ?int $paymentId = null): void
    {
        InvoiceAudit::create([
            'invoice_id' => $invoice->id,
            'user_id' => $userId,
            'payment_id' => $paymentId,
            'action' => $action,
            'reason' => $reason,
        ]);
    }

    public function syncDraftExchangeRate(float $rate): int
    {
        $count = Invoice::query()
            ->where('status', InvoiceStatus::Draft->value)
            ->update(['exchange_rate' => $rate]);

        // أسعار الليرة على سطور المسودات (ومجاميعها) بالسعر الجديد
        Invoice::query()->where('status', InvoiceStatus::Draft->value)->with(['items.product', 'items.productUnit.unit'])->each(function (Invoice $invoice) use ($rate) {
            $real = $adjusted = Amount::zero();

            foreach ($invoice->items as $item) {
                $item->update(LinePrice::atNewRate($item, $rate));
                $real = $real->plus($item->realTotal());
                $adjusted = $adjusted->plus($item->adjustedTotal());
            }

            $invoice->update([
                'real_total_usd' => $real->usd,
                'adjusted_total_usd' => $adjusted->usd,
                'real_total_syp' => $real->syp,
                'adjusted_total_syp' => $adjusted->syp,
            ]);
        });

        return $count;
    }
}

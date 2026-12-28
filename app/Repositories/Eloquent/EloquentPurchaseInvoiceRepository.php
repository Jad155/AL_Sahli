<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\PurchaseInvoiceRepositoryInterface;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Support\BusinessTime;
use App\Support\CategoryScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class EloquentPurchaseInvoiceRepository implements PurchaseInvoiceRepositoryInterface
{
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return PurchaseInvoice::query()
            ->with('user:id,name')
            ->when($filters['search'] ?? null, fn ($q, $term) => $q->where(
                fn ($w) => $w->where('purchase_number', 'like', "%{$term}%")
                    ->orWhere('supplier_name', 'like', "%{$term}%")
                    ->orWhere('supplier_invoice_number', 'like', "%{$term}%")
            ))
            ->when($filters['supplier'] ?? null, fn ($q, $v) => $q->where('supplier_name', 'like', "%{$v}%"))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filters['product_id'] ?? null, fn ($q, $v) => $q->whereHas('items', fn ($i) => $i->where('product_id', $v)))
            ->when($filters['category_ids'] ?? null, fn ($q, $ids) => $q->whereHas('items', fn ($i) => CategoryScope::products($i, $ids)))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('purchased_at', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('purchased_at', '<=', $v))
            ->latest('purchased_at')
            ->latest('id')
            ->paginate($perPage);
    }

    public function create(array $attributes): PurchaseInvoice
    {
        $purchase = PurchaseInvoice::create($attributes + ['purchase_number' => 'TMP-'.Str::uuid()]);

        $purchase->update([
            'purchase_number' => sprintf('PUR-%s-%05d', BusinessTime::now()->format('Ym'), $purchase->id),
        ]);

        return $purchase;
    }

    public function update(PurchaseInvoice $purchase, array $attributes): PurchaseInvoice
    {
        $purchase->update($attributes);

        return $purchase;
    }

    public function createItem(PurchaseInvoice $purchase, array $attributes): PurchaseInvoiceItem
    {
        return $purchase->items()->create($attributes);
    }

    public function lockForUpdate(int $id): PurchaseInvoice
    {
        return PurchaseInvoice::query()->lockForUpdate()->findOrFail($id);
    }

    public function loadDetails(PurchaseInvoice $purchase): PurchaseInvoice
    {
        return $purchase->load(['items.product', 'user:id,name', 'canceller:id,name']);
    }
}

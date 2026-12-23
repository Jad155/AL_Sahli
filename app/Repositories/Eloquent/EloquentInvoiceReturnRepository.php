<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\InvoiceReturnRepositoryInterface;
use App\Models\Invoice;
use App\Models\InvoiceReturn;
use App\Models\InvoiceReturnItem;
use App\Support\CategoryScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class EloquentInvoiceReturnRepository implements InvoiceReturnRepositoryInterface
{
    public function create(array $attributes): InvoiceReturn
    {
        $return = InvoiceReturn::create($attributes + ['return_number' => 'TMP-'.Str::uuid()]);

        $return->update([
            'return_number' => sprintf('RET-%s-%05d', now()->format('Ym'), $return->id),
        ]);

        return $return;
    }

    public function createItem(InvoiceReturn $return, array $attributes): InvoiceReturnItem
    {
        return $return->items()->create($attributes);
    }

    public function update(InvoiceReturn $return, array $attributes): InvoiceReturn
    {
        $return->update($attributes);

        return $return;
    }

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return InvoiceReturn::query()
            ->with(['invoice:id,invoice_number', 'customer:id,name', 'processor:id,name', 'items'])
            ->when($filters['invoice_id'] ?? null, fn ($q, $v) => $q->where('invoice_id', $v))
            ->when($filters['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($filters['processed_by'] ?? null, fn ($q, $v) => $q->where('processed_by', $v))
            ->when($filters['category_ids'] ?? null, fn ($q, $ids) => $q->whereHas('items', fn ($i) => CategoryScope::products($i, $ids)))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('returned_at', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('returned_at', '<=', $v))
            ->latest('returned_at')
            ->latest('id')
            ->paginate($perPage);
    }

    public function forInvoice(Invoice $invoice): Collection
    {
        return InvoiceReturn::query()
            ->with(['invoice:id,invoice_number', 'customer:id,name', 'processor:id,name', 'items'])
            ->where('invoice_id', $invoice->id)
            ->latest('id')
            ->get();
    }

    public function loadDetails(InvoiceReturn $return): InvoiceReturn
    {
        return $return->load(['invoice:id,invoice_number', 'customer:id,name', 'processor:id,name', 'items']);
    }
}
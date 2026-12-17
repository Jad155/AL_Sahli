<?php

namespace App\Contracts\Repositories;

use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface PurchaseInvoiceRepositoryInterface
{
    /** filters: search (رقم الفاتورة أو المورّد أو رقم فاتورة المورّد), supplier, status, product_id, user_id, date_from, date_to */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    public function create(array $attributes): PurchaseInvoice;

    public function update(PurchaseInvoice $purchase, array $attributes): PurchaseInvoice;

    public function createItem(PurchaseInvoice $purchase, array $attributes): PurchaseInvoiceItem;

    public function lockForUpdate(int $id): PurchaseInvoice;

    public function loadDetails(PurchaseInvoice $purchase): PurchaseInvoice;
}

<?php

namespace App\Contracts\Repositories;

use App\Models\Invoice;
use App\Models\InvoiceReturn;
use App\Models\InvoiceReturnItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface InvoiceReturnRepositoryInterface
{
    public function create(array $attributes): InvoiceReturn;

    public function createItem(InvoiceReturn $return, array $attributes): InvoiceReturnItem;

    public function update(InvoiceReturn $return, array $attributes): InvoiceReturn;

    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    public function forInvoice(Invoice $invoice): Collection;

    public function loadDetails(InvoiceReturn $return): InvoiceReturn;
}
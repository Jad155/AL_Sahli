<?php

namespace App\Contracts\Repositories;

use App\Enums\InvoiceAuditAction;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\ProductUnit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface InvoiceRepositoryInterface
{
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    public function findByNumber(string $number): ?Invoice;

    public function create(array $attributes): Invoice;

    public function update(Invoice $invoice, array $attributes): Invoice;

    public function lockForUpdate(int $invoiceId): Invoice;

    public function createItem(Invoice $invoice, array $attributes): InvoiceItem;

    /** سطر المنتج بنفس الوحدة ونفس المعامل. السطر بلا وحدة = الوحدة الأساسية */
    public function findItemByProduct(Invoice $invoice, int $productId, ?ProductUnit $unit): ?InvoiceItem;

    public function updateItem(InvoiceItem $item, array $attributes): InvoiceItem;

    public function deleteItem(InvoiceItem $item): void;

    public function loadDetails(Invoice $invoice): Invoice;

    /** أرقام المسودات يلي خلصت مدتها */
    public function expiredDraftIds(): Collection;

    /** سطر جديد بسجل الفاتورة ($userId = null يعني النظام) */
    public function audit(Invoice $invoice, InvoiceAuditAction $action, ?int $userId, ?string $reason, ?int $paymentId = null): void;

    /** يحدّث سعر صرف كل المسودات (الفواتير النهائية تحتفظ بسعرها). يرجع عدد المسودات */
    public function syncDraftExchangeRate(float $rate): int;
}
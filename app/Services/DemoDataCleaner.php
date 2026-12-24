<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceReturn;
use App\Models\InvoiceReturnItem;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Product;
use App\Models\PurchaseInvoiceItem;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * مسح البيانات يلي نزّلها السيدر القديم بس: فواتيره (ملاحظتها [تجريبي]) ومنتجاته وزباينه.
 * أي فاتورة عملها مستخدم بتضل متل ما هي، والمنتج أو الزبون يلي مستعمل فيها:
 * المنتج بيتأرشف (بيختفي من القوائم والفاتورة القديمة بتضل مقروءة)، والزبون بيضل.
 */
class DemoDataCleaner
{
    private const INVOICE_MARK = '[تجريبي]';

    private const PRODUCT_BARCODES = [
        '6291000000011', '6291000000028', '6291000000035', '6291000000103', '6291000000110', '6291000000127',
        '6291000000134', '6291000000141', '6291000000158', '6291000000165', '6291000000172', '6291000000189',
        '6291000000196', '6291000000202', '6291000000219', '6291000000226', '6291000000233', '6291000000240',
        '6291000000257', '6291000000264', '6291000000271', '6291000000288', '6291000000295', '6291000000301',
        '6291000000318', '6291000000325', '6291000000332', '6291000000349', '6291000000356', '6291000000363',
    ];

    /** أول نسخة من السيدر نزّلته بدون باركود */
    private const PRODUCT_WITHOUT_BARCODE = 'كمامات طبية (علبة 50)';

    private const CUSTOMER_PHONES = [
        '0500000000', '0500000001', '0500000002', '0944111222', '0944333444',
        '0955123123', '0966555111', '0966555222', '0988777666', '0988777555',
    ];

    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * @return array{invoices: int, payments: int, products_deleted: list<string>, products_archived: list<string>, customers_deleted: list<string>, customers_kept: list<string>}
     */
    public function clean(bool $dryRun = false): array
    {
        $this->db->beginTransaction();

        try {
            $result = $this->deleteInvoices() + $this->removeProducts() + $this->removeCustomers();
            $dryRun ? $this->db->rollBack() : $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();

            throw $e;
        }

        return $result;
    }

    private function deleteInvoices(): array
    {
        $ids = $this->demoInvoiceIds();
        $returns = InvoiceReturn::query()->whereIn('invoice_id', $ids)->get();
        $paymentIds = PaymentAllocation::query()->whereIn('invoice_id', $ids)->pluck('payment_id')
            ->merge($returns->pluck('credit_payment_id'))
            ->merge($returns->pluck('store_credit_payment_id'))
            ->filter()->unique();

        InvoiceReturn::query()->whereIn('id', $returns->modelKeys())->delete();
        PaymentAllocation::query()->whereIn('invoice_id', $ids)->delete();
        // دفعة موزعة كمان على فاتورة حقيقية بتضل
        $payments = Payment::query()->whereIn('id', $paymentIds)->whereDoesntHave('allocations')->delete();
        Invoice::withTrashed()->whereIn('id', $ids)->forceDelete();

        return ['invoices' => $ids->count(), 'payments' => $payments];
    }

    /** الفواتير المعلّمة + كل الفواتير البديلة المربوطة فيها (تسديد دين أو مرتجع) */
    private function demoInvoiceIds(): Collection
    {
        $ids = Invoice::withTrashed()->where('notes', 'like', '%'.self::INVOICE_MARK.'%')->pluck('id');

        do {
            $count = $ids->count();
            $ids = Invoice::withTrashed()
                ->where(fn (Builder $q) => $q
                    ->whereIn('id', $ids)
                    ->orWhereIn('replaces_invoice_id', $ids)
                    ->orWhereIn('replaced_by_invoice_id', $ids))
                ->pluck('id');
        } while ($ids->count() > $count);

        return $ids;
    }

    private function removeProducts(): array
    {
        $products = Product::withTrashed()
            ->where(fn (Builder $q) => $q
                ->whereIn('barcode', self::PRODUCT_BARCODES)
                ->orWhere(fn (Builder $q) => $q->whereNull('barcode')->where('name', self::PRODUCT_WITHOUT_BARCODE)))
            ->get();

        $used = collect([InvoiceItem::class, InvoiceReturnItem::class, PurchaseInvoiceItem::class])
            ->flatMap(fn (string $model) => $model::query()->whereIn('product_id', $products->modelKeys())->pluck('product_id'))
            ->unique();
        [$archive, $delete] = $products->partition(fn (Product $product) => $used->contains($product->id));

        Product::query()->whereIn('id', $archive->modelKeys())->delete();
        Product::withTrashed()->whereIn('id', $delete->modelKeys())->forceDelete();

        return [
            'products_deleted' => $delete->pluck('name')->values()->all(),
            'products_archived' => $archive->pluck('name')->values()->all(),
        ];
    }

    private function removeCustomers(): array
    {
        $customers = Customer::withTrashed()->whereIn('phone', self::CUSTOMER_PHONES)->get();

        $used = Invoice::withTrashed()->whereIn('customer_id', $customers->modelKeys())->pluck('customer_id')
            ->merge(Payment::query()->whereIn('customer_id', $customers->modelKeys())->pluck('customer_id'))
            ->merge(InvoiceReturn::query()->whereIn('customer_id', $customers->modelKeys())->pluck('customer_id'))
            ->unique();
        [$keep, $delete] = $customers->partition(fn (Customer $customer) => $used->contains($customer->id));

        Customer::withTrashed()->whereIn('id', $delete->modelKeys())->forceDelete();

        return [
            'customers_deleted' => $delete->pluck('name')->values()->all(),
            'customers_kept' => $keep->pluck('name')->values()->all(),
        ];
    }
}

<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceReturn;
use App\Models\InvoiceReturnItem;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Product;
use App\Models\PurchaseInvoiceItem;
use App\Models\StockMovement;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * مسح البيانات يلي نزّلها السيدر القديم بس: فواتيره (ملاحظتها [تجريبي]) ومنتجاته وزباينه.
 * أي فاتورة عملها مستخدم بتضل متل ما هي، والمنتج أو الزبون يلي مستعمل فيها:
 * المنتج بيتأرشف (بيختفي من القوائم والفاتورة القديمة بتضل مقروءة)، والزبون بيضل.
 *
 * cleanChosen: نفس الشي لبيانات تجربة اختارها المستخدم بأرقامها (testdata:clear)، وبترجّع كمياتها للمخزون.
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
        return $this->run($dryRun, fn () => $this->deleteInvoices($this->withReplacements($this->markedInvoiceIds()))
            + $this->removeProducts($this->demoProducts())
            + $this->removeCustomers(Customer::withTrashed()->whereIn('phone', self::CUSTOMER_PHONES)->get()));
    }

    /**
     * @param  array{invoices: list<int>, customers: list<int>, products: list<int>}  $ids
     * @return array نفس نتيجة clean + invoice_numbers و stock_restored
     */
    public function cleanChosen(array $ids, bool $dryRun = false): array
    {
        foreach (['invoices' => Invoice::class, 'customers' => Customer::class, 'products' => Product::class] as $key => $model) {
            $unknown = array_diff($ids[$key], $model::withTrashed()->whereIn('id', $ids[$key])->pluck('id')->all());
            if ($unknown !== []) {
                throw new RuntimeException("أرقام غير موجودة في {$key}: ".implode('، ', $unknown));
            }
        }

        return $this->run($dryRun, function () use ($ids) {
            $invoices = $this->withReplacements(collect($ids['invoices']));
            $numbers = Invoice::withTrashed()->whereIn('id', $invoices)->orderBy('id')->pluck('invoice_number')->all();

            return ['invoice_numbers' => $numbers, 'stock_restored' => $this->restoreStock($invoices)]
                + $this->deleteInvoices($invoices)
                + $this->removeProducts(Product::withTrashed()->whereIn('id', $ids['products'])->get())
                + $this->removeCustomers(Customer::withTrashed()->whereIn('id', $ids['customers'])->get());
        });
    }

    /**
     * بيلغي أثر حركات هالفواتير عالمخزون وبيمسحها من السجل.
     * الحركات يلي قبل آخر استيراد كميات (import) ما بتأثر: الاستيراد حط الكمية المعدودة فعلاً.
     *
     * @return array<string, int> [اسم المنتج => الكمية يلي رجعت]
     */
    private function restoreStock(Collection $invoiceIds): array
    {
        $movements = StockMovement::query()->whereIn('invoice_id', $invoiceIds)->get();
        $lastImports = StockMovement::query()->where('type', StockMovementType::Import)
            ->whereIn('product_id', $movements->pluck('product_id'))->groupBy('product_id')
            ->selectRaw('product_id, MAX(id) AS last_id')->pluck('last_id', 'product_id');
        $restored = [];

        foreach ($movements->groupBy('product_id') as $productId => $rows) {
            $quantity = -(int) $rows->filter(fn (StockMovement $m) => $m->id > ($lastImports[$productId] ?? 0))->sum('quantity');
            if ($quantity !== 0) {
                $product = Product::withTrashed()->lockForUpdate()->findOrFail($productId);
                $product->increment('stock_quantity', $quantity);
                $restored[$product->name] = $quantity;
            }
        }

        StockMovement::query()->whereIn('id', $movements->modelKeys())->delete();

        return $restored;
    }

    private function run(bool $dryRun, callable $work): array
    {
        $this->db->beginTransaction();

        try {
            $result = $work();
            $dryRun ? $this->db->rollBack() : $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();

            throw $e;
        }

        return $result;
    }

    private function deleteInvoices(Collection $ids): array
    {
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

    private function markedInvoiceIds(): Collection
    {
        return Invoice::withTrashed()->where('notes', 'like', '%'.self::INVOICE_MARK.'%')->pluck('id');
    }

    /** الفواتير + كل الفواتير البديلة المربوطة فيها (تسديد دين أو مرتجع) */
    private function withReplacements(Collection $ids): Collection
    {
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

    private function demoProducts(): EloquentCollection
    {
        return Product::withTrashed()
            ->where(fn (Builder $q) => $q
                ->whereIn('barcode', self::PRODUCT_BARCODES)
                ->orWhere(fn (Builder $q) => $q->whereNull('barcode')->where('name', self::PRODUCT_WITHOUT_BARCODE)))
            ->get();
    }

    private function removeProducts(EloquentCollection $products): array
    {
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

    private function removeCustomers(EloquentCollection $customers): array
    {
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

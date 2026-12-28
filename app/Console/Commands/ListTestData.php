<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Support\XlsxReader;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * قراءة بس: بيقترح شو ممكن يكون بيانات تجربة، وبيكتب أمر testdata:clear جاهز.
 * ما بيمسح شي. المسح بعد ما توافق على القائمة.
 */
class ListTestData extends Command
{
    private const WORDS = ['تجريب', 'تجربة', 'تجربه', 'تيست', 'تست', 'test', 'demo'];

    protected $signature = 'testdata:list {file? : ملف الأمين، حتى ينعرض كمان كل منتج مو منه}';

    protected $description = 'قائمة بيانات التجربة المقترحة للمسح (قراءة بس)';

    public function handle(): int
    {
        $this->line('القاعدة: '.DB::connection()->getDatabaseName().' على '.DB::connection()->getConfig('host'));

        $customers = $this->named(Customer::withTrashed(), 'name', 'shop_name')->orderBy('id')->get();
        $products = $this->products();
        [$invoices, $others] = $this->invoices($customers->modelKeys());

        $this->section('زباين مقترحين للمسح', ['id', 'الاسم', 'المحل', 'التلفون', 'انضاف'], $customers->map(fn (Customer $c) => [
            $c->id, $c->name, $c->shop_name, $c->phone, $c->created_at,
        ]));
        $this->section('فواتير مقترحة للمسح (للزباين فوق، أو ملاحظتها تجربة)', $this->invoiceColumns(), $invoices->map($this->invoiceRow(...)));
        $this->section('منتجات مقترحة للمسح', ['id', 'الرمز', 'الاسم', 'الكمية', 'السبب'], $products->map(fn (Product $p) => [
            $p->id, $p->product_code, $p->name, $p->stock_quantity, $p->getAttribute('test_reason'),
        ]));
        $this->section('باقي الفواتير: مو مقترحة، شوف إذا منها تجربة', $this->invoiceColumns(), $others->map($this->invoiceRow(...)));
        $this->purchases($products->modelKeys());

        $ids = array_filter([
            'invoices' => $invoices->modelKeys(), 'customers' => $customers->modelKeys(), 'products' => $products->modelKeys(),
        ]);

        if ($ids === []) {
            $this->info('ما في شي واضح إنه تجربة.');

            return self::SUCCESS;
        }

        $this->line('ما انمسح شي. بعد ما توافق على القائمة (وشيل أي رقم بدك ياه يضل)، هاد الأمر:');
        $this->line('php artisan testdata:clear '.collect($ids)->map(fn (array $list, string $key) => "--{$key}=".implode(',', $list))->implode(' '));

        return self::SUCCESS;
    }

    private function named(Builder $query, string ...$columns): Builder
    {
        return $query->where(function (Builder $q) use ($columns) {
            foreach ($columns as $column) {
                foreach (self::WORDS as $word) {
                    $q->orWhere($column, 'like', "%{$word}%");
                }
            }
        });
    }

    private function products(): Collection
    {
        $products = $this->named(Product::query(), 'name')->get()->each(fn (Product $p) => $p->setAttribute('test_reason', 'الاسم'));

        if ($this->argument('file') !== null) {
            $codes = array_flip(array_map('strval', array_column(XlsxReader::rows($this->argument('file'), 'products'), 'product_code')));
            $outside = Product::query()->get()
                ->reject(fn (Product $p) => isset($codes[(string) $p->product_code]))
                ->each(fn (Product $p) => $p->setAttribute('test_reason', 'مو بملف الأمين'));
            $products = $products->merge($outside);
        }

        return $products->sortBy('id')->values();
    }

    /** @return array{Collection, Collection} [المقترحة، الباقي] */
    private function invoices(array $customerIds): array
    {
        $suggested = Invoice::withTrashed()
            ->where(fn (Builder $q) => $q->whereIn('customer_id', $customerIds)->orWhere(fn (Builder $q) => $this->named($q, 'notes')))
            ->pluck('id')->all();

        return Invoice::withTrashed()->with(['customer', 'seller'])->withCount('items')->orderBy('id')->get()
            ->partition(fn (Invoice $i) => in_array($i->id, $suggested, true))->all();
    }

    private function invoiceColumns(): array
    {
        return ['id', 'الرقم', 'التاريخ', 'البياع', 'الزبون', 'بنود', '$', 'الحالة'];
    }

    private function invoiceRow(Invoice $i): array
    {
        return [$i->id, $i->invoice_number, $i->created_at, $i->seller?->name, $i->customer?->name, $i->items_count, $i->adjusted_total_usd, $i->status->value];
    }

    /** فواتير الشراء ما بيمسحها testdata:clear، والمنتج يلي فيها بيتأرشف بدل ما ينمسح */
    private function purchases(array $productIds): void
    {
        $numbers = PurchaseInvoice::query()->whereHas('items', fn ($q) => $q->whereIn('product_id', $productIds))->pluck('purchase_number');

        if ($numbers->isNotEmpty()) {
            $this->warn('فواتير شراء فيها منتجات من القائمة (ألغيها من اللوحة، والمنتج بيتأرشف): '.$numbers->implode('، '));
        }
    }

    private function section(string $title, array $columns, Collection $rows): void
    {
        $this->line("{$title}: {$rows->count()}");
        if ($rows->isNotEmpty()) {
            $this->table($columns, $rows->all());
        }
    }
}

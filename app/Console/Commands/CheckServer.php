<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\PurchaseInvoice;
use App\Support\XlsxReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** قراءة بس، ما بيغيّر شي بالقاعدة */
class CheckServer extends Command
{
    protected $signature = 'server:check {file? : ملف الأمين، حتى يعرض المنتجات يلي مو منه}';

    protected $description = 'شو موجود بالقاعدة: سعر الصرف، أعداد المنتجات، والفواتير والزباين (قراءة بس)';

    /** سعر الدولار بالليرة القديمة آلاف (12000)، وبالجديدة مية وشي (120) */
    private const OLD_POUND_FROM = 1000;

    public function handle(): int
    {
        $this->line('القاعدة: '.DB::connection()->getDatabaseName().' على '.DB::connection()->getConfig('host'));

        // من القاعدة مباشرة مو من الكاش
        $rate = ExchangeRate::query()->latest('id')->first();
        $value = (float) ($rate->usd_to_syp ?? config('pricing.default_usd_to_syp'));
        $this->line("سعر الصرف: {$value} ل.س للدولار = ".($value >= self::OLD_POUND_FROM ? 'الليرة القديمة' : 'الليرة الجديدة')
            .($rate === null ? ' (الافتراضي، ما حدا حدد سعر)' : " (من {$rate->created_at})"));

        $this->products();
        if ($this->argument('file') !== null) {
            $this->productsOutside($this->argument('file'));
        }
        $this->invoices();
        $this->customers();

        return self::SUCCESS;
    }

    private function products(): void
    {
        $products = Product::query()->toBase();
        $this->table(['المنتجات', 'العدد'], [
            ['الكل', $products->clone()->count()],
            ['موقوف', $products->clone()->where('is_active', false)->count()],
            ['مسعّر بالليرة', $products->clone()->where('price_currency', 'syp')->count()],
            ['بلا سعر أول', $products->clone()->whereNull('first_price_usd')->whereNull('first_price_syp')->count()],
            ['بلا سعر ثاني', $products->clone()->whereNull('second_price_usd')->whereNull('second_price_syp')->count()],
            ['بلا تكلفة', $products->clone()->whereNull('cost_price_usd')->count()],
            ['كميته صفر', $products->clone()->where('stock_quantity', 0)->count()],
            ['صور مرفوعة', ProductImage::query()->count()],
        ]);

        $counts = $products->clone()->selectRaw('category_id, COUNT(*) AS c')->groupBy('category_id')->pluck('c', 'category_id');
        $rows = [];
        foreach (Category::query()->whereNull('parent_id')->with('children')->orderBy('sort_order')->get() as $main) {
            $rows[] = [$main->name, '(مباشرة بالرئيسية)', $counts[$main->id] ?? 0];
            foreach ($main->children as $child) {
                $rows[] = ['', $child->name, $counts[$child->id] ?? 0];
            }
        }
        $rows[] = ['بدون فئة', '', $counts[''] ?? 0];
        $this->table(['الفئة', 'التصنيف', 'العدد'], $rows);
    }

    private function productsOutside(string $file): void
    {
        $codes = array_column(XlsxReader::rows($file, 'products'), 'product_code');
        $extra = Product::withTrashed()->orderBy('id')->get(['id', 'name', 'product_code', 'stock_quantity', 'deleted_at'])
            ->reject(fn (Product $p) => in_array($p->product_code, $codes, true));

        $this->line("منتجات مو من ملف الأمين: {$extra->count()}");
        $this->table(['id', 'الرمز', 'الاسم', 'الكمية', 'محذوف'], $extra->map(fn (Product $p) => [
            $p->id, $p->product_code, $p->name, $p->stock_quantity, $p->trashed() ? 'نعم' : '',
        ]));
    }

    private function invoices(): void
    {
        $invoices = Invoice::withTrashed()->with(['customer', 'seller'])->withCount('items')->orderBy('id')->get();

        $this->line("فواتير البيع: {$invoices->count()}");
        $this->table(['id', 'الرقم', 'التاريخ', 'البياع', 'الزبون', 'بنود', '$', 'الحالة'], $invoices->map(fn (Invoice $i) => [
            $i->id, $i->invoice_number, $i->created_at, $i->seller?->name, $i->customer?->name,
            $i->items_count, $i->adjusted_total_usd, $i->status->value,
        ]));

        $purchases = PurchaseInvoice::query()->orderBy('id')->get();
        $this->line("فواتير الشراء: {$purchases->count()} ".$purchases->pluck('purchase_number')->implode('، '));
    }

    private function customers(): void
    {
        $invoices = Invoice::withTrashed()->toBase()->selectRaw('customer_id, COUNT(*) AS c')->groupBy('customer_id')->pluck('c', 'customer_id');
        $customers = Customer::withTrashed()->orderBy('id')->get();

        $this->line("الزباين: {$customers->count()}");
        $this->table(['id', 'الاسم', 'التلفون', 'انضاف', 'فواتير'], $customers->map(fn (Customer $c) => [
            $c->id, $c->name, $c->phone, $c->created_at, $invoices[$c->id] ?? 0,
        ]));
    }
}

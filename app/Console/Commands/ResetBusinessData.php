<?php

namespace App\Console\Commands;

use App\Services\BusinessDataResetter;
use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ResetBusinessData extends Command
{
    private const KEPT = ['users' => 'المستخدمين', 'categories' => 'الفئات', 'units' => 'وحدات القياس', 'exchange_rates' => 'أسعار الصرف'];

    private const DELETED = [
        'invoices' => 'الفواتير', 'invoice_items' => 'بنود الفواتير', 'invoice_audits' => 'سجل تعديلات الفواتير',
        'payments' => 'الدفعات', 'payment_allocations' => 'توزيع الدفعات', 'invoice_returns' => 'المرتجعات',
        'invoice_return_items' => 'بنود المرتجعات', 'purchase_invoices' => 'فواتير الشراء', 'purchase_invoice_items' => 'بنود الشراء',
        'stock_movements' => 'حركات المخزون', 'ai_scans' => 'مسح الصور بالذكاء', 'customers' => 'الزباين',
    ];

    private const PRODUCTS = ['products' => 'المنتجات', 'product_units' => 'وحدات المنتجات', 'product_images' => 'صور المنتجات'];

    protected $signature = 'business:reset
        {--with-products : امسح المنتجات كمان}
        {--dry-run : اعرض شو رح ينمسح بس}';

    protected $description = 'مسح كل الفواتير والزباين والدفعات والمشتريات والحركات، وبيضلوا المستخدمين (بياخد نسخة احتياطية قبل)';

    public function handle(BusinessDataResetter $resetter, DatabaseBackupService $backups): int
    {
        $withProducts = (bool) $this->option('with-products');
        $database = DB::connection()->getDatabaseName();
        $host = DB::connection()->getConfig('host');
        $this->line("القاعدة: {$database} على {$host}:".DB::connection()->getConfig('port'));

        $missing = array_filter([...$resetter->tables(true), ...array_keys(self::KEPT)], fn (string $table) => ! Schema::hasTable($table));
        if ($missing !== []) {
            $this->error('هالقاعدة ناقصها جداول ('.implode('، ', $missing).'). لازم ينرفع v15 عالسيرفر بالأول.');

            return self::FAILURE;
        }

        $deleted = self::DELETED + ($withProducts ? self::PRODUCTS : []);
        $kept = self::KEPT + ($withProducts ? [] : self::PRODUCTS);
        $before = $this->counts($deleted + $kept);
        $this->table(['الجدول', 'هلق', 'بعد المسح'], $this->rows($deleted + $kept, $before, fn (string $table) => isset($deleted[$table]) ? 0 : $before[$table]));

        if (! $withProducts) {
            $this->stock();
        }

        if ($this->option('dry-run')) {
            $this->line('عرض بس، ما انمسح شي.');

            return self::SUCCESS;
        }

        if ($this->ask("المسح نهائي. للموافقة اكتب اسم القاعدة ({$database})") !== $database) {
            $this->line('ما انمسح شي.');

            return self::FAILURE;
        }

        try {
            $this->line('عم باخد نسخة احتياطية...');
            $backup = $backups->create();
            $this->info("انحفظت النسخة: {$backup['path']} ({$backup['rows']} سطر، {$backup['bytes']} بايت)");
            $resetter->reset($withProducts, $backup['tables']);
        } catch (Throwable $e) {
            $this->error('ما انمسح شي: '.$e->getMessage());

            return self::FAILURE;
        }

        try {
            $resetter->restartNumbering($withProducts);
        } catch (Throwable $e) {
            $this->warn('انمسحت البيانات، بس الترقيم ما رجع من 1: '.$e->getMessage());
        }

        $after = $this->counts($deleted + $kept);
        $this->table(['الجدول', 'قبل', 'بعد'], $this->rows($deleted + $kept, $before, fn (string $table) => $after[$table]));
        $this->info('خلص التصفير. المستخدمين وكلمات السر متل ما كانوا.');

        return self::SUCCESS;
    }

    /** @return array<string, int> */
    private function counts(array $tables): array
    {
        return array_map(fn (string $table) => DB::table($table)->count(), array_combine(array_keys($tables), array_keys($tables)));
    }

    private function rows(array $titles, array $first, callable $second): array
    {
        return array_map(fn (string $table, string $title) => [$title, $first[$table], $second($table)], array_keys($titles), $titles);
    }

    private function stock(): void
    {
        /** @var Collection $products */
        $products = DB::table('products')->where('stock_quantity', '!=', 0)->orderBy('id')->get(['id', 'product_code', 'name', 'stock_quantity']);
        if ($products->isEmpty()) {
            return;
        }

        $this->warn("المنتجات بتضل، بس الكمية بتصير صفر لـ {$products->count()} منتج (الكميات بترجع من استيراد الجرد):");
        $this->table(['id', 'الرمز', 'الاسم', 'الكمية'], $products->take(30)->map(fn (object $p) => (array) $p)->all());
        if ($products->count() > 30) {
            $this->line('... و '.($products->count() - 30).' غيرهم.');
        }
    }
}

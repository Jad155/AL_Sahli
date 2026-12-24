<?php

namespace App\Console\Commands;

use App\Services\DemoDataCleaner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ClearDemoData extends Command
{
    protected $signature = 'demo:clear {--force : بدون سؤال تأكيد}';

    protected $description = 'مسح منتجات وفواتير وزباين السيدر القديم (بيعرض شو رح ينمسح وبيسأل قبل)';

    public function handle(DemoDataCleaner $demo): int
    {
        $this->line('القاعدة: '.DB::connection()->getDatabaseName().' على '.DB::connection()->getConfig('host'));

        $plan = $demo->clean(dryRun: true);
        $this->table(['البيانات التجريبية', 'العدد'], [
            ['فواتير بتنمسح', $plan['invoices']],
            ['دفعات بتنمسح', $plan['payments']],
            ['منتجات بتنمسح', count($plan['products_deleted'])],
            ['منتجات بتتأرشف (مستعملة بفواتير عملتوها إنتو)', count($plan['products_archived'])],
            ['زباين بينمسحوا', count($plan['customers_deleted'])],
            ['زباين بيضلوا (إلهم فواتير عملتوها إنتو)', count($plan['customers_kept'])],
        ]);

        foreach (['products_deleted' => 'منتجات بتنمسح', 'products_archived' => 'منتجات بتتأرشف',
            'customers_deleted' => 'زباين بينمسحوا', 'customers_kept' => 'زباين بيضلوا'] as $key => $title) {
            if ($plan[$key] !== []) {
                $this->line("{$title}: ".implode('، ', $plan[$key]));
            }
        }

        if (! $this->option('force') && ! $this->confirm('المسح نهائي. أكمل؟')) {
            $this->line('ما انمسح شي.');

            return self::FAILURE;
        }

        $demo->clean();
        $this->info('انمسحت البيانات التجريبية.');

        return self::SUCCESS;
    }
}

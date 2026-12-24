<?php

namespace App\Console\Commands;

use App\Services\DemoDataCleaner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ClearTestData extends Command
{
    protected $signature = 'testdata:clear
        {--invoices= : أرقام (id) الفواتير، بينهم فاصلة}
        {--customers= : أرقام (id) الزباين}
        {--products= : أرقام (id) المنتجات}';

    protected $description = 'مسح فواتير وزباين ومنتجات تجربة بتحددهم إنت بأرقامهم (الأرقام من server:check)، وبيرجّع كمياتهم للمخزون';

    public function handle(DemoDataCleaner $cleaner): int
    {
        $this->line('القاعدة: '.DB::connection()->getDatabaseName().' على '.DB::connection()->getConfig('host'));

        try {
            $ids = array_map($this->ids(...), $this->options());
            $ids = ['invoices' => $ids['invoices'], 'customers' => $ids['customers'], 'products' => $ids['products']];
            if (array_filter($ids) === []) {
                throw new RuntimeException('حدد شو بدك تمسح: --invoices=1,2 --customers=3 --products=4');
            }
            $plan = $cleaner->cleanChosen($ids, dryRun: true);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['شو رح يصير', 'مين'], [
            ['فواتير بتنمسح (مع البديلة المربوطة فيها)', implode('، ', $plan['invoice_numbers'])],
            ['دفعات بتنمسح', $plan['payments']],
            ['كميات بترجع للمخزون', implode('، ', array_map(fn ($name, $qty) => "{$name}: {$qty}", array_keys($plan['stock_restored']), $plan['stock_restored']))],
            ['منتجات بتنمسح', implode('، ', $plan['products_deleted'])],
            ['منتجات بتتأرشف (مستعملة بفواتير باقية)', implode('، ', $plan['products_archived'])],
            ['زباين بينمسحوا', implode('، ', $plan['customers_deleted'])],
            ['زباين بيضلوا (إلهم فواتير أو دفعات باقية)', implode('، ', $plan['customers_kept'])],
        ]);

        if (! $this->confirm('المسح نهائي. أكمل؟')) {
            $this->line('ما انمسح شي.');

            return self::FAILURE;
        }

        $cleaner->cleanChosen($ids);
        $this->info('انمسحت بيانات التجربة.');

        return self::SUCCESS;
    }

    /** "1, 2,3" => [1, 2, 3] */
    private function ids(mixed $option): array
    {
        $parts = array_filter(array_map('trim', explode(',', is_string($option) ? $option : '')), fn (string $id) => $id !== '');
        foreach ($parts as $id) {
            if (! ctype_digit($id)) {
                throw new RuntimeException("«{$id}» مو رقم.");
            }
        }

        return array_values(array_unique(array_map('intval', $parts)));
    }
}

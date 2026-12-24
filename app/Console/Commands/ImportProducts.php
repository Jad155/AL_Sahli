<?php

namespace App\Console\Commands;

use App\Services\ProductImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ImportProducts extends Command
{
    protected $signature = 'products:import
        {file : مسار ملف Excel تبع الأمين}
        {--syp-only : بس المنتجات المسعّرة بالليرة، والباقي ما بينلمس}
        {--dry-run : جرّب واعرض النتيجة بدون حفظ}';

    protected $description = 'إضافة وتحديث المنتجات الحقيقية من ملف الأمين (.xlsx)';

    public function handle(ProductImportService $products): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $this->line('القاعدة: '.DB::connection()->getDatabaseName().' على '.DB::connection()->getConfig('host'));

        try {
            $result = $products->import($this->argument('file'), $dryRun, (bool) $this->option('syp-only'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['جديد', 'تحدّث', 'بلا تغيير', 'محذوف من اللوحة (ما رجع)'], [
            [$result['created'], $result['updated'], $result['unchanged'], count($result['deleted'])],
        ]);

        if ($result['syp'] > 0) {
            $this->line("{$result['syp']} منتج مسعّر بالليرة انحفظ سعرهم بالليرة متل الملف (سعر الصرف الحالي {$result['rate']}).");
        }

        if ($result['inactive'] !== []) {
            $this->warn(count($result['inactive']).' منتج سعره ناقص بالملف (الجديد منهم انضاف موقوف):');
            array_map($this->line(...), $result['inactive']);
        }

        $this->info($dryRun ? 'تجربة بس، ما انحفظ شي.' : 'تم الحفظ.');

        return self::SUCCESS;
    }
}

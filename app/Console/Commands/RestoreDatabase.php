<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class RestoreDatabase extends Command
{
    protected $signature = 'backup:restore
        {file? : مسار النسخة (بدونه: آخر نسخة)}
        {--list : اعرض النسخ الموجودة بس}
        {--force : بدون سؤال تأكيد}';

    protected $description = 'استرجاع قاعدة البيانات من نسخة احتياطية (بيمسح القاعدة الحالية)';

    public function handle(DatabaseBackupService $backups): int
    {
        try {
            $files = $backups->all();
            if ($this->option('list')) {
                array_map($this->line(...), $files);

                return self::SUCCESS;
            }

            $file = $this->argument('file') ?? $files[0] ?? null;
            if ($file === null) {
                $this->error('ما في ولا نسخة احتياطية.');

                return self::FAILURE;
            }

            $database = DB::connection()->getDatabaseName();
            $host = DB::connection()->getConfig('host');
            if (! $this->option('force') && ! $this->confirm("رح ينمسح كل شي بالقاعدة «{$database}» على {$host} ويرجع محله {$file}. متأكد؟")) {
                return self::FAILURE;
            }

            foreach ($backups->restore($file) as $table => $rows) {
                $this->line("{$table}: {$rows}");
            }
        } catch (Throwable $e) {
            $this->error('فشل الاسترجاع: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('رجعت النسخة وعدد السطور مطابق. شغّل هلق: php artisan migrate --force');

        return self::SUCCESS;
    }
}

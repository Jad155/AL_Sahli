<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Throwable;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'نسخة احتياطية كاملة عن قاعدة البيانات لمخزن النسخ، ومسح النسخ القديمة';

    public function handle(DatabaseBackupService $backups): int
    {
        try {
            $backup = $backups->create();
        } catch (Throwable $e) {
            // لازم يبين باللوغ: نسخة ما انعملت = خطر
            Log::error('Database backup failed.', ['error' => $e->getMessage()]);
            $this->error('فشل النسخ الاحتياطي: '.$e->getMessage());

            return self::FAILURE;
        }

        // المسح بعد نجاح النسخة الجديدة بس
        $pruned = $backups->prune(config('backup.keep_days'));
        Log::info('Database backup stored.', Arr::except($backup, 'tables') + ['pruned' => $pruned]);
        $this->info("انحفظت النسخة {$backup['path']} ({$backup['bytes']} بايت، {$backup['rows']} سطر). انمسح {$pruned} نسخ قديمة.");

        return self::SUCCESS;
    }
}

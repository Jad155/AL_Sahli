<?php

namespace Tests\Feature;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** بند 23. النسخ والاسترجاع الحقيقي على MySQL مجرّب وموثّق بـ docs/BACKUP_RESTORE_AR.md */
class BackupTest extends TestCase
{
    public function test_backup_is_scheduled_daily_in_damascus_time(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'backup:database'));

        $this->assertNotNull($event);
        $this->assertSame('0 3 * * *', $event->expression);
        $this->assertSame('Asia/Damascus', $event->timezone);
    }

    public function test_old_backups_are_pruned_but_the_last_one_always_stays(): void
    {
        $this->travelTo('2026-12-23 00:00:00');
        $disk = Storage::fake(config('backup.disk'));
        foreach (['2026-10-01', '2026-11-01', '2026-12-22'] as $day) {
            $disk->put("database/backup-{$day}_000000.sql.gz", 'x');
        }

        $this->assertSame(2, app(DatabaseBackupService::class)->prune(30));
        $this->assertSame(['database/backup-2026-12-22_000000.sql.gz'], $disk->allFiles());

        $this->travelTo('2027-12-23 00:00:00');
        $this->assertSame(0, app(DatabaseBackupService::class)->prune(30));
    }

    public function test_failed_backup_is_reported_and_keeps_the_old_ones(): void
    {
        $disk = Storage::fake(config('backup.disk'));
        $disk->put('database/backup-2020-01-01_000000.sql.gz', 'x');
        Log::shouldReceive('error')->once();

        // النسخ لـ MySQL بس، فمع sqlite لازم يفشل
        config(['database.default' => 'sqlite']);
        $this->artisan('backup:database')->assertFailed();
        $this->assertCount(1, $disk->allFiles());
    }
}

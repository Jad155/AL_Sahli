<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** وين عم تنحفظ صور المنتجات، ورح تضل بعد الرفع الجاي ولا لأ */
class CheckImages extends Command
{
    protected $signature = 'images:check {--files : افحص كمان إذا في صور مسجّلة بالقاعدة وملفها ضايع}';

    protected $description = 'فحص تخزين صور المنتجات (Volume أو S3) حتى ما تضيع مع كل رفع';

    public function handle(): int
    {
        $disk = config('filesystems.images_disk');
        $this->line("مكان الصور (IMAGES_DISK): {$disk}");

        $safe = config("filesystems.disks.{$disk}.driver") === 's3' ? $this->checkBucket($disk) : $this->checkVolume($disk);

        if ($this->option('files')) {
            $this->countMissing($disk);
        }

        return $safe ? self::SUCCESS : self::FAILURE;
    }

    private function checkBucket(string $disk): bool
    {
        $path = 'products/.check-'.Str::random(8);

        try {
            $storage = Storage::disk($disk);
            $ok = $storage->put($path, 'ok') && $storage->get($path) === 'ok';
            $storage->delete($path);
        } catch (Throwable $e) {
            $this->error('IMAGES: المخزن مو عم يرد: '.$e->getMessage());

            return false;
        }

        $ok ? $this->info('IMAGES: المخزن شغّال (كتابة وقراءة وحذف).') : $this->error('IMAGES: ما قدرنا نكتب بالمخزن.');

        return $ok;
    }

    private function checkVolume(string $disk): bool
    {
        $root = str_replace('\\', '/', Storage::disk($disk)->path(''));

        if (getenv('RAILWAY_ENVIRONMENT_ID') === false && getenv('RAILWAY_ENVIRONMENT') === false) {
            $this->info("IMAGES: على هالجهاز بالمجلد {$root}");

            return true;
        }

        // Railway بتحط هالمتغير لحالها لما يكون في Volume مربوط بالخدمة
        $mount = rtrim(str_replace('\\', '/', (string) getenv('RAILWAY_VOLUME_MOUNT_PATH')), '/');

        if ($mount !== '' && str_starts_with(rtrim($root, '/').'/', $mount.'/')) {
            $this->info("IMAGES: على Volume ({$mount})، الصور بتضل بعد الرفع.");

            return true;
        }

        $this->error('IMAGES: الصور على هارد الـ container وبتضيع مع كل رفع! اربط Volume بالمسار '.rtrim($root, '/').' أو استعمل IMAGES_DISK=s3.');

        return false;
    }

    private function countMissing(string $disk): void
    {
        $paths = ProductImage::query()->pluck('path')
            ->merge(Product::query()->whereNotNull('image_path')->pluck('image_path'))
            ->unique()
            ->reject(fn (string $path) => str_starts_with($path, 'images/')); // صور جاية مع الكود
        $missing = $paths->reject(fn (string $path) => Storage::disk($disk)->exists($path));

        $this->line("صور مسجّلة: {$paths->count()}، ملفها ضايع: {$missing->count()}");
    }
}

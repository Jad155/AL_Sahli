<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImageUploader
{
    private const DIRECTORY = 'products';

    public function store(UploadedFile $file): string
    {
        try {
            $path = $file->store(self::DIRECTORY, $this->disk());
        } catch (Throwable $e) {
            report($e);
            $path = false;
        }

        // مكان التخزين (مثلاً S3) مو عم يرد
        return $path ?: throw new BusinessException('تعذّر حفظ الصورة، حاول بعد قليل.', ErrorCode::IMAGE_STORAGE_FAILED, 503);
    }

    public function delete(?string $path): void
    {
        // صور الداتا التجريبية بمجلد public/images ما بتنحذف
        if ($path !== null && ! $this->isBundled($path)) {
            Storage::disk($this->disk())->delete($path);
        }
    }

    public function url(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        // صور الداتا التجريبية (public/images/products) بتضل موجودة حتى بعد إعادة الرفع على السيرفر
        return $this->isBundled($path) ? asset($path) : Storage::disk($this->disk())->url($path);
    }

    /** محلي (public) أو S3: الهارد تبع Railway بينمسح مع كل رفع، فهونيك لازم S3 */
    private function disk(): string
    {
        return config('filesystems.images_disk');
    }

    private function isBundled(string $path): bool
    {
        return str_starts_with($path, 'images/');
    }
}

<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ImageUploader
{
    private const DISK = 'public';

    private const DIRECTORY = 'products';

    public function store(UploadedFile $file): string
    {
        return $file->store(self::DIRECTORY, self::DISK);
    }

    public function delete(?string $path): void
    {
        // صور الداتا التجريبية بمجلد public/images ما بتنحذف
        if ($path !== null && ! $this->isBundled($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public function url(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        // صور الداتا التجريبية (public/images/products) بتضل موجودة حتى بعد إعادة الرفع على السيرفر
        return $this->isBundled($path) ? asset($path) : Storage::disk(self::DISK)->url($path);
    }

    private function isBundled(string $path): bool
    {
        return str_starts_with($path, 'images/');
    }
}
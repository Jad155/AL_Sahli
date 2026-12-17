<?php

namespace App\Contracts\Services;

use App\DTOs\LabelReading;
use App\DTOs\RecognitionResult;
use Illuminate\Http\UploadedFile;

interface ProductRecognizerInterface
{
    /** @param list<array{id:int,name:string,barcode:?string,description:?string}> $catalog */
    public function identify(UploadedFile $image, array $catalog): RecognitionResult;

    /** قراءة الاسم والكلمات والباركود من الصورة بدون كتالوج (لتضييق البحث بقاعدة كبيرة) */
    public function readLabel(UploadedFile $image): LabelReading;
}
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IdentifyProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => ['required_without:barcode', 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
            'barcode' => ['required_without:image', 'nullable', 'string', 'max:64'],
        ];
    }

    public function messages(): array
    {
        return [
            'image.required_without' => 'أرسل صورة المنتج أو الباركود.',
            'barcode.required_without' => 'أرسل صورة المنتج أو الباركود.',
            'image.mimes' => 'الصورة يجب أن تكون jpg أو png أو webp.',
            'image.max' => 'حجم الصورة يجب ألا يتجاوز 5 ميغابايت.',
        ];
    }

    public function barcode(): ?string
    {
        $barcode = $this->validated('barcode');

        return $barcode !== null && trim($barcode) !== '' ? trim($barcode) : null;
    }
}

<?php

namespace App\Http\Requests;

use App\DTOs\CreateReturnData;
use Illuminate\Foundation\Http\FormRequest;

/** مرتجع بالصورة أو الباركود (multipart/form-data) */
class ScanReturnRequest extends FormRequest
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
            'quantity' => ['nullable', 'integer', 'min:1'],
            'restock' => ['nullable', 'boolean'],
            ...CreateReturnRequest::settlementRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'image.required_without' => 'أرسل صورة الصنف المرتجع أو الباركود.',
            'barcode.required_without' => 'أرسل صورة الصنف المرتجع أو الباركود.',
            'image.mimes' => 'الصورة يجب أن تكون jpg أو png أو webp.',
            'image.max' => 'حجم الصورة يجب ألا يتجاوز 5 ميغابايت.',
            'quantity.min' => 'الكمية يجب أن تكون 1 على الأقل.',
        ];
    }

    public function barcode(): ?string
    {
        $barcode = $this->validated('barcode');

        return $barcode !== null && trim($barcode) !== '' ? trim($barcode) : null;
    }

    public function quantity(): int
    {
        return (int) ($this->validated('quantity') ?? 1);
    }

    public function restock(): bool
    {
        return $this->has('restock') ? $this->boolean('restock') : true;
    }

    public function settings(): CreateReturnData
    {
        return CreateReturnRequest::settlementDto($this, []);
    }
}

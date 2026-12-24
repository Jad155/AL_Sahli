<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImportStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['stock'])],
            'file' => ['required', 'file', 'extensions:xlsx', 'max:5120'],
            'dry_run' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.in' => 'نوع الاستيراد لازم يكون stock.',
            'file.required' => 'اختار ملف إكسل (.xlsx).',
            'file.extensions' => 'الملف لازم يكون إكسل (.xlsx).',
            'file.max' => 'حجم الملف يجب ألا يتجاوز 5 ميغابايت.',
        ];
    }

    /** الافتراضي معاينة: الحفظ بيصير بس لما ينبعت dry_run=0 */
    public function isDryRun(): bool
    {
        return $this->boolean('dry_run', true);
    }
}

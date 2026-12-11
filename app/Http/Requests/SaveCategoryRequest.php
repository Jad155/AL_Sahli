<?php

namespace App\Http\Requests;

use App\DTOs\CategoryData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'اسم الفئة مطلوب.',
            'parent_id.exists' => 'الفئة الرئيسية غير موجودة.',
        ];
    }

    public function toDto(): CategoryData
    {
        return new CategoryData(
            name: $this->validated('name'),
            parentId: $this->validated('parent_id') !== null ? (int) $this->validated('parent_id') : null,
            description: $this->validated('description'),
            sortOrder: (int) ($this->validated('sort_order') ?? 0),
            isActive: $this->boolean('is_active', true),
        );
    }
}

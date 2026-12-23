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
            // أسماء السعر الأول والثاني للفئة الرئيسية (سوبر أدمن بس، والاسمين سوا). للتصنيف الفرعي بيتجاهلوا.
            'first_price_label' => ['nullable', 'string', 'max:50', 'required_with:second_price_label'],
            'second_price_label' => ['nullable', 'string', 'max:50', 'required_with:first_price_label'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'اسم الفئة مطلوب.',
            'first_price_label.required_with' => 'اكتب اسم السعر الأول كمان.',
            'second_price_label.required_with' => 'اكتب اسم السعر الثاني كمان.',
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
            firstPriceLabel: $this->validated('first_price_label'),
            secondPriceLabel: $this->validated('second_price_label'),
        );
    }
}

<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class BulkMoveProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_ids' => ['required', 'array', 'max:2000'],
            'product_ids.*' => ['integer'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return [
            'product_ids.required' => 'اختر منتجاً واحداً على الأقل.',
            'product_ids.max' => 'الحد الأقصى 2000 منتج في المرة الواحدة.',
            'category_id.exists' => 'الفئة غير موجودة.',
        ];
    }

    /** كلهم أو ولا واحد: استعلام واحد بدل exists لكل رقم */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $unknown = array_diff($this->productIds(), Product::query()->whereIn('id', $this->productIds())->pluck('id')->all());
            if ($unknown !== []) {
                $validator->errors()->add('product_ids', 'منتجات غير موجودة: '.implode('، ', array_slice($unknown, 0, 20)));
            }
        }];
    }

    /** @return list<int> */
    public function productIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->input('product_ids'))));
    }
}

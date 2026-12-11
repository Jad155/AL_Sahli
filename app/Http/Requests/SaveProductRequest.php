<?php

namespace App\Http\Requests;

use App\DTOs\ProductData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $requiredOnUpdate = $product ? 'required' : 'nullable';
        $price = ['required', 'numeric', 'min:0', 'max:99999999'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')->ignore($product?->id)],
            'description' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'max:4096'],
            'cost_price_usd' => $price,
            'wholesale_price_usd' => $price,
            'retail_price_usd' => $price,
            'min_stock_alert' => [$requiredOnUpdate, 'integer', 'min:0'],
            'is_active' => [$requiredOnUpdate, 'boolean'],
            'initial_stock' => ['nullable', 'integer', 'min:0'], // عند الإنشاء فقط
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'اسم المنتج مطلوب.',
            'barcode.unique' => 'هذا الباركود مستخدم لمنتج آخر.',
            'image.image' => 'الملف المرفوع يجب أن يكون صورة.',
            'image.max' => 'حجم الصورة يجب ألا يتجاوز 4 ميغابايت.',
        ];
    }

    public function toDto(): ProductData
    {
        return new ProductData(
            name: $this->validated('name'),
            barcode: $this->validated('barcode'),
            description: $this->validated('description'),
            costPriceUsd: (float) $this->validated('cost_price_usd'),
            wholesalePriceUsd: (float) $this->validated('wholesale_price_usd'),
            retailPriceUsd: (float) $this->validated('retail_price_usd'),
            minStockAlert: (int) ($this->validated('min_stock_alert') ?? 0),
            isActive: $this->boolean('is_active', true),
            initialStock: (int) ($this->validated('initial_stock') ?? 0),
            image: $this->file('image'),
        );
    }
}
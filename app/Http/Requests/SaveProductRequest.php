<?php

namespace App\Http\Requests;

use App\DTOs\ProductData;
use App\Enums\Currency;
use App\Services\CurrencyConverter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * الأسعار: cost_price (يلي جايبو فيه) + student_price + doctor_price + pharmacist_price + public_price
 * price_currency = usd (افتراضي) أو syp: إذا بعتت بالليرة بتتحول للدولار بسعر الصرف الحالي.
 */
class SaveProductRequest extends FormRequest
{
    private const PRICES = ['cost_price', 'student_price', 'doctor_price', 'pharmacist_price', 'public_price'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $requiredOnUpdate = $product ? 'required' : 'nullable';
        $price = ['required', 'numeric', 'min:0', 'max:9999999999'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'product_code' => ['nullable', 'string', 'max:50', Rule::unique('products', 'product_code')->ignore($product?->id)],
            'manufacturer' => ['nullable', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')->ignore($product?->id)],
            'description' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'max:4096'],
            'price_currency' => ['nullable', Rule::enum(Currency::class)],
            'cost_price' => $price,
            'student_price' => $price,
            'doctor_price' => $price,
            'pharmacist_price' => $price,
            'public_price' => $price,
            'min_stock_alert' => [$requiredOnUpdate, 'integer', 'min:0'],
            'is_active' => [$requiredOnUpdate, 'boolean'],
            'initial_stock' => ['nullable', 'integer', 'min:0'], // عند الإنشاء فقط
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'اسم المنتج مطلوب.',
            'product_code.unique' => 'رمز المنتج مستخدم لمنتج آخر.',
            'barcode.unique' => 'هذا الباركود مستخدم لمنتج آخر.',
            'category_id.exists' => 'الفئة غير موجودة.',
            'cost_price.required' => 'السعر يلي جبت فيه المنتج مطلوب.',
            'student_price.required' => 'سعر الطالب مطلوب.',
            'doctor_price.required' => 'سعر الطبيب مطلوب.',
            'pharmacist_price.required' => 'سعر الصيدلي مطلوب.',
            'public_price.required' => 'سعر العموم مطلوب.',
            'image.image' => 'الملف المرفوع يجب أن يكون صورة.',
            'image.max' => 'حجم الصورة يجب ألا يتجاوز 4 ميغابايت.',
        ];
    }

    public function toDto(): ProductData
    {
        $currency = Currency::from($this->validated('price_currency') ?? 'usd');
        $converter = app(CurrencyConverter::class);
        $usd = fn (string $field) => $converter->toUsd((float) $this->validated($field), $currency);

        return new ProductData(
            name: $this->validated('name'),
            categoryId: $this->validated('category_id') !== null ? (int) $this->validated('category_id') : null,
            productCode: $this->validated('product_code'),
            manufacturer: $this->validated('manufacturer'),
            barcode: $this->validated('barcode'),
            description: $this->validated('description'),
            costPriceUsd: $usd('cost_price'),
            studentPriceUsd: $usd('student_price'),
            doctorPriceUsd: $usd('doctor_price'),
            pharmacistPriceUsd: $usd('pharmacist_price'),
            publicPriceUsd: $usd('public_price'),
            minStockAlert: (int) ($this->validated('min_stock_alert') ?? 0),
            isActive: $this->boolean('is_active', true),
            initialStock: (int) ($this->validated('initial_stock') ?? 0),
            image: $this->file('image'),
        );
    }
}

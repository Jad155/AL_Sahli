<?php

namespace App\Http\Requests;

use App\DTOs\ProductData;
use App\Enums\Currency;
use App\Services\CurrencyConverter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * الأسعار: cost_price (يلي جايبو فيه، بيشوفو السوبر أدمن بس) + first_price (السعر الأول) + second_price (السعر الثاني)
 * price_currency = usd (افتراضي) أو syp: إذا بعتت بالليرة بتتحول للدولار بسعر الصرف الحالي.
 */
class SaveProductRequest extends FormRequest
{
    private const PRICES = ['cost_price', 'first_price', 'second_price'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $requiredOnUpdate = $product ? 'required' : 'nullable';
        $price = ['required', 'numeric', 'min:0', 'max:9999999999'];

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'product_code' => ['nullable', 'string', 'max:50', Rule::unique('products', 'product_code')->ignore($product?->id)],
            'manufacturer' => ['nullable', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')->ignore($product?->id)],
            'description' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'max:4096'], // الصورة الأساسية (الحقل القديم)
            // صور إضافية، مجموع صور المنتج 6 كحد أقصى (ProductImageService => too_many_images)
            'images' => ['nullable', 'array'],
            'images.*' => ['image', 'max:4096'],
            'price_currency' => ['nullable', Rule::enum(Currency::class)],
            // بالتعديل: إذا ما انبعتت بتضل متل ما هي (الأدمن ما بيشوف التكلفة أصلاً)
            'cost_price' => $product ? ['sometimes', ...$price] : $price,
            'first_price' => $price,
            'second_price' => $price,
            'min_stock_alert' => [$requiredOnUpdate, 'integer', 'min:0'],
            'is_active' => [$requiredOnUpdate, 'boolean'],
            'initial_stock' => ['nullable', 'integer', 'min:0'], // عند الإنشاء فقط
        ];

        // PATCH: كل حقل لحالو
        return $this->isMethod('patch') ? array_map(fn (array $rule) => ['sometimes', ...$rule], $rules) : $rules;
    }

    public function messages(): array
    {
        return [
            'name.required' => 'اسم المنتج مطلوب.',
            'product_code.unique' => 'رمز المنتج مستخدم لمنتج آخر.',
            'barcode.unique' => 'هذا الباركود مستخدم لمنتج آخر.',
            'category_id.exists' => 'الفئة غير موجودة.',
            'cost_price.required' => 'السعر يلي جبت فيه المنتج مطلوب.',
            'first_price.required' => 'السعر الأول مطلوب.',
            'second_price.required' => 'السعر الثاني مطلوب.',
            'image.image' => 'الملف المرفوع يجب أن يكون صورة.',
            'images.*.image' => 'الملف المرفوع يجب أن يكون صورة.',
            'images.*.max' => 'حجم الصورة يجب ألا يتجاوز 4 ميغابايت.',
            'image.max' => 'حجم الصورة يجب ألا يتجاوز 4 ميغابايت.',
        ];
    }

    /** بالتعديل: الأعمدة يلي لازم تتغير بس. null = كلها (منتج جديد) */
    private function sentColumns(): ?array
    {
        if ($this->route('product') === null) {
            return null;
        }

        $columns = ['cost_price' => 'cost_price_usd', 'first_price' => 'first_price_usd', 'second_price' => 'second_price_usd'];
        $sent = array_keys($this->validated());

        // PUT بيعدّل كل الحقول، ما عدا التكلفة إذا ما انبعتت
        if (! $this->isMethod('patch')) {
            $sent = array_merge($sent, ['category_id', 'product_code', 'manufacturer', 'barcode', 'description']);
        }

        return array_values(array_unique(array_map(fn (string $field) => $columns[$field] ?? $field, $sent)));
    }

    public function toDto(): ProductData
    {
        $currency = Currency::from($this->validated('price_currency') ?? 'usd');
        $converter = app(CurrencyConverter::class);
        $usd = fn (string $field) => $converter->toUsd((float) $this->validated($field), $currency);

        return new ProductData(
            name: (string) $this->validated('name'),
            categoryId: $this->validated('category_id') !== null ? (int) $this->validated('category_id') : null,
            productCode: $this->validated('product_code'),
            manufacturer: $this->validated('manufacturer'),
            barcode: $this->validated('barcode'),
            description: $this->validated('description'),
            costPriceUsd: $usd('cost_price'),
            firstPriceUsd: $usd('first_price'),
            secondPriceUsd: $usd('second_price'),
            minStockAlert: (int) ($this->validated('min_stock_alert') ?? 0),
            isActive: $this->boolean('is_active', true),
            initialStock: (int) ($this->validated('initial_stock') ?? 0),
            image: $this->file('image'),
            images: array_values($this->file('images') ?? []),
            only: $this->sentColumns(),
        );
    }
}

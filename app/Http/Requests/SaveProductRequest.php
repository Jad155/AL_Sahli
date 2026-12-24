<?php

namespace App\Http\Requests;

use App\DTOs\ProductData;
use App\Enums\Currency;
use App\Enums\PriceTier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * الأسعار: cost_price (يلي جايبو فيه، بيشوفو السوبر أدمن بس) + first_price (السعر الأول) + second_price (السعر الثاني)
 * price_currency = usd أو syp: العملة يلي المنتج مسعّر فيها. usd: الليرة بتتحرك مع سعر الصرف. syp: الليرة ثابتة متل ما انكتبت.
 * إذا ما انبعت: منتج جديد = usd، والتعديل = عملة المنتج الحالية. cost_currency للتكلفة لحالها (الافتراضي = price_currency).
 * السعر أو التكلفة null أو 0 = ناقص (ما بينباع فيه / ما بيدخل بالهامش).
 */
class SaveProductRequest extends FormRequest
{
    private const LIMITS = ['first_max_discount_percent', 'second_max_discount_percent'];

    /** أقصى خصم بيحدده السوبر أدمن بس */
    public function authorize(): bool
    {
        return ! $this->hasAny(self::LIMITS) || $this->user()->role->canManageCatalog();
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $requiredOnUpdate = $product ? 'required' : 'nullable';
        // بالتعديل ممكن السعر يكون null (منتج ناقص سعره)، بس PUT لازم يبعت الحقل
        $price = [$product ? 'present' : 'required', 'nullable', 'numeric', 'min:0', 'max:9999999999'];
        $limit = ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'];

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
            'cost_currency' => ['nullable', Rule::enum(Currency::class)],
            'first_max_discount_percent' => $limit,
            'second_max_discount_percent' => $limit,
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
            'first_price.present' => 'السعر الأول مطلوب.',
            'second_price.present' => 'السعر الثاني مطلوب.',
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

        $sent = array_keys($this->validated());

        // PUT بيعدّل كل الحقول، ما عدا التكلفة إذا ما انبعتت
        if (! $this->isMethod('patch')) {
            $sent = array_merge($sent, ['category_id', 'product_code', 'manufacturer', 'barcode', 'description']);
        }

        return array_values(array_unique($sent));
    }

    public function toDto(): ProductData
    {
        $number = fn (string $field) => $this->validated($field) === null ? null : (float) $this->validated($field);
        $prices = [];
        foreach (PriceTier::values() as $tier) {
            if (array_key_exists("{$tier}_price", $this->validated())) {
                $prices[$tier] = $number("{$tier}_price");
            }
        }

        return new ProductData(
            name: (string) $this->validated('name'),
            categoryId: $this->validated('category_id') !== null ? (int) $this->validated('category_id') : null,
            productCode: $this->validated('product_code'),
            manufacturer: $this->validated('manufacturer'),
            barcode: $this->validated('barcode'),
            description: $this->validated('description'),
            costPrice: $number('cost_price'),
            prices: $prices,
            minStockAlert: (int) ($this->validated('min_stock_alert') ?? 0),
            isActive: $this->boolean('is_active', true),
            priceCurrency: Currency::tryFrom((string) $this->validated('price_currency')),
            costCurrency: Currency::tryFrom((string) $this->validated('cost_currency')),
            firstMaxDiscountPercent: $number('first_max_discount_percent'),
            secondMaxDiscountPercent: $number('second_max_discount_percent'),
            initialStock: (int) ($this->validated('initial_stock') ?? 0),
            image: $this->file('image'),
            images: array_values($this->file('images') ?? []),
            only: $this->sentColumns(),
        );
    }
}

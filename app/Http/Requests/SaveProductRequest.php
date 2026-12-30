<?php

namespace App\Http\Requests;

use App\DTOs\ProductData;
use App\DTOs\ProductUnitData;
use App\Enums\Currency;
use App\Enums\PriceTier;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Unit;
use App\Support\PriceName;
use App\Support\RecognitionTexts;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * الأسعار: cost_price (يلي جايبو فيه، بيشوفو السوبر أدمن بس) + first_price (السعر الأول) + second_price (السعر الثاني)
 * price_currency = usd أو syp: العملة يلي المنتج مسعّر فيها. usd: الليرة بتتحرك مع سعر الصرف. syp: الليرة ثابتة متل ما انكتبت.
 * إذا ما انبعت: منتج جديد = usd، والتعديل = عملة المنتج الحالية. cost_currency للتكلفة لحالها (الافتراضي = price_currency).
 * السعر أو التكلفة null أو 0 = ناقص (ما بينباع فيه / ما بيدخل بالهامش).
 */
class SaveProductRequest extends FormRequest
{
    private const LIMITS = ['first_max_discount_percent', 'second_max_discount_percent'];

    /** حقول الوحدة الأساسية المحفوظة على المنتج */
    private const PRODUCT_FIELDS = ['first_price', 'second_price', 'barcode', ...self::LIMITS];

    private const MAX_UNITS = 3; // الأساسية + وحدتين

    private const MAX_FACTOR = 10000;

    /** أقصى خصم بيحدده السوبر أدمن بس */
    public function authorize(): bool
    {
        $units = $this->input('units');
        $unitLimits = is_array($units) && array_filter($units, fn ($unit) => is_array($unit) && Arr::hasAny($unit, self::LIMITS)) !== [];

        return ! ($unitLimits || $this->hasAny(self::LIMITS)) || $this->user()->role->canManageCatalog();
    }

    /** سعر وباركود وخصم الوحدة الأساسية هنن نفسهم تبع المنتج: إذا انبعتوا على الوحدة بس، بينحفظوا على المنتج */
    protected function prepareForValidation(): void
    {
        $this->merge(array_filter(
            Arr::only($this->baseUnitInput(), self::PRODUCT_FIELDS),
            fn (string $field) => ! $this->has($field),
            ARRAY_FILTER_USE_KEY,
        ));

        // التنضيف قبل الفحص حتى ينعدّ الطول صح
        if (is_array($texts = $this->input('recognition_texts'))) {
            $this->merge(['recognition_texts' => array_map(fn ($text) => is_string($text) ? RecognitionTexts::clean($text) : $text, $texts)]);
        }
    }

    private function baseUnitInput(): array
    {
        $units = $this->input('units');

        return is_array($units) ? (Arr::first($units, fn ($unit) => is_array($unit) && filter_var($unit['is_base'] ?? false, FILTER_VALIDATE_BOOLEAN)) ?? []) : [];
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
            'initial_stock' => ['nullable', 'integer', 'min:0'], // عند الإنشاء فقط، بالوحدة الأساسية
        ];

        // كل وحدات المنتج (يلي مو بالقائمة بتنشال). ما انبعتت = بتضل متل ما هي، [] = بلا وحدات
        $unitRules = [
            'units' => ['sometimes', 'array', 'list', 'max:'.self::MAX_UNITS],
            'units.*.unit_id' => ['required', 'integer', 'distinct', Rule::exists('units', 'id')],
            'units.*.factor' => ['required', 'integer', 'distinct', 'min:1', 'max:'.self::MAX_FACTOR],
            'units.*.is_base' => ['nullable', 'boolean'],
            'units.*.first_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'units.*.second_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'units.*.barcode' => ['nullable', 'string', 'max:64'],
            'units.*.first_max_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'units.*.second_max_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'units.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ];

        // القائمة كاملة. ما انبعتت = بتضل متل ما هي (حتى بـ PUT)، [] أو null = بلا نصوص. المكرر بينشال بـ toDto
        $textRules = [
            'recognition_texts' => ['sometimes', 'bail', 'nullable', 'array', 'list', function (string $attribute, array $texts, Closure $fail) {
                if (array_filter($texts, is_string(...)) === $texts && ($error = RecognitionTexts::countError($texts)) !== null) {
                    $fail($error);
                }
            }],
            'recognition_texts.*' => ['bail', 'required', 'string', function (string $attribute, string $text, Closure $fail) {
                if (($error = RecognitionTexts::textError($text)) !== null) {
                    $fail($error);
                }
            }],
        ];

        // PATCH: كل حقل لحالو
        return ($this->isMethod('patch') ? array_map(fn (array $rule) => ['sometimes', ...$rule], $rules) : $rules) + $unitRules + $textRules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty()) {
                $this->checkUnits($validator);
                $this->checkBarcodes($validator);
            }
        }];
    }

    private function checkUnits(Validator $validator): void
    {
        $units = $this->input('units') ?? [];
        if ($units === []) {
            return;
        }

        $current = $this->route('product')?->units()->pluck('unit_id')->all() ?? [];
        $active = Unit::query()->whereIn('id', array_column($units, 'unit_id'))->where('is_active', true)->pluck('id')->all();
        $bases = 0;

        foreach ($units as $index => $unit) {
            $isBase = filter_var($unit['is_base'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $bases += $isBase ? 1 : 0;

            if ($isBase !== ((int) $unit['factor'] === 1)) {
                $validator->errors()->add("units.{$index}.factor", 'معامل الوحدة الأساسية 1، ومعامل باقي الوحدات 2 أو أكثر.');
            }
            // الوحدة المعطلة بتضل على المنتجات يلي مستعملتها
            if (! in_array((int) $unit['unit_id'], [...$active, ...$current], false)) {
                $validator->errors()->add("units.{$index}.unit_id", 'هذه الوحدة معطلة، اختر وحدة أخرى.');
            }
            foreach ($isBase ? self::PRODUCT_FIELDS : [] as $field) {
                // == مقصودة: 5 و "5.0" نفس السعر
                if (array_key_exists($field, $unit) && $unit[$field] != $this->input($field)) {
                    $validator->errors()->add("units.{$index}.{$field}", 'هذه القيمة للوحدة الأساسية محفوظة على المنتج نفسه، ولا يمكن إرسال قيمتين مختلفتين.');
                }
            }
        }

        if ($bases !== 1) {
            $validator->errors()->add('units', 'حدد وحدة أساسية واحدة للمنتج.');
        }
    }

    /** الباركود فريد بين المنتجات والوحدات سوا (قاعدة البيانات بتمنع التكرار جوّا كل جدول بس) */
    private function checkBarcodes(Validator $validator): void
    {
        $product = $this->route('product');
        $codes = $this->filled('barcode') ? ['barcode' => (string) $this->input('barcode')] : [];
        $own = $this->has('barcode') || $this->isMethod('put') ? $this->input('barcode') : $product?->barcode;
        $units = $this->input('units');
        $used = [(string) $own];

        foreach ($units ?? [] as $index => $unit) {
            $isBase = filter_var($unit['is_base'] ?? false, FILTER_VALIDATE_BOOLEAN);
            // ما انبعت = بيضل باركود الوحدة الحالي
            $code = array_key_exists('barcode', $unit) ? $unit['barcode'] : $product?->units->firstWhere('unit_id', (int) $unit['unit_id'])?->barcode;
            if ($isBase || blank($code)) {
                continue;
            }
            if (in_array((string) $code, $used, true)) {
                $validator->errors()->add("units.{$index}.barcode", 'لا يمكن استعمال الباركود نفسه لأكثر من وحدة.');
            }
            $used[] = (string) $code;
            $codes["units.{$index}.barcode"] = (string) $code;
        }

        if ($units === null && filled($own) && $product?->units->contains('barcode', $own)) {
            $validator->errors()->add('barcode', 'هذا الباركود مستخدم لوحدة أخرى من المنتج نفسه.');
        }

        $products = Product::withTrashed()->whereIn('barcode', $codes)->whereKeyNot($product?->id ?? 0)->pluck('barcode')->all();
        $others = ProductUnit::query()->whereIn('barcode', $codes)->where('product_id', '!=', $product?->id ?? 0)->pluck('barcode')->all();
        foreach ($codes as $field => $code) {
            if (in_array($code, [...$products, ...$others], true)) {
                $validator->errors()->add($field, 'هذا الباركود مستخدم لمنتج آخر.');
            }
        }
    }

    /** @return list<ProductUnitData>|null */
    private function units(): ?array
    {
        $units = $this->validated('units');

        return $units === null ? null : array_map(function (array $unit, int $index) {
            $number = fn (string $field) => $unit[$field] === null ? null : (float) $unit[$field];
            $prices = $sent = [];

            foreach (PriceTier::values() as $tier) {
                if (array_key_exists("{$tier}_price", $unit)) {
                    $prices[$tier] = $number("{$tier}_price");
                }
            }
            foreach (self::LIMITS as $limit) {
                if (array_key_exists($limit, $unit)) {
                    $sent[$limit] = $number($limit);
                }
            }
            if (array_key_exists('barcode', $unit)) {
                $sent['barcode'] = $unit['barcode'];
            }

            return new ProductUnitData(
                (int) $unit['unit_id'], (int) $unit['factor'], (int) $unit['factor'] === 1, (int) ($unit['sort_order'] ?? $index), $prices, $sent,
            );
        }, $units, array_keys($units));
    }

    public function messages(): array
    {
        [$first, $second] = $this->priceNames();

        return [
            'name.required' => 'اسم المنتج مطلوب.',
            'product_code.unique' => 'رمز المنتج مستخدم لمنتج آخر.',
            'barcode.unique' => 'هذا الباركود مستخدم لمنتج آخر.',
            'units.max' => 'للمنتج 3 وحدات كحد أقصى: الأساسية ووحدتان.',
            'units.*.unit_id.distinct' => 'لا يمكن تكرار الوحدة نفسها.',
            'units.*.factor.distinct' => 'لا يمكن أن يكون لوحدتين المعامل نفسه.',
            'recognition_texts.*.required' => 'نص التعرّف لا يمكن أن يكون فارغاً.',
            'category_id.exists' => 'الفئة غير موجودة.',
            'cost_price.required' => 'سعر التكلفة مطلوب.',
            'first_price.required' => "{$first} مطلوب.",
            'second_price.required' => "{$second} مطلوب.",
            'first_price.present' => "{$first} مطلوب.",
            'second_price.present' => "{$second} مطلوب.",
            'image.image' => 'الملف المرفوع يجب أن يكون صورة.',
            'images.*.image' => 'الملف المرفوع يجب أن يكون صورة.',
            'images.*.max' => 'حجم الصورة يجب ألا يتجاوز 4 ميغابايت.',
            'image.max' => 'حجم الصورة يجب ألا يتجاوز 4 ميغابايت.',
        ];
    }

    public function attributes(): array
    {
        [$first, $second] = $this->priceNames();

        return [
            'recognition_texts' => 'نصوص التعرّف',
            'recognition_texts.*' => 'نص التعرّف',
            'first_price' => $first,
            'second_price' => $second,
            'units.*.first_price' => $first,
            'units.*.second_price' => $second,
            'first_max_discount_percent' => "أقصى خصم على {$first}",
            'second_max_discount_percent' => "أقصى خصم على {$second}",
        ];
    }

    /** أسماء السعرين حسب الفئة المرسلة، وإلا فئة المنتج الحالية */
    private function priceNames(): array
    {
        $categoryId = $this->input('category_id');
        $category = is_numeric($categoryId) ? Category::query()->with('parent')->find((int) $categoryId) : $this->route('product')?->category;

        return array_map(fn (PriceTier $tier) => PriceName::ofCategory($category, $tier), PriceTier::cases());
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
            units: $this->units(),
            recognitionTexts: RecognitionTexts::unique($this->validated('recognition_texts') ?? []),
        );
    }
}

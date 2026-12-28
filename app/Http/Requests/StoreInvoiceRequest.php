<?php

namespace App\Http\Requests;

use App\DTOs\CreateInvoiceData;
use App\DTOs\InvoiceItemData;
use App\Enums\Currency;
use App\Enums\PriceTier;
use App\Http\Requests\Concerns\HasPaymentPlan;
use App\Models\ProductUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreInvoiceRequest extends FormRequest
{
    use HasPaymentPlan;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_merge([
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            // اختياري: first|second، إذا ما انبعت: first
            'price_tier' => ['nullable', Rule::enum(PriceTier::class)],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'required', 'integer',
                Rule::exists('products', 'id')->whereNull('deleted_at'),
            ],
            // من units المنتج، والافتراضي الوحدة الأساسية. نفس المنتج ممكن يتكرر بوحدة تانية
            'items.*.product_unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.adjusted_unit_price' => ['nullable', 'numeric', 'min:0'],
            // first|second لكل بند، إذا ما انبعت بياخد price_tier الفاتورة
            'items.*.price_tier' => ['nullable', Rule::enum(PriceTier::class)],
        ], $this->paymentRules());
    }

    /** نفس المنتج بنفس الوحدة مرتين ممنوع (بلا product_unit_id = الوحدة الأساسية) */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $items = $this->input('items');
            $base = ProductUnit::query()->whereIn('id', array_filter(array_column($items, 'product_unit_id')))
                ->where('is_base', true)->pluck('id')->flip();
            $seen = [];

            foreach (array_values($items) as $index => $item) {
                $unit = $item['product_unit_id'] ?? null;
                $key = $item['product_id'].'-'.($unit === null || $base->has($unit) ? 'base' : $unit);

                if (isset($seen[$key])) {
                    $validator->errors()->add("items.{$index}.product_id", 'لا يمكن تكرار المنتج نفسه بالوحدة نفسها في الفاتورة.');
                }
                $seen[$key] = true;
            }
        }];
    }

    public function messages(): array
    {
        return array_merge([
            'items.required' => 'يجب إضافة منتج واحد على الأقل.',
            'items.*.quantity.min' => 'الكمية يجب أن تكون 1 على الأقل.',
        ], $this->paymentMessages());
    }

    public function toDto(): CreateInvoiceData
    {
        return new CreateInvoiceData(
            customerId: $this->validated('customer_id') !== null ? (int) $this->validated('customer_id') : null,
            sellerId: $this->user()->id,
            priceTier: PriceTier::tryFrom((string) $this->validated('price_tier')),
            currency: Currency::from($this->validated('currency') ?? 'usd'),
            notes: $this->validated('notes'),
            items: array_map(
                fn (array $i) => new InvoiceItemData(
                    productId: (int) $i['product_id'],
                    quantity: (int) $i['quantity'],
                    adjustedUnitPrice: isset($i['adjusted_unit_price']) ? (float) $i['adjusted_unit_price'] : null,
                    priceTier: PriceTier::tryFrom((string) ($i['price_tier'] ?? '')),
                    productUnitId: isset($i['product_unit_id']) ? (int) $i['product_unit_id'] : null,
                ),
                $this->validated('items')
            ),
            payment: $this->toPaymentPlan(),
        );
    }
}
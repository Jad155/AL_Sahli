<?php

namespace App\Http\Requests;

use App\DTOs\CreateInvoiceData;
use App\DTOs\InvoiceItemData;
use App\Enums\Currency;
use App\Enums\PriceTier;
use App\Http\Requests\Concerns\HasPaymentPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
                'required', 'integer', 'distinct',
                Rule::exists('products', 'id')->whereNull('deleted_at'),
            ],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.adjusted_unit_price' => ['nullable', 'numeric', 'min:0'],
            // first|second لكل بند، إذا ما انبعت بياخد price_tier الفاتورة
            'items.*.price_tier' => ['nullable', Rule::enum(PriceTier::class)],
        ], $this->paymentRules());
    }

    public function messages(): array
    {
        return array_merge([
            'items.required' => 'يجب إضافة منتج واحد على الأقل.',
            'items.*.product_id.distinct' => 'لا يمكن تكرار المنتج نفسه في الفاتورة.',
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
                ),
                $this->validated('items')
            ),
            payment: $this->toPaymentPlan(),
        );
    }
}
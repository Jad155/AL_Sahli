<?php

namespace App\Http\Requests;

use App\DTOs\AdjustInvoicePricesData;
use App\Enums\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInvoicePricesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'reason' => ['nullable', 'string', 'max:255'], // سبب تعديل فاتورة نهائية (بينحفظ بسجلها)
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.adjusted_unit_price' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function toDto(): AdjustInvoicePricesData
    {
        return new AdjustInvoicePricesData(
            currency: Currency::from($this->validated('currency') ?? 'usd'),
            prices: collect($this->validated('items'))
                ->mapWithKeys(fn (array $i) => [(int) $i['id'] => (float) $i['adjusted_unit_price']])
                ->all(),
            reason: $this->validated('reason'),
        );
    }
}
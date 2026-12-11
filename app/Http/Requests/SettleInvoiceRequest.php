<?php

namespace App\Http\Requests;

use App\DTOs\SettleInvoiceData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** تسديد دين فاتورة: amount فاضي = كل الباقي */
class SettleInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:999999999999'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'method' => ['nullable', Rule::in(PaymentMethod::manualValues())],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function toDto(): SettleInvoiceData
    {
        return new SettleInvoiceData(
            amount: $this->validated('amount') !== null ? (float) $this->validated('amount') : null,
            currency: Currency::from($this->validated('currency') ?? 'usd'),
            method: PaymentMethod::from($this->validated('method') ?? 'cash'),
            note: $this->validated('note'),
            actorId: $this->user()->id,
        );
    }
}

<?php

namespace App\Http\Requests;

use App\DTOs\PaymentData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'method' => ['nullable', Rule::in(PaymentMethod::manualValues())],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'أدخل مبلغ الدفعة.',
            'amount.gt' => 'المبلغ يجب أن يكون أكبر من صفر.',
        ];
    }

    public function toDto(): PaymentData
    {
        return new PaymentData(
            amount: (float) $this->validated('amount'),
            currency: Currency::from($this->validated('currency') ?? 'usd'),
            method: PaymentMethod::from($this->validated('method') ?? 'cash'),
            note: $this->validated('note'),
            receivedBy: $this->user()->id,
        );
    }
}
<?php

namespace App\Http\Requests;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * تغيير حالة الدفع لفاتورة نهائية (أدمن + سوبر أدمن):
 * - {"payment_status": "paid", "currency": "syp", "method": "cash"}  بيسجّل دفعة بكل الباقي
 * - {"payment_status": "unpaid", "reason": "انسجلت بالغلط"}          بيبطل دفعات هالفاتورة، وبترجع دين
 */
class ChangePaymentStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'payment_status' => ['required', Rule::in(['paid', 'unpaid'])],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'method' => ['nullable', Rule::in(PaymentMethod::manualValues())],
            'note' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'payment_status.required' => 'حدد حالة الدفع: paid (مدفوعة) أو unpaid (دين).',
            'payment_status.in' => 'حالة الدفع يجب أن تكون: paid (مدفوعة) أو unpaid (دين).',
        ];
    }

    public function markPaid(): bool
    {
        return $this->validated('payment_status') === 'paid';
    }

    public function currency(): Currency
    {
        return Currency::from($this->validated('currency') ?? 'usd');
    }

    public function method(): PaymentMethod
    {
        return PaymentMethod::from($this->validated('method') ?? 'cash');
    }

    public function reason(): string
    {
        return $this->validated('reason') ?? 'تغيير حالة الفاتورة إلى دين';
    }
}

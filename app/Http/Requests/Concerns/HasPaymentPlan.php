<?php

namespace App\Http\Requests\Concerns;

use App\DTOs\PaymentPlanData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\PaymentMode;
use App\Support\BusinessTime;
use Illuminate\Validation\Rule;

trait HasPaymentPlan
{
    protected function paymentRules(): array
    {
        return [
            // عند البيع: كامل أو دين. الدفع الجزئي بعدين من POST invoices/{id}/payments
            'payment_mode' => ['required', Rule::enum(PaymentMode::class)],
            'paid_amount' => ['prohibited_if:payment_mode,debt', 'nullable', 'numeric'],
            'payment_currency' => ['nullable', Rule::enum(Currency::class)],
            'payment_method' => ['nullable', Rule::in(PaymentMethod::manualValues())],
            'due_date' => ['nullable', 'date', 'after_or_equal:'.BusinessTime::today()],
            'payment_note' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function paymentMessages(): array
    {
        return [
            'payment_mode.required' => 'حدد طريقة الدفع: full (كامل) أو debt (دين).',
            'payment_mode.Illuminate\Validation\Rules\Enum' => 'عند البيع يكون الدفع كاملاً (full) أو ديناً (debt) فقط. تُسجَّل الدفعة الجزئية على الفاتورة بعد البيع.',
            'paid_amount.prohibited_if' => 'لا يوجد مبلغ مدفوع في حالة الدين الكامل.',
            'due_date.after_or_equal' => 'تاريخ الاستحقاق لا يمكن أن يسبق اليوم.',
        ];
    }

    public function toPaymentPlan(): PaymentPlanData
    {
        return new PaymentPlanData(
            mode: PaymentMode::from($this->validated('payment_mode')),
            currency: Currency::from($this->validated('payment_currency') ?? 'usd'),
            method: PaymentMethod::from($this->validated('payment_method') ?? 'cash'),
            dueDate: $this->validated('due_date'),
            note: $this->validated('payment_note'),
        );
    }
}
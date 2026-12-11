<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasPaymentPlan;
use Illuminate\Foundation\Http\FormRequest;

class FinalizeInvoiceRequest extends FormRequest
{
    use HasPaymentPlan;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->paymentRules();
    }

    public function messages(): array
    {
        return $this->paymentMessages();
    }
}
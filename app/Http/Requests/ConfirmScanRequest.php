<?php

namespace App\Http\Requests;

use App\Enums\PriceTier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfirmScanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'product_unit_id' => ['nullable', 'integer'], // من units المنتج، والافتراضي الوحدة الأساسية (أو وحدة الباركود)
            'quantity' => ['nullable', 'integer', 'min:1'],
            'price_tier' => ['nullable', Rule::enum(PriceTier::class)],
        ];
    }
}
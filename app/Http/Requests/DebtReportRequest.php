<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DebtReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // unpaid = ما دفع شي، partial = دافع دفعة، فاضي = الاتنين
            'status' => ['nullable', Rule::in(['unpaid', 'partial'])],
            'customer_id' => ['nullable', 'integer'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'seller_id' => ['nullable', 'integer'],
            'overdue' => ['nullable', 'boolean'],
            // تاريخ الفاتورة
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', Rule::when($this->filled('date_from'), 'after_or_equal:date_from')],
            'sort' => ['nullable', Rule::in(['remaining', 'oldest', 'newest'])],
        ];
    }

    public function filters(): array
    {
        return array_filter([
            'status' => $this->validated('status'),
            'customer_id' => $this->validated('customer_id'),
            'customer_name' => $this->validated('customer_name'),
            'seller_id' => $this->validated('seller_id'),
            'date_from' => $this->validated('date_from'),
            'date_to' => $this->validated('date_to'),
            'overdue' => $this->boolean('overdue'),
            'sort' => $this->validated('sort'),
        ], fn ($v) => $v !== null && $v !== false);
    }
}

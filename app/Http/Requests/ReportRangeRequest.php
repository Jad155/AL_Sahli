<?php

namespace App\Http\Requests;

use Carbon\CarbonInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportRangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'group' => ['nullable', Rule::in(['day', 'month'])],
            'sort' => ['nullable', Rule::in(['profit', 'quantity', 'revenue'])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    /** الافتراضي: آخر 30 يوماً */
    public function from(): CarbonInterface
    {
        return $this->date('from')?->startOfDay() ?? now()->subDays(29)->startOfDay();
    }

    public function to(): CarbonInterface
    {
        return $this->date('to')?->endOfDay() ?? now()->endOfDay();
    }

    public function group(): string
    {
        return $this->input('group', 'day');
    }

    public function sort(): string
    {
        return $this->input('sort', 'profit');
    }

    public function limit(): int
    {
        return (int) $this->input('limit', 10);
    }
}
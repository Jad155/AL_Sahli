<?php

namespace App\Http\Requests;

use App\Support\BusinessTime;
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
            'to' => ['nullable', 'date', Rule::when($this->filled('from'), 'after_or_equal:from')],
            'group' => ['nullable', Rule::in(['day', 'week', 'month'])],
            'sort' => ['nullable', Rule::in(['profit', 'quantity', 'revenue'])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    /** أول لحظة من اليوم بتوقيت دمشق (محوّلة لـ UTC). الافتراضي: آخر 30 يوماً */
    public function from(): CarbonInterface
    {
        return $this->filled('from')
            ? BusinessTime::startOfDay($this->validated('from'))
            : BusinessTime::startOfDay()->subDays(29);
    }

    public function to(): CarbonInterface
    {
        return BusinessTime::endOfDay($this->filled('to') ? $this->validated('to') : null);
    }

    public function group(): string
    {
        return $this->validated('group') ?? 'day';
    }

    public function sort(): string
    {
        return $this->validated('sort') ?? 'profit';
    }

    public function limit(): int
    {
        return (int) ($this->validated('limit') ?? 10);
    }
}
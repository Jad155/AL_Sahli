<?php

namespace App\Http\Requests;

use Carbon\CarbonInterface;
use Illuminate\Foundation\Http\FormRequest;

class DailySalesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['date' => ['nullable', 'date']];
    }

    /** الافتراضي: اليوم */
    public function day(): CarbonInterface
    {
        return $this->date('date') ?? now();
    }
}

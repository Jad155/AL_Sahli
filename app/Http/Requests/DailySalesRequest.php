<?php

namespace App\Http\Requests;

use App\Support\BusinessTime;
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

    /** أول لحظة من اليوم بتوقيت دمشق (محوّلة لـ UTC). الافتراضي: اليوم */
    public function day(): CarbonInterface
    {
        return BusinessTime::startOfDay($this->validated('date'));
    }
}

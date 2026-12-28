<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** إضافة أو تعديل وحدة بالقائمة العامة (سوبر أدمن). التعطيل: is_active = false */
class SaveUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $unit = $this->route('unit');

        return [
            'name' => [$unit ? 'sometimes' : 'required', 'required', 'string', 'max:50', Rule::unique('units', 'name')->ignore($unit?->id)],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['name.unique' => 'توجد وحدة بهذا الاسم.'];
    }
}

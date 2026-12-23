<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ArrangeProductImagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order' => ['required_without:primary_id', 'array', 'min:1'],
            'order.*' => ['integer', 'distinct'],
            'primary_id' => ['required_without:order', 'integer'],
        ];
    }

    /** @return list<int>|null */
    public function order(): ?array
    {
        $order = $this->validated('order');

        return $order === null ? null : array_map('intval', array_values($order));
    }

    public function primaryId(): ?int
    {
        return $this->validated('primary_id') !== null ? (int) $this->validated('primary_id') : null;
    }
}

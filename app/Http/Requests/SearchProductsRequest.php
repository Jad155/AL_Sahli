<?php

namespace App\Http\Requests;

use App\Enums\PriceTier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** البحث الفوري أثناء الكتابة: GET products/search?q=بانادول&limit=15 */
class SearchProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('products.search.max_suggestions', 30)],
            'category_id' => ['nullable', 'integer'],
            'category_key' => ['nullable', 'string', 'max:50'],
            'price_tier' => ['nullable', Rule::enum(PriceTier::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'q.required' => 'اكتب اسم المنتج أو رمزه أو الباركود للبحث.',
            'q.max' => 'نص البحث طويل جداً.',
        ];
    }

    public function term(): string
    {
        return trim((string) $this->validated('q'));
    }

    public function limit(): int
    {
        return (int) ($this->validated('limit') ?? 15);
    }
}

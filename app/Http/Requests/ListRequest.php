<?php

namespace App\Http\Requests;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PriceTier;
use App\Enums\StockMovementType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** فلاتر كل القوائم. القيمة الغلط بترجع 422 بدل ما تنتجاهل أو تعمل 500 */
class ListRequest extends FormRequest
{
    private const FLAGS = ['overdue', 'voided', 'low_stock', 'active_only', 'is_active', 'has_debt'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = ['nullable', 'integer'];
        $text = ['nullable', 'string', 'max:255'];

        return [
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', Rule::when($this->filled('date_from'), 'after_or_equal:date_from')],
            'customer_id' => $id,
            'seller_id' => $id,
            'user_id' => $id,
            'received_by' => $id,
            'processed_by' => $id,
            'invoice_id' => $id,
            'product_id' => $id,
            'category_id' => $id,
            'category_key' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', Rule::enum(InvoiceStatus::class)],
            // قيمة وحدة أو أكتر مفصولين بفاصلة: unpaid,partial = كل يلي عليها دين
            'payment_status' => ['nullable', 'string', function (string $attribute, mixed $value, \Closure $fail) {
                if (array_diff(explode(',', (string) $value), array_column(PaymentStatus::cases(), 'value')) !== []) {
                    $fail('validation.in')->translate();
                }
            }],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'type' => ['nullable', Rule::enum(StockMovementType::class)],
            'price_tier' => ['nullable', Rule::enum(PriceTier::class)],
            'search' => $text,
            'customer_name' => $text,
            'invoice_number' => $text,
            'supplier' => $text,
            'manufacturer' => $text,
        ] + array_fill_keys(self::FLAGS, ['nullable', Rule::in(['0', '1', 'true', 'false', true, false])]);
    }

    /** بس الفلاتر المبعوتة من هالأسماء، والـ flags كـ bool */
    public function filters(string ...$names): array
    {
        $filters = array_filter(
            array_intersect_key($this->validated(), array_flip($names)),
            fn ($value) => $value !== null,
        );

        foreach (array_intersect(self::FLAGS, array_keys($filters)) as $flag) {
            $filters[$flag] = $this->boolean($flag);
        }

        return $filters;
    }
}

<?php

namespace App\Http\Requests;

use App\Enums\CompletionReason;
use App\Enums\UserRole;
use Illuminate\Validation\Rule;

/** فلاتر قائمة المنتجات + "بحاجة لإكمال": needs_completion=1 ومعه reason اختياري (أدمن وسوبر أدمن) */
class ProductListRequest extends ListRequest
{
    public function authorize(): bool
    {
        $role = $this->user()->role;

        return ! $this->hasAny(['needs_completion', 'reason'])
            || ($role !== UserRole::Worker && ! ($this->input('reason') === CompletionReason::CostMissing->value && ! $role->canViewCostPrice()));
    }

    public function rules(): array
    {
        return [
            'needs_completion' => ['nullable', Rule::in(['0', '1', 'true', 'false', true, false])],
            'reason' => ['nullable', Rule::enum(CompletionReason::class)],
        ] + parent::rules();
    }

    /** الفلاتر العادية، بدون فلتر النواقص */
    public function productFilters(): array
    {
        return [
            // الوركر بيشوف المنتجات الفعّالة بس
            'active_only' => $this->user()->role === UserRole::Worker || $this->boolean('active_only'),
        ] + $this->filters(
            'search', 'category_id', 'category_key', 'manufacturer', 'low_stock', 'is_active', // category_key: human | labs | dental | ...
        );
    }

    /**
     * الأسباب المطلوبة (المنتج بيطلع إذا انطبق واحد منها). فاضية = بلا فلتر.
     * reason لحالو بيكفي، إلا إذا انبعت needs_completion=0.
     *
     * @return list<CompletionReason>
     */
    public function completionReasons(): array
    {
        $reason = CompletionReason::tryFrom((string) $this->validated('reason'));

        return match (true) {
            ! ($this->filled('needs_completion') ? $this->boolean('needs_completion') : $reason !== null) => [],
            $reason !== null => [$reason],
            default => CompletionReason::visibleTo($this->user()->role),
        };
    }
}

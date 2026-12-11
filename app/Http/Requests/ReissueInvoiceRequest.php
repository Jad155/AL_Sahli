<?php

namespace App\Http\Requests;

use App\DTOs\ReissueInvoiceData;
use App\DTOs\ReturnItemData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\ReturnSettlement;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * طلّع الفاتورة الجديدة بعد المرتجع.
 * settlement: refund (نرجع الزايد كاش) أو store_credit (رصيد للزبون) - افتراضي store_credit إذا في زبون.
 * items (اختياري): عناصر بترجع بنفس الطلب بدل ما تكبس عليها وحدة وحدة.
 */
class ReissueInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'settlement' => ['nullable', Rule::in([ReturnSettlement::Refund->value, ReturnSettlement::StoreCredit->value])],
            'refund_currency' => ['nullable', Rule::enum(Currency::class)],
            'refund_method' => ['nullable', Rule::in(PaymentMethod::manualValues())],
            'reason' => ['nullable', 'string', 'max:255'],
            'override_window' => ['nullable', 'boolean'],
            'items' => ['nullable', 'array'],
            'items.*.invoice_item_id' => ['required_with:items', 'integer', 'distinct'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
            'items.*.restock' => ['nullable', 'boolean'],
        ];
    }

    public function toDto(): ReissueInvoiceData
    {
        $invoice = $this->route('invoice');
        $default = $invoice?->customer_id ? ReturnSettlement::StoreCredit : ReturnSettlement::Refund;

        return new ReissueInvoiceData(
            settlement: ReturnSettlement::tryFrom((string) $this->validated('settlement')) ?? $default,
            refundCurrency: Currency::from($this->validated('refund_currency') ?? 'usd'),
            refundMethod: PaymentMethod::from($this->validated('refund_method') ?? 'cash'),
            reason: $this->validated('reason'),
            actorId: $this->user()->id,
            items: array_map(
                fn (array $i) => new ReturnItemData((int) $i['invoice_item_id'], (int) $i['quantity'], (bool) ($i['restock'] ?? true)),
                $this->validated('items') ?? []
            ),
            overrideWindow: $this->boolean('override_window'),
            canOverrideWindow: $this->user()->role === UserRole::SuperAdmin,
        );
    }
}

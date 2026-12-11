<?php

namespace App\Http\Requests;

use App\DTOs\CreateReturnData;
use App\DTOs\ReturnItemData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\ReturnSettlement;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            // كل سطر: invoice_item_id أو product_id أو barcode
            'items.*.invoice_item_id' => [
                'nullable', 'integer', 'distinct',
                'required_without_all:items.*.product_id,items.*.barcode',
            ],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.barcode' => ['nullable', 'string', 'max:64'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.restock' => ['nullable', 'boolean'],
            ...self::settlementRules(),
        ];
    }

    public static function settlementRules(): array
    {
        return [
            'settlement' => ['nullable', Rule::enum(ReturnSettlement::class)],
            'refund_currency' => ['nullable', Rule::enum(Currency::class)],
            'refund_method' => ['nullable', Rule::in(PaymentMethod::manualValues())],
            'reason' => ['nullable', 'string', 'max:255'],
            'override_window' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'حدد الأصناف المرتجعة.',
            'items.*.invoice_item_id.required_without_all' => 'حدد لكل صنف invoice_item_id أو product_id أو barcode.',
            'items.*.invoice_item_id.distinct' => 'لا يمكن تكرار البند نفسه.',
            'items.*.quantity.required' => 'حدد الكمية المرتجعة لكل صنف.',
            'items.*.quantity.min' => 'الكمية يجب أن تكون 1 على الأقل.',
        ];
    }

    public function toDto(): CreateReturnData
    {
        return self::settlementDto($this, array_map(
            fn (array $i) => new ReturnItemData(
                invoiceItemId: isset($i['invoice_item_id']) ? (int) $i['invoice_item_id'] : null,
                quantity: (int) $i['quantity'],
                restock: (bool) ($i['restock'] ?? true),
                productId: isset($i['product_id']) ? (int) $i['product_id'] : null,
                barcode: isset($i['barcode']) && trim($i['barcode']) !== '' ? trim($i['barcode']) : null,
            ),
            $this->validated('items')
        ));
    }

    /** @param list<ReturnItemData> $items */
    public static function settlementDto(FormRequest $request, array $items): CreateReturnData
    {
        return new CreateReturnData(
            items: $items,
            settlement: ReturnSettlement::from($request->validated('settlement') ?? 'refund'),
            refundCurrency: Currency::from($request->validated('refund_currency') ?? 'usd'),
            refundMethod: PaymentMethod::from($request->validated('refund_method') ?? 'cash'),
            reason: $request->validated('reason'),
            overrideWindow: $request->boolean('override_window'),
            canOverrideWindow: $request->user()->role === UserRole::SuperAdmin,
            processedBy: $request->user()->id,
        );
    }
}

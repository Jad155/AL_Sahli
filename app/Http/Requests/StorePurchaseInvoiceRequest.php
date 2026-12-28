<?php

namespace App\Http\Requests;

use App\DTOs\CreatePurchaseInvoiceData;
use App\DTOs\PurchaseItemData;
use App\Enums\Currency;
use App\Support\BusinessTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * فاتورة شراء (بضاعة داخلة عالمستودع):
 * {
 *   "supplier_name": "شركة الأمل للتجهيزات الطبية",   // اختياري
 *   "supplier_invoice_number": "A-7781",             // اختياري
 *   "purchased_at": "2026-12-17",                    // اختياري (الافتراضي اليوم)
 *   "currency": "usd" | "syp",                       // عملة الأسعار المكتوبة (الافتراضي usd)
 *   "update_cost_price": true,                       // سعر الشراء بيصير سعر التكلفة بالمنتج (الافتراضي true)
 *   "notes": "...",
 *   "items": [
 *     {"product_id": 5, "quantity": 100, "unit_cost": 0.55},   // unit_cost مطلوب: سعر وحدة السطر
 *     {"product_id": 5, "product_unit_id": 6, "quantity": 2, "unit_cost": 5}, // علبتين: المخزون بيزيد 2 × المعامل
 *     {"barcode": "6291000000103", "quantity": 20, "unit_cost": 0.6, "first_price": 1, "second_price": 0.8}
 *   ]
 * }
 */
class StorePurchaseInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->role->canManagePurchases();
    }

    public function rules(): array
    {
        $price = ['nullable', 'numeric', 'min:0', 'max:9999999999'];

        return [
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:100'],
            'purchased_at' => ['nullable', 'date', 'before_or_equal:'.BusinessTime::today()],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'update_cost_price' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => [
                'required_without:items.*.barcode', 'nullable', 'integer',
                Rule::exists('products', 'id')->whereNull('deleted_at'),
            ],
            'items.*.barcode' => ['required_without:items.*.product_id', 'nullable', 'string', 'max:64'],
            // من units المنتج، والافتراضي وحدة الباركود أو الوحدة الأساسية
            'items.*.product_unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999999'], // سعر الوحدة لكل سطر
            'items.*.first_price' => $price,
            'items.*.second_price' => $price,
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'أضف منتجاً واحداً على الأقل إلى فاتورة الشراء.',
            'items.min' => 'أضف منتجاً واحداً على الأقل إلى فاتورة الشراء.',
            'items.*.product_id.required_without' => 'أرسل product_id أو barcode لكل بند.',
            'items.*.barcode.required_without' => 'أرسل product_id أو barcode لكل بند.',
            'items.*.product_id.exists' => 'المنتج غير موجود.',
            'items.*.quantity.required' => 'الكمية مطلوبة.',
            'items.*.quantity.min' => 'الكمية يجب أن تكون 1 على الأقل.',
            'items.*.unit_cost.required' => 'سعر الشراء مطلوب لكل سطر.',
            'purchased_at.before_or_equal' => 'تاريخ الشراء لا يمكن أن يكون في المستقبل.',
        ];
    }

    public function toDto(): CreatePurchaseInvoiceData
    {
        $num = fn ($v) => $v === null || $v === '' ? null : (float) $v;

        // validated() بتقدّم السطور يلي فيها product_id على سطور الباركود: منرجّع ترتيب الطلب
        $items = $this->validated('items');
        ksort($items);

        return new CreatePurchaseInvoiceData(
            supplierName: $this->validated('supplier_name'),
            supplierInvoiceNumber: $this->validated('supplier_invoice_number'),
            purchasedAt: $this->validated('purchased_at') ?? BusinessTime::today(),
            currency: Currency::from($this->validated('currency') ?? 'usd'),
            updateCostPrice: $this->boolean('update_cost_price', true),
            notes: $this->validated('notes'),
            items: array_map(fn (array $i) => new PurchaseItemData(
                productId: isset($i['product_id']) ? (int) $i['product_id'] : null,
                barcode: $i['barcode'] ?? null,
                quantity: (int) $i['quantity'],
                unitCost: $num($i['unit_cost'] ?? null),
                firstPrice: $num($i['first_price'] ?? null),
                secondPrice: $num($i['second_price'] ?? null),
                productUnitId: isset($i['product_unit_id']) ? (int) $i['product_unit_id'] : null,
            ), array_values($items)),
            actorId: $this->user()->id,
        );
    }
}

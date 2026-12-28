<?php

namespace App\Http\Resources;

use App\Enums\InvoiceStatus;
use App\Enums\Currency;
use App\Models\InvoiceAudit;
use App\Models\InvoiceItem;
use App\Models\PaymentAllocation;
use App\Support\Amount;
use App\Support\BusinessTime;
use App\Support\MoneyText;
use App\Support\UsdAmount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * الليرة: سعر الوحدة مقرّب (MoneyRounding)، ومجموع البند = سعر الوحدة المقرّب × الكمية،
 * ومجموع الفاتورة = مجموع البنود المقرّبة. الدولار بخانتين.
 *
 * السعر قبل الزيادة (real_*) بيرجع للسوبر أدمن بس. الأدمن والوركر بيرجعلهم السعر مع الزيادة (adjusted_*) بس.
 *
 * @mixin \App\Models\Invoice
 */
class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $rate = (float) $this->exchange_rate;
        $showReal = (bool) $request->user()?->role->canViewPriceBeforeIncrease();
        // الليرة محفوظة مع كل مبلغ، ما منحسبها من الدولار هون
        $money = fn ($usd, $syp) => ['usd' => UsdAmount::of($usd), 'syp' => (float) $syp];
        $amount = fn (Amount $a) => $money($a->usd, $a->syp);

        $total = $this->total();
        $paid = $this->paid();
        $due = $this->due();

        $windowDays = (int) config('returns.window_days');
        $deadline = $this->finalized_at?->copy()->setTimezone(BusinessTime::timezone())->addDays($windowDays)->endOfDay()->utc();

        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'price_tier' => $this->price_tier->value,
            'price_tier_label' => $this->price_tier->label(),
            'exchange_rate' => $rate,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'shop_name' => $this->customer->shop_name,
                'price_tier' => $this->customer->price_tier?->value,
                'price_tier_label' => $this->customer->price_tier?->label(),
                'phone' => $this->customer->phone,
            ] : null),
            'seller' => $this->whenLoaded('seller', fn () => [
                'id' => $this->seller->id,
                'name' => $this->seller->name,
            ]),
            'totals' => [
                'real' => $this->when($showReal, fn () => $money($this->real_total_usd, $this->real_total_syp)),
                'adjusted' => $amount($total),
            ],
            'payment_status' => $this->payment_status->value,
            'payment_status_label' => $this->payment_status->label(),
            'payment' => [
                'status' => $this->payment_status->value,
                'status_label' => $this->payment_status->label(),
                'paid' => $amount($paid),
                'due' => $amount($due),
                'summary' => MoneyText::paidOf($paid->usd, $total->usd, $paid->syp, $total->syp),
                'due_date' => $this->due_date?->toDateString(),
                'is_overdue' => $this->due_date !== null
                    && ! $due->isSettled()
                    && $this->due_date->toDateString() < BusinessTime::today(),
            ],
            'returns' => [
                'window_days' => $windowDays,
                'deadline' => $deadline?->toIso8601String(),
                'is_window_open' => $this->status === InvoiceStatus::Final
                    && $deadline !== null
                    && now()->lte($deadline),
                'returned' => $money($this->returned_usd, $this->returned_syp),
            ],
            // الفاتورة البديلة (بعد مرتجع أو تسديد دين)
            'reissue' => [
                'reason' => $this->reissue_reason?->value,
                'reason_label' => $this->reissue_reason?->label(),
                'replaces' => $this->whenLoaded('replacesInvoice', fn () => $this->replacesInvoice ? [
                    'id' => $this->replacesInvoice->id,
                    'invoice_number' => $this->replacesInvoice->invoice_number,
                ] : null),
                'replaced_by' => $this->whenLoaded('replacedByInvoice', fn () => $this->replacedByInvoice ? [
                    'id' => $this->replacedByInvoice->id,
                    'invoice_number' => $this->replacedByInvoice->invoice_number,
                ] : null),
            ],
            'notes' => $this->notes,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(
                fn (InvoiceItem $item) => array_filter([
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name,
                    'product_unit_id' => $item->product_unit_id, // null = منتج بلا وحدات
                    'quantity' => $item->quantity, // بوحدة السطر
                    ...$item->unitFields(), // unit_name, unit_factor, base_quantity
                    'price_tier' => $item->price_tier->value,
                    'category_key' => $item->product?->mainCategoryKey(), // مفتاح الفئة الرئيسية
                    'main_category_id' => $item->product?->mainCategoryInfo()['main_category_id'],
                    // أسماء السعرين: الفئات الجديدة مفتاحها null
                    'first_price_label' => $item->product?->mainCategoryInfo()['first_price_label'],
                    'second_price_label' => $item->product?->mainCategoryInfo()['second_price_label'],
                    'returned_quantity' => (int) $item->returned_quantity,
                    'returnable_quantity' => $item->quantity - (int) $item->returned_quantity,
                    'real_unit_price' => $showReal ? $money($item->real_unit_price_usd, $item->real_unit_price_syp) : null,
                    'adjusted_unit_price' => $money($item->adjusted_unit_price_usd, $item->adjusted_unit_price_syp),
                    'real_line_total' => $showReal ? $amount($item->realTotal()) : null,
                    'adjusted_line_total' => $amount($item->adjustedTotal()),
                ], fn ($value, $key) => $showReal || ! str_starts_with($key, 'real_'), ARRAY_FILTER_USE_BOTH)
            )->all()),
            'payments' => $this->whenLoaded('allocations', fn () => $this->allocations->map(
                fn (PaymentAllocation $a) => [
                    'payment_id' => $a->payment_id,
                    'amount' => $amount($a->money()),
                    'currency' => $a->payment?->currency->value,
                    'original_amount' => match ($a->payment?->currency) {
                        null => null,
                        Currency::Usd => UsdAmount::of($a->payment->amount),
                        Currency::Syp => (float) $a->payment->amount,
                    },
                    'method' => $a->payment?->method->value,
                    'paid_at' => $a->payment?->paid_at->toIso8601String(),
                    'is_voided' => $a->payment?->voided_at !== null,
                ]
            )->all()),
            // الإلغاء والتعديل بعد الإنهاء وإبطال الدفعات (الأحدث أولاً)
            'history' => $this->whenLoaded('audits', fn () => $this->audits->map(fn (InvoiceAudit $a) => [
                'action' => $a->action->value,
                'action_label' => $a->action->label(),
                'reason' => $a->reason,
                'user' => $a->user ? ['id' => $a->user->id, 'name' => $a->user->name] : null, // null = النظام
                'payment_id' => $a->payment_id,
                'at' => $a->created_at->toIso8601String(),
            ])->all()),
            // المسودة بتنلغى لحالها بهالوقت إذا ما خلصت (null للفواتير النهائية)
            'expires_at' => $this->expires_at?->toIso8601String(),
            'finalized_at' => $this->finalized_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}

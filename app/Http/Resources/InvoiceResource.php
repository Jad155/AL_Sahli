<?php

namespace App\Http\Resources;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\InvoiceItem;
use App\Models\PaymentAllocation;
use App\Support\SypRounding;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * الليرة: سعر الوحدة مقرّب (SypRounding)، ومجموع البند = سعر الوحدة المقرّب × الكمية،
 * ومجموع الفاتورة = مجموع البنود المقرّبة. الدولار بدون تقريب.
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
        $sypRate = $this->sypRate();
        $unit = fn ($usd) => ['usd' => round((float) $usd, 4), 'syp' => SypRounding::unitPrice($usd, $rate)];
        $line = fn (int $qty, $usd) => [
            'usd' => round($qty * (float) $usd, 4),
            'syp' => round($qty * SypRounding::unitPrice($usd, $rate), 2),
        ];
        // مبالغ الدفع بالليرة بسعر الفاتورة الفعلي (حتى دفع المجموع المقرّب = مسدّد بالكامل)
        $money = fn ($usd) => ['usd' => round((float) $usd, 4), 'syp' => round((float) $usd * $sypRate, 2)];

        $totalUsd = (float) $this->adjusted_total_usd;
        $totalSyp = (float) $this->adjusted_total_syp;
        $paidUsd = (float) $this->paid_usd;
        $paidSyp = min($totalSyp, round($paidUsd * $sypRate, 2));
        $dueUsd = max(0.0, round($totalUsd - $paidUsd, 4));
        $dueSyp = $this->payment_status === PaymentStatus::Paid ? 0.0 : max(0.0, round($totalSyp - $paidSyp, 2));

        $windowDays = (int) config('returns.window_days');
        $deadline = $this->finalized_at?->copy()->addDays($windowDays)->endOfDay();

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
                'real' => $this->when($showReal, fn () => ['usd' => round((float) $this->real_total_usd, 4), 'syp' => (float) $this->real_total_syp]),
                'adjusted' => ['usd' => round($totalUsd, 4), 'syp' => $totalSyp],
            ],
            'payment' => [
                'status' => $this->payment_status->value,
                'paid' => ['usd' => round($paidUsd, 4), 'syp' => $paidSyp],
                'due' => ['usd' => $dueUsd, 'syp' => $dueSyp],
                // "دفع 100 من 200"
                'summary' => sprintf(
                    'دفع %s من %s $ (%s من %s ل.س)',
                    $this->num($paidUsd), $this->num($totalUsd), $this->num($paidSyp), $this->num($totalSyp)
                ),
                'due_date' => $this->due_date?->toDateString(),
                'is_overdue' => $this->due_date !== null
                    && $dueUsd > 0.01
                    && $this->due_date->lt(today()),
            ],
            'returns' => [
                'window_days' => $windowDays,
                'deadline' => $deadline?->toIso8601String(),
                'is_window_open' => $this->status === InvoiceStatus::Final
                    && $deadline !== null
                    && now()->lte($deadline),
                'returned' => $money($this->returned_usd),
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
                    'quantity' => $item->quantity,
                    'returned_quantity' => (int) $item->returned_quantity,
                    'returnable_quantity' => $item->quantity - (int) $item->returned_quantity,
                    'real_unit_price' => $showReal ? $unit($item->real_unit_price_usd) : null,
                    'adjusted_unit_price' => $unit($item->adjusted_unit_price_usd),
                    'real_line_total' => $showReal ? $line($item->quantity, $item->real_unit_price_usd) : null,
                    'adjusted_line_total' => $line($item->quantity, $item->adjusted_unit_price_usd),
                ], fn ($value, $key) => $showReal || ! str_starts_with($key, 'real_'), ARRAY_FILTER_USE_BOTH)
            )->all()),
            'payments' => $this->whenLoaded('allocations', fn () => $this->allocations->map(
                fn (PaymentAllocation $a) => [
                    'payment_id' => $a->payment_id,
                    'amount' => $money($a->amount_usd),
                    'currency' => $a->payment?->currency->value,
                    'original_amount' => $a->payment !== null ? (float) $a->payment->amount : null,
                    'method' => $a->payment?->method->value,
                    'paid_at' => $a->payment?->paid_at->toIso8601String(),
                    'is_voided' => $a->payment?->voided_at !== null,
                ]
            )->all()),
            'finalized_at' => $this->finalized_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}

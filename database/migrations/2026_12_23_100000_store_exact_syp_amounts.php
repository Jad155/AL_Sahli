<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * الليرة صارت محفوظة بدل ما تنحسب من الدولار كل مرة:
 * سعر الوحدة بالليرة على كل سطر، والمدفوع بالليرة على الفاتورة والدفعة والتوزيع، ومبالغ المرتجع.
 *
 * الفواتير القديمة بتاخد نفس الأرقام يلي كانت تنعرض (قاعدة التقريب القديمة: 395 بتضل 395)
 * حتى ما يتغير ولا مجموع فاتورة مطبوعة.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'invoice_items' => ['real_unit_price_syp', 'adjusted_unit_price_syp'],
        'invoice_return_items' => ['real_unit_price_syp', 'adjusted_unit_price_syp'],
        'invoices' => ['paid_syp', 'returned_syp'],
        'payments' => ['amount_syp'],
        'payment_allocations' => ['amount_syp'],
        'invoice_returns' => ['total_syp', 'credit_applied_syp', 'store_credit_syp', 'refund_syp'],
        'purchase_invoice_items' => ['unit_cost_syp'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column) {
                    $t->decimal($column, 20, 2)->default(0);
                }
            });
        }

        $this->backfillLines();
        $this->backfillPayments();
        $this->backfillReturns();
    }

    public function down(): void
    {
        // الأعمدة القديمة بالدولار ما انلمست، فالرجوع ما بيضيّع شي منها
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
        }
    }

    private function backfillLines(): void
    {
        foreach ([
            'invoice_items' => ['invoices', 'invoice_id'],
            'invoice_return_items' => ['invoice_returns', 'invoice_return_id'],
        ] as $table => [$parent, $key]) {
            $rates = DB::table($parent)->pluck('exchange_rate', 'id');

            DB::table($table)->orderBy('id')->chunkById(500, function ($rows) use ($table, $key, $rates) {
                foreach ($rows as $row) {
                    $rate = (float) $rates[$row->{$key}];
                    DB::table($table)->where('id', $row->id)->update([
                        'real_unit_price_syp' => $this->oldRound((float) $row->real_unit_price_usd * $rate),
                        'adjusted_unit_price_syp' => $this->oldRound((float) $row->adjusted_unit_price_usd * $rate),
                    ]);
                }
            });
        }

        $rates = DB::table('purchase_invoices')->pluck('exchange_rate', 'id');
        DB::table('purchase_invoice_items')->whereNotNull('unit_cost_usd')->orderBy('id')->chunkById(500, function ($rows) use ($rates) {
            foreach ($rows as $row) {
                DB::table('purchase_invoice_items')->where('id', $row->id)->update([
                    'unit_cost_syp' => $this->oldRound((float) $row->unit_cost_usd * (float) $rates[$row->purchase_invoice_id]),
                ]);
            }
        });
    }

    private function backfillPayments(): void
    {
        $allocationsCount = DB::table('payment_allocations')->selectRaw('payment_id, COUNT(*) AS c')->groupBy('payment_id')->pluck('c', 'payment_id');

        DB::table('payments')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                DB::table('payments')->where('id', $row->id)->update([
                    'amount_syp' => $row->currency === 'syp'
                        ? round((float) $row->amount, 2)
                        : round((float) $row->amount_usd * (float) $row->exchange_rate, 2),
                ]);
            }
        });

        DB::table('invoices')->orderBy('id')->chunkById(200, function ($invoices) use ($allocationsCount) {
            $allocations = DB::table('payment_allocations')
                ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
                ->whereIn('payment_allocations.invoice_id', $invoices->pluck('id'))
                ->orderBy('payment_allocations.id')
                ->get([
                    'payment_allocations.id', 'payment_allocations.payment_id', 'payment_allocations.invoice_id',
                    'payment_allocations.amount_usd', 'payments.currency', 'payments.amount',
                    'payments.amount_usd AS payment_usd', 'payments.voided_at',
                ])->groupBy('invoice_id');

            foreach ($invoices as $invoice) {
                $totalUsd = (float) $invoice->adjusted_total_usd;
                $totalSyp = (float) $invoice->adjusted_total_syp;
                $rate = $totalUsd > 0 && $totalSyp > 0 ? $totalSyp / $totalUsd : (float) $invoice->exchange_rate;

                $sum = 0.0;
                $last = null;

                foreach ($allocations[$invoice->id] ?? [] as $a) {
                    // دفعة بالليرة كلها على هالفاتورة => المبلغ يلي اندفع بالضبط
                    $exact = $a->currency === 'syp'
                        && (int) ($allocationsCount[$a->payment_id] ?? 0) === 1
                        && abs((float) $a->payment_usd - (float) $a->amount_usd) < 0.0001;
                    $syp = $exact ? round((float) $a->amount, 2) : round((float) $a->amount_usd * $rate, 2);

                    DB::table('payment_allocations')->where('id', $a->id)->update(['amount_syp' => $syp]);

                    if ($a->voided_at === null) {
                        $sum = round($sum + $syp, 2);
                        $last = [$a->id, $syp];
                    }
                }

                // المدفوعة بالكامل: فرق تحويل الدولار القديم بينحط على آخر دفعة
                if ($invoice->payment_status === 'paid' && $last !== null && $sum !== $totalSyp) {
                    DB::table('payment_allocations')->where('id', $last[0])->update([
                        'amount_syp' => round($last[1] + $totalSyp - $sum, 2),
                    ]);
                    $sum = $totalSyp;
                }

                DB::table('invoices')->where('id', $invoice->id)->update([
                    'paid_syp' => $sum,
                    'returned_syp' => round((float) $invoice->returned_usd * (float) $invoice->exchange_rate, 2),
                ]);
            }
        });
    }

    private function backfillReturns(): void
    {
        DB::table('invoice_returns')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                $syp = fn ($usd) => round((float) $usd * (float) $row->exchange_rate, 2);

                DB::table('invoice_returns')->where('id', $row->id)->update([
                    'total_syp' => $syp($row->total_usd),
                    'credit_applied_syp' => $syp($row->credit_applied_usd),
                    'store_credit_syp' => $syp($row->store_credit_usd),
                    'refund_syp' => $row->refund_currency === 'syp' ? round((float) $row->refund_amount, 2) : $syp($row->refund_usd),
                ]);
            }
        });
    }

    /** قاعدة التقريب القديمة (النص بالضبط كان يضل نص) */
    private function oldRound(float $amount): float
    {
        $unit = (float) config('pricing.syp_rounding_unit', 10);

        if ($unit <= 0) {
            return round($amount, 2);
        }

        $units = $amount / $unit;

        return abs($units - floor($units) - 0.5) < 0.000001
            ? round((floor($units) + 0.5) * $unit, 2)
            : round(round($units) * $unit, 2);
    }
};

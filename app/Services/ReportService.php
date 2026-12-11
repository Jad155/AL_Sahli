<?php

namespace App\Services;

use App\Contracts\Repositories\ReportRepositoryInterface;
use App\Models\Invoice;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ReportService
{
    public function __construct(
        private readonly ReportRepositoryInterface $reports,
        private readonly ExchangeRateService $rates,
        private readonly CurrencyConverter $converter,
    ) {}

    public function dashboard(CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'exchange_rate' => $this->exchangeRate(),
            'today' => $this->summarize($this->reports->salesTotals(now()->startOfDay(), now()->endOfDay())),
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ] + $this->summarize($this->reports->salesTotals($from, $to)),
            'returns' => $this->returnsSummary($from, $to),
            'inventory' => $this->inventory(),
            'top_products' => [
                'by_profit' => $this->topProducts($from, $to, 5, 'profit'),
                'by_quantity' => $this->topProducts($from, $to, 5, 'quantity'),
            ],
            'low_stock' => $this->reports->lowStockProducts(10),
        ];
    }

    public function series(CarbonInterface $from, CarbonInterface $to, string $groupBy): array
    {
        return array_map(
            fn (array $row) => ['period' => $row['period']] + $this->summarize($row),
            $this->reports->salesSeries($from, $to, $groupBy)
        );
    }

    public function topProducts(CarbonInterface $from, CarbonInterface $to, int $limit, string $sortBy): array
    {
        return array_map(
            fn (array $row) => ['product_id' => $row['product_id'], 'product_name' => $row['product_name']] + $this->summarize($row),
            $this->reports->topProducts($from, $to, $limit, $sortBy)
        );
    }

    public function sellers(CarbonInterface $from, CarbonInterface $to): array
    {
        return array_map(
            fn (array $row) => ['seller_id' => $row['seller_id'], 'seller_name' => $row['seller_name']] + $this->summarize($row),
            $this->reports->sellers($from, $to)
        );
    }

    public function customers(CarbonInterface $from, CarbonInterface $to, int $limit): array
    {
        return array_map(
            fn (array $row) => ['customer_id' => $row['customer_id'] ?? null, 'customer_name' => $row['customer_name']] + $this->summarize($row),
            $this->reports->topCustomers($from, $to, $limit)
        );
    }

    /** الفواتير التي زدتَ فيها على السعر الحقيقي، مرتبة بحجم الزيادة */
    public function adjustments(CarbonInterface $from, CarbonInterface $to, int $perPage): LengthAwarePaginator
    {
        return $this->reports->adjustments($from, $to, $perPage)->through(fn (Invoice $i) => [
            'id' => $i->id,
            'invoice_number' => $i->invoice_number,
            'customer' => $i->customer?->name,
            'seller' => $i->seller?->name,
            'finalized_at' => $i->finalized_at?->toIso8601String(),
            'real_total' => $this->money((float) $i->real_total_usd, (float) $i->real_total_syp),
            'adjusted_total' => $this->money((float) $i->adjusted_total_usd, (float) $i->adjusted_total_syp),
            'gain' => $this->money((float) $i->gain_usd, $this->converter->usdToSyp($i->gain_usd, (float) $i->exchange_rate)),
        ]);
    }

    /**
     * الديون (للسوبر أدمن): كل فاتورة عليها دين أو دفعة جزئية
     * مع اسم الزبون و"دفع 100 من 200".
     */
    public function debts(array $filters, int $perPage): array
    {
        $s = $this->reports->debtSummary($filters);

        return [
            'summary' => [
                'invoices_count' => $s['invoices_count'],
                'debtors_count' => $s['debtors_count'],
                'unpaid_count' => $s['unpaid_count'],
                'partial_count' => $s['partial_count'],
                'total' => $this->money($s['total_usd'], $s['total_syp']),
                'paid' => $this->money($s['paid_usd'], $s['paid_syp']),
                'remaining' => $this->money($s['remaining_usd'], $s['remaining_syp']),
                'summary' => sprintf(
                    'مدفوع %s من %s $ (%s من %s ل.س)',
                    $this->num($s['paid_usd']), $this->num($s['total_usd']),
                    $this->num($s['paid_syp']), $this->num($s['total_syp'])
                ),
            ],
            'invoices' => $this->paginated(
                $this->reports->debtInvoices($filters, $perPage)->through(fn (Invoice $i) => $this->debtRow($i))
            ),
        ];
    }

    /** نفس شكل باقي القوائم: items + pagination */
    private function paginated(LengthAwarePaginator $page): array
    {
        return [
            'items' => $page->items(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
        ];
    }

    /** الزباين المديونين: مجموع فواتيرهم المفتوحة وقديش دافعين منها */
    public function debtors(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->reports->debtors($filters, $perPage)->through(fn ($r) => [
            'customer' => [
                'id' => (int) $r->customer_id,
                'name' => $r->customer_name,
                'shop_name' => $r->shop_name,
                'phone' => $r->phone,
            ],
            'open_invoices' => (int) $r->open_invoices,
            'unpaid_invoices' => (int) $r->unpaid_invoices,
            'partial_invoices' => (int) $r->partial_invoices,
            'total' => $this->money((float) $r->total_usd, (float) $r->total_syp),
            'paid' => $this->money((float) $r->paid_usd, (float) $r->paid_syp),
            'remaining' => $this->money((float) $r->remaining_usd, (float) $r->remaining_syp),
            'summary' => sprintf(
                'دافع %s من %s $ (%s من %s ل.س)',
                $this->num((float) $r->paid_usd), $this->num((float) $r->total_usd),
                $this->num((float) $r->paid_syp), $this->num((float) $r->total_syp)
            ),
            'oldest_invoice_at' => $r->oldest_invoice_at,
        ]);
    }

    private function debtRow(Invoice $i): array
    {
        $total = (float) $i->adjusted_total_usd;
        $paid = (float) $i->paid_usd;
        $totalSyp = (float) $i->adjusted_total_syp;
        $paidSyp = min($totalSyp, round($paid * $i->sypRate(), 2));

        return [
            'invoice_id' => $i->id,
            'invoice_number' => $i->invoice_number,
            'customer' => $i->customer ? [
                'id' => $i->customer->id,
                'name' => $i->customer->name,
                'shop_name' => $i->customer->shop_name,
                'phone' => $i->customer->phone,
            ] : null,
            'seller' => $i->seller ? ['id' => $i->seller->id, 'name' => $i->seller->name] : null,
            // unpaid = دين كامل (ما دفع شي)، partial = دافع دفعة
            'payment_status' => $i->payment_status->value,
            'payment_status_label' => $i->payment_status->value === 'partial' ? 'دفعة جزئية' : 'دين (ما دفع شي)',
            'total' => $this->money($total, $totalSyp),
            'paid' => $this->money($paid, $paidSyp),
            'remaining' => $this->money(max(0.0, $total - $paid), max(0.0, $totalSyp - $paidSyp)),
            'summary' => sprintf(
                'دفع %s من %s $ (%s من %s ل.س)',
                $this->num($paid), $this->num($total), $this->num($paidSyp), $this->num($totalSyp)
            ),
            'due_date' => $i->due_date?->toDateString(),
            'is_overdue' => $i->due_date !== null && $i->due_date->lt(today()),
            'finalized_at' => $i->finalized_at?->toIso8601String(),
        ];
    }

    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    public function inventory(): array
    {
        $i = $this->reports->inventory();
        $now = fn (float $usd) => $this->money($usd, $this->converter->usdToSyp($usd));

        return [
            'products_total' => $i['total'],
            'products_active' => $i['active'],
            'low_stock_count' => $i['low_stock'],
            'out_of_stock_count' => $i['out_of_stock'],
            'stock_value' => [
                'at_cost' => $now($i['value_cost_usd']),
                'at_pharmacist_price' => $now($i['value_pharmacist_usd']),
                'at_public_price' => $now($i['value_public_usd']),
            ],
        ];
    }

    private function returnsSummary(CarbonInterface $from, CarbonInterface $to): array
    {
        $r = $this->reports->returnsTotals($from, $to);

        return [
            'returns_count' => $r['returns_count'],
            'value' => $this->money($r['total_usd'], $r['total_syp']),
            'refunded' => $this->money($r['refund_usd'], $r['refund_syp']),
            'store_credit' => $this->money($r['store_credit_usd'], $r['store_credit_syp']),
            'debt_reduced' => $this->money($r['credit_applied_usd'], $r['credit_applied_syp']),
        ];
    }

    private function exchangeRate(): array
    {
        $latest = $this->rates->history(1)->first();

        
        return [
            'usd_to_syp' => $this->rates->currentRate(),
            'set_at' => $latest?->created_at->toIso8601String(),
            'set_by' => $latest?->setBy?->name,
        ];
    }

    private function summarize(array $r): array
    {
        $totalProfitUsd = $r['adjusted_usd'] - $r['cost_usd'];

        return [
            'invoices_count' => $r['invoices_count'],
            'units_sold' => $r['units'],
            'revenue' => $this->money($r['adjusted_usd'], $r['adjusted_syp']),
            'list_revenue' => $this->money($r['real_usd'], $r['real_syp']),
            'cost' => $this->money($r['cost_usd'], $r['cost_syp']),
            'profit' => [
                'from_list_prices' => $this->money($r['real_usd'] - $r['cost_usd'], $r['real_syp'] - $r['cost_syp']),
                'from_price_adjustments' => $this->money($r['adjusted_usd'] - $r['real_usd'], $r['adjusted_syp'] - $r['real_syp']),
                'total' => $this->money($totalProfitUsd, $r['adjusted_syp'] - $r['cost_syp']),
            ],
            'margin_percent' => $r['adjusted_usd'] > 0 ? round($totalProfitUsd / $r['adjusted_usd'] * 100, 2) : null,
        ];
    }

    private function money(float $usd, float $syp): array
    {
        return ['usd' => round($usd, 2), 'syp' => round($syp, 2)];
    }
}
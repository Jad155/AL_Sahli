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
            'real_total' => $this->money((float) $i->real_total_usd, $this->converter->usdToAed($i->real_total_usd, (float) $i->exchange_rate)),
            'adjusted_total' => $this->money((float) $i->adjusted_total_usd, $this->converter->usdToAed($i->adjusted_total_usd, (float) $i->exchange_rate)),
            'gain' => $this->money((float) $i->gain_usd, $this->converter->usdToAed($i->gain_usd, (float) $i->exchange_rate)),
        ]);
    }

    public function inventory(): array
    {
        $i = $this->reports->inventory();
        $now = fn (float $usd) => $this->money($usd, $this->converter->usdToAed($usd));

        return [
            'products_total' => $i['total'],
            'products_active' => $i['active'],
            'low_stock_count' => $i['low_stock'],
            'out_of_stock_count' => $i['out_of_stock'],
            'stock_value' => [
                'at_cost' => $now($i['value_cost_usd']),
                'at_wholesale' => $now($i['value_wholesale_usd']),
                'at_retail' => $now($i['value_retail_usd']),
            ],
        ];
    }

    private function returnsSummary(CarbonInterface $from, CarbonInterface $to): array
    {
        $r = $this->reports->returnsTotals($from, $to);

        return [
            'returns_count' => $r['returns_count'],
            'value' => $this->money($r['total_usd'], $r['total_aed']),
            'refunded' => $this->money($r['refund_usd'], $r['refund_aed']),
            'store_credit' => $this->money($r['store_credit_usd'], $r['store_credit_aed']),
            'debt_reduced' => $this->money($r['credit_applied_usd'], $r['credit_applied_aed']),
        ];
    }

    private function exchangeRate(): array
    {
        $latest = $this->rates->history(1)->first();

        
        return [
            'usd_to_aed' => $this->rates->currentRate(),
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
            'revenue' => $this->money($r['adjusted_usd'], $r['adjusted_aed']),
            'list_revenue' => $this->money($r['real_usd'], $r['real_aed']),
            'cost' => $this->money($r['cost_usd'], $r['cost_aed']),
            'profit' => [
                'from_list_prices' => $this->money($r['real_usd'] - $r['cost_usd'], $r['real_aed'] - $r['cost_aed']),
                'from_price_adjustments' => $this->money($r['adjusted_usd'] - $r['real_usd'], $r['adjusted_aed'] - $r['real_aed']),
                'total' => $this->money($totalProfitUsd, $r['adjusted_aed'] - $r['cost_aed']),
            ],
            'margin_percent' => $r['adjusted_usd'] > 0 ? round($totalProfitUsd / $r['adjusted_usd'] * 100, 2) : null,
        ];
    }

    private function money(float $usd, float $aed): array
    {
        return ['usd' => round($usd, 2), 'aed' => round($aed, 2)];
    }
}
<?php

namespace App\Services;

use App\Support\ApiResponse;
use App\Support\BusinessTime;
use App\Support\MoneyRounding;
use App\Support\MoneyText;
use App\Support\UsdAmount;
use App\Contracts\Repositories\ReportRepositoryInterface;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ReportService
{
    public function __construct(
        private readonly ReportRepositoryInterface $reports,
        private readonly ExchangeRateService $rates,
        private readonly CurrencyConverter $converter,
        private readonly CategoryFilter $categories,
    ) {}

    public function dashboard(CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'exchange_rate' => $this->exchangeRate(),
            'today' => $this->summarize($this->reports->salesTotals(BusinessTime::startOfDay(), BusinessTime::endOfDay())),
            'period' => [
                'from' => BusinessTime::date($from),
                'to' => BusinessTime::date($to),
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
        $rows = $this->reports->sellers($from, $to);
        $total = array_sum(array_column($rows, 'adjusted_usd'));

        return array_map(
            fn (array $row) => [
                'seller_id' => $row['seller_id'],
                'seller_name' => $row['seller_name'],
                // حصته من كل المبيعات بالفترة
                'sales_share_percent' => $total > 0 ? round($row['adjusted_usd'] / $total * 100, 2) : null,
            ] + $this->summarize($row),
            $rows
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
            'gain' => $this->money((float) $i->gain_usd, (float) $i->gain_syp),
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
                'summary' => MoneyText::paidOf($s['paid_usd'], $s['total_usd'], $s['paid_syp'], $s['total_syp']),
            ],
            'invoices' => $this->paginated(
                $this->reports->debtInvoices($filters, $perPage)->through(fn (Invoice $i) => $this->debtRow($i))
            ),
        ];
    }

    /** نفس شكل باقي القوائم: items + pagination */
    private function paginated(LengthAwarePaginator $page): array
    {
        return ApiResponse::page($page);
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
            'summary' => MoneyText::paidOf((float) $r->paid_usd, (float) $r->total_usd, (float) $r->paid_syp, (float) $r->total_syp),
            'oldest_invoice_at' => $r->oldest_invoice_at,
        ]);
    }

    /** الجامد: موجود بالمخزون وما انباع من $days يوم (أو ما انباع أبداً ومضاف من قبلها) */
    public function stagnantProducts(int $days, array $filters, int $perPage): LengthAwarePaginator
    {
        $page = $this->reports->stagnantProducts(now()->subDays($days), $this->categories->resolve($filters), $perPage);

        return $page->through(function (Product $p) {
            $last = $p->last_sold_at ? Carbon::parse($p->last_sold_at) : null;
            $value = (float) MoneyRounding::times((float) $p->cost_price_usd, $p->stock_quantity);

            return [
                'product_id' => $p->id,
                'name' => $p->name,
                'product_code' => $p->product_code,
                'category_key' => $p->mainCategoryKey(),
                'stock_quantity' => $p->stock_quantity,
                'stock_value' => $this->money($value, MoneyRounding::unitSyp($value, $this->converter->rate())), // بالتكلفة
                'cost_missing' => $p->cost_price_usd === null,
                'last_sold_at' => $last?->toIso8601String(),
                'days_without_sale' => (int) ($last ?? $p->created_at)->diffInDays(now()),
            ];
        });
    }

    public function debtAging(array $filters, int $perPage): array
    {
        ['total' => $total, 'customers' => $customers] = $this->reports->debtAging($filters, $perPage);
        $labels = ['0_30' => 'حتى 30 يوماً', '31_60' => 'من 31 إلى 60 يوماً', '61_90' => 'من 61 إلى 90 يوماً', 'over_90' => 'أكثر من 90 يوماً'];
        $debt = fn (object $row, string $bucket) => $this->money((float) $row->{"usd_{$bucket}"}, (float) $row->{"syp_{$bucket}"});

        return [
            'as_of' => BusinessTime::today(),
            'invoices_count' => (int) $total->invoices_count,
            'total' => $this->money((float) $total->total_usd, (float) $total->total_syp),
            'buckets' => array_map(fn (string $bucket) => [
                'bucket' => $bucket,
                'label' => $labels[$bucket],
                'invoices_count' => (int) $total->{"count_{$bucket}"},
                'debt' => $debt($total, $bucket),
                // حصته من كل الديون (بالدولار)
                'share_percent' => (float) $total->total_usd > 0
                    ? round((float) $total->{"usd_{$bucket}"} / (float) $total->total_usd * 100, 2)
                    : 0.0,
            ], array_keys($labels)),
            'customers' => $this->paginated($customers->through(fn (object $row) => [
                'customer' => ['id' => (int) $row->customer_id, 'name' => $row->name, 'shop_name' => $row->shop_name, 'phone' => $row->phone],
                'invoices_count' => (int) $row->invoices_count,
                'total' => $this->money((float) $row->total_usd, (float) $row->total_syp),
                'oldest_invoice_at' => Carbon::parse($row->oldest_invoice_at)->toIso8601String(),
            ] + array_map(fn (string $bucket) => $debt($row, $bucket), array_combine(array_keys($labels), array_keys($labels))))),
        ];
    }

    public function priceEdits(CarbonInterface $from, CarbonInterface $to): array
    {
        return array_map(fn (object $r) => [
            'seller_id' => (int) $r->seller_id,
            'seller_name' => $r->seller_name,
            'invoices_count' => (int) $r->invoices_count,
            'edited_lines' => (int) $r->edited_lines,
            'increased_lines' => (int) $r->increased_lines,
            'decreased_lines' => (int) $r->decreased_lines,
            'increase' => $this->money((float) $r->increase_usd, (float) $r->increase_syp),
            'decrease' => $this->money((float) $r->decrease_usd, (float) $r->decrease_syp),
            'net' => $this->money((float) $r->increase_usd + (float) $r->decrease_usd, (float) $r->increase_syp + (float) $r->decrease_syp),
        ], $this->reports->priceEdits($from, $to));
    }

    public function margin(CarbonInterface $from, CarbonInterface $to): array
    {
        $excluded = $this->reports->salesWithoutCost($from, $to);

        return [
            'from' => BusinessTime::date($from),
            'to' => BusinessTime::date($to),
            // بس المبيعات يلي تكلفتها معروفة، والباقي بـ excluded_without_cost
            'total' => $this->summarize($this->reports->salesTotals($from, $to, knownCostOnly: true)),
            'by_category' => array_map($this->categoryRow(...), $this->reports->categoryTotals($from, $to, knownCostOnly: true)),
            'excluded_without_cost' => [
                'products_count' => $excluded['products_count'],
                'units_sold' => $excluded['units'],
                'revenue' => $this->money($excluded['adjusted_usd'], $excluded['adjusted_syp']),
            ],
        ];
    }

    /** كل المبيعات حسب الفئة الرئيسية */
    public function categories(CarbonInterface $from, CarbonInterface $to): array
    {
        return array_map($this->categoryRow(...), $this->reports->categoryTotals($from, $to));
    }

    private function categoryRow(array $row): array
    {
        return [
            'category_id' => $row['category_id'],
            'category_key' => $row['category_key'],
            'category_name' => $row['category_name'],
        ] + $this->summarize($row);
    }

    /** مبيعات يوم واحد بدون تكلفة ولا ربح: الأدمن بيشوف كل البياعين، والوركر مبيعاته بس */
    public function dailySales(CarbonInterface $dayStart, User $viewer): array
    {
        $all = $viewer->role->canViewAllInvoices();
        $rows = $this->reports->sellers($dayStart, $dayStart->copy()->addDay()->subSecond(), $all ? null : $viewer->id);
        usort($rows, fn (array $a, array $b) => $b['adjusted_usd'] <=> $a['adjusted_usd']);

        $sales = fn (array $rows) => [
            'invoices_count' => array_sum(array_column($rows, 'invoices_count')),
            'units_sold' => array_sum(array_column($rows, 'units')),
            'revenue' => $this->money(
                MoneyRounding::plus(0, ...array_column($rows, 'adjusted_usd')),
                MoneyRounding::plus(0, ...array_column($rows, 'adjusted_syp')),
            ),
        ];

        return [
            'date' => BusinessTime::date($dayStart),
            'scope' => $all ? 'all' : 'own',
            'total' => $sales($rows),
            'sellers' => array_map(
                fn (array $row) => ['seller_id' => $row['seller_id'], 'seller_name' => $row['seller_name']] + $sales([$row]),
                $rows
            ),
        ];
    }

    private function debtRow(Invoice $i): array
    {
        ['usd' => $total, 'syp' => $totalSyp] = (array) $i->total();
        ['usd' => $paid, 'syp' => $paidSyp] = (array) $i->paid();
        $due = $i->due();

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
            // unpaid = دين، partial = مدفوعة جزئياً
            'payment_status' => $i->payment_status->value,
            'payment_status_label' => $i->payment_status->label(),
            'total' => $this->money($total, $totalSyp),
            'paid' => $this->money($paid, $paidSyp),
            'remaining' => $this->money($due->usd, $due->syp),
            'summary' => MoneyText::paidOf($paid, $total, $paidSyp, $totalSyp),
            'due_date' => $i->due_date?->toDateString(),
            'is_overdue' => $i->due_date !== null && $i->due_date->toDateString() < BusinessTime::today(),
            'finalized_at' => $i->finalized_at?->toIso8601String(),
        ];
    }

    public function inventory(): array
    {
        $rate = $this->converter->rate();
        $i = $this->reports->inventory($rate);
        $now = fn (float $usd) => $this->money($usd, MoneyRounding::unitSyp($usd, $rate));

        return [
            'products_total' => $i['total'],
            'products_active' => $i['active'],
            'low_stock_count' => $i['low_stock'],
            'out_of_stock_count' => $i['out_of_stock'],
            'products_without_cost' => $i['without_cost'], // مو محسوبين بـ at_cost
            'stock_value' => [
                'at_cost' => $now($i['value_cost_usd']),
                'at_first_price' => $now($i['value_first_usd']),
                'at_second_price' => $now($i['value_second_usd']),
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
        $current = $this->rates->currentRate();
        $before = $this->rates->rateAt(now()->subDays(30));

        return [
            'usd_to_syp' => $current,
            // الفرق عن السعر يلي كان ماشي قبل 30 يوم (موجب = الدولار غلي). null = ما كان في سعر وقتها
            'change_30d' => $before === null ? null : round($current - $before, 2),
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
            'units_without_cost' => $r['units_without_cost'], // تكلفتهم مو معروفة ومحسوبة صفر بالربح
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
        return ['usd' => UsdAmount::of($usd), 'syp' => round($syp, 2)];
    }
}
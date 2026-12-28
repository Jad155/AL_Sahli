<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\ReportRepositoryInterface;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Product;
use App\Support\BusinessTime;
use App\Support\MoneyRounding;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * التقارير تُبنى على "سطور" موحّدة: سطور البيع (موجبة بتاريخ إنهاء الفاتورة)
 * وسطور المرتجع (سالبة بتاريخ المرتجع). المرتجع التالف (restocked=0) يعكس الإيراد ولا يعكس التكلفة.
 * qty = الكمية بوحدة السطر، والسعر والتكلفة المحفوظين هنن للوحدة نفسها. عدد القطع = qty × factor.
 * المبالغ بالليرة السورية تُحسب بسعر صرف كل فاتورة وقت إنشائها.
 */
class EloquentReportRepository implements ReportRepositoryInterface
{
    private const PROFIT_SQL = '(COALESCE(SUM(l.qty * l.adjusted_price), 0) - COALESCE(SUM(l.cost_qty * l.cost_price), 0))';

    private const INTS = ['invoices_count', 'units', 'units_without_cost'];

    private const FLOATS = ['adjusted_usd', 'real_usd', 'cost_usd', 'adjusted_syp', 'real_syp', 'cost_syp'];

    public function salesTotals(CarbonInterface $from, CarbonInterface $to, bool $knownCostOnly = false): array
    {
        return $this->cast(
            $this->linesQuery($from, $to)
                ->when($knownCostOnly, fn (Builder $q) => $q->whereNotNull('l.cost_price'))
                ->selectRaw($this->aggregates())->first()
        );
    }

    public function salesWithoutCost(CarbonInterface $from, CarbonInterface $to): array
    {
        $row = $this->linesQuery($from, $to)->whereNull('l.cost_price')
            ->selectRaw('COUNT(DISTINCT l.product_id) AS products_count, '.$this->aggregates())->first();

        return ['products_count' => (int) $row->products_count] + $this->cast($row);
    }

    public function salesSeries(CarbonInterface $from, CarbonInterface $to, string $groupBy): array
    {
        // التجميع اليومي بقاعدة البيانات، والأسبوع/الشهر هون (نفس النتيجة على أي قاعدة بيانات)
        $period = fn (string $day) => match ($groupBy) {
            'month' => substr($day, 0, 7),
            'week' => Carbon::parse($day)->startOfWeek(CarbonInterface::SATURDAY)->toDateString(),
            default => $day,
        };

        return $this->linesQuery($from, $to)
            ->selectRaw(BusinessTime::sqlDate('l.event_at', DB::getDriverName()).' AS period, '.$this->aggregates())
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->groupBy(fn ($row) => $period($row->period))
            ->map(fn (Collection $rows, string $period) => ['period' => $period] + $this->sum($rows))
            ->values()
            ->all();
    }

    public function topProducts(CarbonInterface $from, CarbonInterface $to, int $limit, string $sortBy): array
    {
        $order = match ($sortBy) {
            'quantity' => 'units',
            'revenue' => 'adjusted_usd',
            // التعبير كامل بدل الاسم المستعار: MariaDB (XAMPP) ما بتقبل alias لدالة تجميع داخل عملية حسابية
            default => self::PROFIT_SQL,
        };

        return $this->linesQuery($from, $to)
            ->selectRaw('l.product_id, MAX(l.product_name) AS product_name, '.$this->aggregates())
            ->groupBy('l.product_id')
            ->orderByRaw("{$order} DESC")
            ->limit($limit)
            ->get()
            ->map(fn ($row) => $this->cast($row))
            ->all();
    }

    public function sellers(CarbonInterface $from, CarbonInterface $to, ?int $sellerId = null): array
    {
        return $this->linesQuery($from, $to)
            ->join('users', 'users.id', '=', 'l.seller_id')
            ->when($sellerId !== null, fn (Builder $q) => $q->where('l.seller_id', $sellerId))
            ->selectRaw('l.seller_id, users.name AS seller_name, '.$this->aggregates())
            ->groupBy('l.seller_id', 'users.name')
            ->orderByRaw(self::PROFIT_SQL.' DESC')
            ->get()
            ->map(fn ($row) => $this->cast($row))
            ->all();
    }

    public function topCustomers(CarbonInterface $from, CarbonInterface $to, int $limit): array
    {
        return $this->linesQuery($from, $to)
            ->leftJoin('customers', 'customers.id', '=', 'l.customer_id')
            ->selectRaw("l.customer_id, COALESCE(customers.name, 'زبون عابر') AS customer_name, ".$this->aggregates())
            ->groupBy('l.customer_id', 'customers.name')
            ->orderByRaw('adjusted_usd DESC')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => $this->cast($row))
            ->all();
    }

    public function adjustments(CarbonInterface $from, CarbonInterface $to, int $perPage): LengthAwarePaginator
    {
        return Invoice::query()
            ->with(['customer:id,name', 'seller:id,name'])
            ->where('status', InvoiceStatus::Final->value)
            ->whereBetween('finalized_at', [$from, $to])
            ->whereColumn('adjusted_total_usd', '!=', 'real_total_usd')
            ->selectRaw('invoices.*, (adjusted_total_usd - real_total_usd) AS gain_usd, (adjusted_total_syp - real_total_syp) AS gain_syp')
            ->orderByRaw('(adjusted_total_usd - real_total_usd) DESC')
            ->paginate($perPage);
    }

    public function returnsTotals(CarbonInterface $from, CarbonInterface $to): array
    {
        $r = DB::table('invoice_returns')
            ->whereBetween('returned_at', [$from, $to])
            ->selectRaw('
                COUNT(*) AS returns_count,
                COALESCE(SUM(total_usd), 0) AS total_usd,
                COALESCE(SUM(total_syp), 0) AS total_syp,
                COALESCE(SUM(refund_usd), 0) AS refund_usd,
                COALESCE(SUM(refund_syp), 0) AS refund_syp,
                COALESCE(SUM(store_credit_usd), 0) AS store_credit_usd,
                COALESCE(SUM(store_credit_syp), 0) AS store_credit_syp,
                COALESCE(SUM(credit_applied_usd), 0) AS credit_applied_usd,
                COALESCE(SUM(credit_applied_syp), 0) AS credit_applied_syp
            ')
            ->first();

        return [
            'returns_count' => (int) $r->returns_count,
            'total_usd' => (float) $r->total_usd,
            'total_syp' => (float) $r->total_syp,
            'refund_usd' => (float) $r->refund_usd,
            'refund_syp' => (float) $r->refund_syp,
            'store_credit_usd' => (float) $r->store_credit_usd,
            'store_credit_syp' => (float) $r->store_credit_syp,
            'credit_applied_usd' => (float) $r->credit_applied_usd,
            'credit_applied_syp' => (float) $r->credit_applied_syp,
        ];
    }

    public function inventory(float $rate): array
    {
        $value = fn (string $tier) => "COALESCE(SUM(stock_quantity * CASE WHEN price_currency = 'syp' THEN {$tier}_price_syp / ? ELSE {$tier}_price_usd END), 0) AS value_{$tier}_usd";
        $row = Product::query()->selectRaw(
            'COUNT(*) AS total,
             COALESCE(SUM(is_active), 0) AS active,
             COALESCE(SUM(stock_quantity <= min_stock_alert), 0) AS low_stock,
             COALESCE(SUM(stock_quantity <= 0), 0) AS out_of_stock,
             COUNT(CASE WHEN cost_price_usd IS NULL THEN 1 END) AS without_cost,
             COALESCE(SUM(stock_quantity * cost_price_usd), 0) AS value_cost_usd,
             '.$value('first').', '.$value('second'),
            [$rate, $rate],
        )->first();

        return [
            'total' => (int) $row->total,
            'active' => (int) $row->active,
            'low_stock' => (int) $row->low_stock,
            'out_of_stock' => (int) $row->out_of_stock,
            'without_cost' => (int) $row->without_cost,
            'value_cost_usd' => (float) $row->value_cost_usd,
            'value_first_usd' => (float) $row->value_first_usd,
            'value_second_usd' => (float) $row->value_second_usd,
        ];
    }

    public function lowStockProducts(int $limit): array
    {
        return Product::query()
            ->whereColumn('stock_quantity', '<=', 'min_stock_alert')
            ->orderBy('stock_quantity')
            ->limit($limit)
            ->get(['id', 'name', 'barcode', 'stock_quantity', 'min_stock_alert'])
            ->toArray();
    }

    public function debtInvoices(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = $this->debtQuery($filters)->with(['customer:id,name,shop_name,phone', 'seller:id,name']);

        match ($filters['sort'] ?? 'remaining') {
            'oldest' => $query->orderBy('finalized_at'),
            'newest' => $query->orderByDesc('finalized_at'),
            default => $query->orderByRaw('(adjusted_total_usd - paid_usd) DESC'),
        };

        return $query->paginate($perPage);
    }

    public function debtSummary(array $filters): array
    {
        $r = $this->debtQuery($filters)->toBase()->selectRaw("
            COUNT(*) AS invoices_count,
            COUNT(DISTINCT customer_id) AS debtors_count,
            COUNT(CASE WHEN payment_status = 'unpaid' THEN 1 END) AS unpaid_count,
            COUNT(CASE WHEN payment_status = 'partial' THEN 1 END) AS partial_count,
            COALESCE(SUM(adjusted_total_usd), 0) AS total_usd,
            COALESCE(SUM(adjusted_total_syp), 0) AS total_syp,
            COALESCE(SUM(paid_usd), 0) AS paid_usd,
            COALESCE(SUM(paid_syp), 0) AS paid_syp
        ")->first();

        return [
            'invoices_count' => (int) $r->invoices_count,
            'debtors_count' => (int) $r->debtors_count,
            'unpaid_count' => (int) $r->unpaid_count,
            'partial_count' => (int) $r->partial_count,
            'total_usd' => round((float) $r->total_usd, 4),
            'total_syp' => round((float) $r->total_syp, 2),
            'paid_usd' => round((float) $r->paid_usd, 4),
            'paid_syp' => round((float) $r->paid_syp, 2),
            'remaining_usd' => round((float) $r->total_usd - (float) $r->paid_usd, 4),
            'remaining_syp' => round((float) $r->total_syp - (float) $r->paid_syp, 2),
        ];
    }

    public function debtors(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = $this->debtQuery($filters)
            ->toBase()
            ->join('customers', 'customers.id', '=', 'invoices.customer_id')
            ->groupBy('invoices.customer_id', 'customers.name', 'customers.shop_name', 'customers.phone')
            ->selectRaw("
                invoices.customer_id,
                customers.name AS customer_name,
                customers.shop_name,
                customers.phone,
                COUNT(*) AS open_invoices,
                COUNT(CASE WHEN invoices.payment_status = 'unpaid' THEN 1 END) AS unpaid_invoices,
                COUNT(CASE WHEN invoices.payment_status = 'partial' THEN 1 END) AS partial_invoices,
                SUM(invoices.adjusted_total_usd) AS total_usd,
                SUM(invoices.adjusted_total_syp) AS total_syp,
                SUM(invoices.paid_usd) AS paid_usd,
                SUM(invoices.paid_syp) AS paid_syp,
                SUM(invoices.adjusted_total_usd - invoices.paid_usd) AS remaining_usd,
                SUM(invoices.adjusted_total_syp - invoices.paid_syp) AS remaining_syp,
                MIN(invoices.finalized_at) AS oldest_invoice_at
            ");

        ($filters['sort'] ?? 'remaining') === 'oldest'
            ? $query->orderBy('oldest_invoice_at')
            : $query->orderByDesc('remaining_usd');

        return $query->paginate($perPage);
    }

    public function stagnantProducts(CarbonInterface $before, array $filters, int $perPage): LengthAwarePaginator
    {
        $lastSale = DB::table('invoice_items')
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.status', InvoiceStatus::Final->value)
            ->whereNull('invoices.deleted_at')
            ->groupBy('invoice_items.product_id')
            ->selectRaw('invoice_items.product_id, MAX(invoices.finalized_at) AS last_sold_at');

        return Product::query()
            ->with('category.parent')
            ->leftJoinSub($lastSale, 'sold', 'sold.product_id', '=', 'products.id')
            ->select('products.*', 'sold.last_sold_at')
            ->where('products.is_active', true)
            ->where('products.stock_quantity', '>', 0)
            ->whereRaw('COALESCE(sold.last_sold_at, products.created_at) < ?', [$before->toDateTimeString()])
            ->when($filters['category_ids'] ?? null, fn ($q, $ids) => $q->whereIn('products.category_id', $ids))
            ->orderByRaw('products.stock_quantity * products.cost_price_usd DESC')
            ->orderBy('products.id')
            ->paginate($perPage);
    }

    public function debtAging(array $filters, int $perPage): array
    {
        $bounds = array_map(fn (int $days) => BusinessTime::startOfDay()->subDays($days)->toDateTimeString(), [30, 60, 90]);
        $due = ['usd' => 'invoices.adjusted_total_usd - invoices.paid_usd', 'syp' => 'invoices.adjusted_total_syp - invoices.paid_syp'];
        $buckets = [
            '0_30' => ['invoices.finalized_at >= ?', [$bounds[0]]],
            '31_60' => ['invoices.finalized_at < ? AND invoices.finalized_at >= ?', [$bounds[0], $bounds[1]]],
            '61_90' => ['invoices.finalized_at < ? AND invoices.finalized_at >= ?', [$bounds[1], $bounds[2]]],
            'over_90' => ['invoices.finalized_at < ?', [$bounds[2]]],
        ];

        $sql = ["COUNT(*) AS invoices_count, SUM({$due['usd']}) AS total_usd, SUM({$due['syp']}) AS total_syp"];
        $bindings = [];
        foreach ($buckets as $name => [$when, $values]) {
            $sql[] = "COUNT(CASE WHEN {$when} THEN 1 END) AS count_{$name}";
            array_push($bindings, ...$values);
            foreach ($due as $currency => $amount) {
                $sql[] = "COALESCE(SUM(CASE WHEN {$when} THEN {$amount} ELSE 0 END), 0) AS {$currency}_{$name}";
                array_push($bindings, ...$values);
            }
        }
        $sql = implode(', ', $sql);

        return [
            'total' => $this->debtQuery($filters)->toBase()->selectRaw($sql, $bindings)->first(),
            'customers' => $this->debtQuery($filters)->toBase()
                ->join('customers', 'customers.id', '=', 'invoices.customer_id')
                ->groupBy('invoices.customer_id', 'customers.name', 'customers.shop_name', 'customers.phone')
                ->selectRaw('invoices.customer_id, customers.name, customers.shop_name, customers.phone, MIN(invoices.finalized_at) AS oldest_invoice_at')
                ->selectRaw($sql, $bindings)
                ->orderByDesc('total_usd')
                ->orderBy('invoices.customer_id')
                ->paginate($perPage),
        ];
    }

    public function priceEdits(CarbonInterface $from, CarbonInterface $to): array
    {
        $gain = fn (string $currency, string $sign) => $currency === 'usd'
            ? "COALESCE(SUM(CASE WHEN i.adjusted_unit_price_usd {$sign} i.real_unit_price_usd THEN i.quantity * (i.adjusted_unit_price_usd - i.real_unit_price_usd) ELSE 0 END), 0)"
            : "COALESCE(SUM(CASE WHEN i.adjusted_unit_price_usd {$sign} i.real_unit_price_usd THEN i.quantity * (i.adjusted_unit_price_syp - i.real_unit_price_syp) ELSE 0 END), 0)";

        return DB::table('invoice_items AS i')
            ->join('invoices', 'invoices.id', '=', 'i.invoice_id')
            ->join('users', 'users.id', '=', 'invoices.seller_id')
            ->where('invoices.status', InvoiceStatus::Final->value)
            ->whereNull('invoices.deleted_at')
            ->whereBetween('invoices.finalized_at', [$from, $to])
            ->whereColumn('i.adjusted_unit_price_usd', '!=', 'i.real_unit_price_usd')
            ->groupBy('invoices.seller_id', 'users.name')
            ->selectRaw("
                invoices.seller_id, users.name AS seller_name,
                COUNT(DISTINCT invoices.id) AS invoices_count,
                COUNT(*) AS edited_lines,
                COUNT(CASE WHEN i.adjusted_unit_price_usd > i.real_unit_price_usd THEN 1 END) AS increased_lines,
                COUNT(CASE WHEN i.adjusted_unit_price_usd < i.real_unit_price_usd THEN 1 END) AS decreased_lines,
                {$gain('usd', '>')} AS increase_usd, {$gain('syp', '>')} AS increase_syp,
                {$gain('usd', '<')} AS decrease_usd, {$gain('syp', '<')} AS decrease_syp
            ")
            ->orderByDesc('edited_lines')
            ->orderBy('invoices.seller_id')
            ->get()
            ->all();
    }

    public function categoryTotals(CarbonInterface $from, CarbonInterface $to, bool $knownCostOnly = false): array
    {
        return $this->linesQuery($from, $to)
            ->when($knownCostOnly, fn (Builder $q) => $q->whereNotNull('l.cost_price'))
            ->leftJoin('products', 'products.id', '=', 'l.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('categories AS main', 'main.id', '=', DB::raw('COALESCE(categories.parent_id, categories.id)'))
            ->groupBy('main.id', 'main.key', 'main.name')
            ->selectRaw('main.id AS category_id, main.key AS category_key, main.name AS category_name, '.$this->aggregates())
            ->orderByRaw(self::PROFIT_SQL.' DESC')
            ->get()
            ->map(fn ($row) => $this->cast($row))
            ->all();
    }

    /** الفواتير النهائية يلي عليها دين كامل أو دفعة جزئية */
    private function debtQuery(array $filters): \Illuminate\Database\Eloquent\Builder
    {
        return Invoice::query()
            ->where('invoices.status', InvoiceStatus::Final->value)
            ->whereNotNull('invoices.customer_id')
            ->whereIn('invoices.payment_status', ($filters['status'] ?? null) ? [$filters['status']] : ['unpaid', 'partial'])
            ->when($filters['customer_id'] ?? null, fn ($q, $v) => $q->where('invoices.customer_id', $v))
            ->when($filters['seller_id'] ?? null, fn ($q, $v) => $q->where('invoices.seller_id', $v))
            ->tap(fn ($q) => BusinessTime::filter($q, 'invoices.finalized_at', $filters))
            ->when($filters['customer_name'] ?? null, fn ($q, $term) => $q->whereHas(
                'customer',
                fn ($c) => $c->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('shop_name', 'like', "%{$term}%"))
            ))
            ->when($filters['overdue'] ?? false, fn ($q) => $q
                ->whereNotNull('invoices.due_date')
                ->whereDate('invoices.due_date', '<', BusinessTime::today()));
    }

    /** السطور الموحّدة (بيع + مرتجع) ضمن الفترة، باسم مستعار l */
    private function linesQuery(CarbonInterface $from, CarbonInterface $to): Builder
    {
        $sales = DB::table('invoice_items')
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.status', InvoiceStatus::Final->value)
            ->whereNull('invoices.deleted_at')
            ->selectRaw("
                'sale' AS kind,
                invoices.id AS invoice_id,
                invoices.customer_id AS customer_id,
                invoices.seller_id AS seller_id,
                invoice_items.product_id AS product_id,
                invoice_items.product_name AS product_name,
                invoice_items.quantity AS qty,
                invoice_items.unit_factor AS factor,
                invoice_items.quantity AS cost_qty,
                invoice_items.adjusted_unit_price_usd AS adjusted_price,
                invoice_items.real_unit_price_usd AS real_price,
                invoice_items.adjusted_unit_price_syp AS adjusted_price_syp,
                invoice_items.real_unit_price_syp AS real_price_syp,
                invoice_items.cost_price_usd AS cost_price,
                invoices.exchange_rate AS rate,
                invoices.finalized_at AS event_at
            ");

        $returns = DB::table('invoice_return_items')
            ->join('invoice_returns', 'invoice_returns.id', '=', 'invoice_return_items.invoice_return_id')
            ->join('invoices', 'invoices.id', '=', 'invoice_returns.invoice_id')
            // مرتجعات الفواتير المستبدلة ما بتنحسب: الفاتورة الجديدة فيها الكميات الصافية
            ->where('invoices.status', InvoiceStatus::Final->value)
            ->whereNull('invoices.deleted_at')
            ->selectRaw("
                'return' AS kind,
                invoices.id AS invoice_id,
                invoices.customer_id AS customer_id,
                invoices.seller_id AS seller_id,
                invoice_return_items.product_id AS product_id,
                invoice_return_items.product_name AS product_name,
                -invoice_return_items.quantity AS qty,
                invoice_return_items.unit_factor AS factor,
                CASE WHEN invoice_return_items.restocked = 1 THEN -invoice_return_items.quantity ELSE 0 END AS cost_qty,
                invoice_return_items.adjusted_unit_price_usd AS adjusted_price,
                invoice_return_items.real_unit_price_usd AS real_price,
                invoice_return_items.adjusted_unit_price_syp AS adjusted_price_syp,
                invoice_return_items.real_unit_price_syp AS real_price_syp,
                invoice_return_items.cost_price_usd AS cost_price,
                invoices.exchange_rate AS rate,
                invoice_returns.returned_at AS event_at
            ");

        return DB::query()
            ->fromSub($sales->unionAll($returns), 'l')
            ->whereBetween('l.event_at', [$from, $to]);
    }

    private function aggregates(): string
    {
        return "COUNT(DISTINCT CASE WHEN l.kind = 'sale' THEN l.invoice_id END) AS invoices_count,
            COALESCE(SUM(l.qty * l.factor), 0) AS units,
            COALESCE(SUM(CASE WHEN l.cost_price IS NULL THEN l.qty * l.factor ELSE 0 END), 0) AS units_without_cost,
            COALESCE(SUM(l.qty * l.adjusted_price), 0) AS adjusted_usd,
            COALESCE(SUM(l.qty * l.real_price), 0) AS real_usd,
            COALESCE(SUM(l.cost_qty * l.cost_price), 0) AS cost_usd,
            COALESCE(SUM(l.qty * l.adjusted_price_syp), 0) AS adjusted_syp,
            COALESCE(SUM(l.qty * l.real_price_syp), 0) AS real_syp,
            COALESCE(SUM(l.cost_qty * l.cost_price * l.rate), 0) AS cost_syp";
    }

    /** جمع أكتر من سطر قبل التقريب */
    private function sum(Collection $rows): array
    {
        return $this->cast((object) array_map(
            fn (string $key) => $rows->sum($key),
            array_combine([...self::INTS, ...self::FLOATS], [...self::INTS, ...self::FLOATS]),
        ));
    }

    private function cast(?object $row): array
    {
        $data = (array) $row;

        foreach (self::INTS as $key) {
            $data[$key] = (int) ($data[$key] ?? 0);
        }
        foreach (self::FLOATS as $key) {
            $data[$key] = (float) ($data[$key] ?? 0);
        }
        // التكلفة محفوظة بالدولار بس، فقيمتها بالليرة بتتقرب متل باقي المبالغ
        $data['cost_syp'] = MoneyRounding::syp($data['cost_syp']);
        foreach (['product_id', 'seller_id', 'customer_id', 'category_id'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = (int) $data[$key];
            }
        }

        return $data;
    }
}

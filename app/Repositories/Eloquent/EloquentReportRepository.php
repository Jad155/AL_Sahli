<?php

namespace App\Repositories\Eloquent;

use App\Contracts\Repositories\ReportRepositoryInterface;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Product;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * التقارير تُبنى على "سطور" موحّدة: سطور البيع (موجبة بتاريخ إنهاء الفاتورة)
 * وسطور المرتجع (سالبة بتاريخ المرتجع). المرتجع التالف (restocked=0) يعكس الإيراد ولا يعكس التكلفة.
 * المبالغ بالليرة السورية تُحسب بسعر صرف كل فاتورة وقت إنشائها.
 */
class EloquentReportRepository implements ReportRepositoryInterface
{
    private const PROFIT_SQL = '(COALESCE(SUM(l.qty * l.adjusted_price), 0) - COALESCE(SUM(l.cost_qty * l.cost_price), 0))';

    private const INTS = ['invoices_count', 'units'];

    private const FLOATS = ['adjusted_usd', 'real_usd', 'cost_usd', 'adjusted_syp', 'real_syp', 'cost_syp'];

    public function salesTotals(CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->cast(
            $this->linesQuery($from, $to)->selectRaw($this->aggregates())->first()
        );
    }

    public function salesSeries(CarbonInterface $from, CarbonInterface $to, string $groupBy): array
    {
        $period = $groupBy === 'month'
            ? "DATE_FORMAT(l.event_at, '%Y-%m')"
            : 'DATE(l.event_at)';

        return $this->linesQuery($from, $to)
            ->selectRaw("{$period} AS period, ".$this->aggregates())
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->map(fn ($row) => $this->cast($row))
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

    public function sellers(CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->linesQuery($from, $to)
            ->join('users', 'users.id', '=', 'l.seller_id')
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
            ->selectRaw('invoices.*, (adjusted_total_usd - real_total_usd) AS gain_usd')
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
                COALESCE(SUM(total_usd * exchange_rate), 0) AS total_syp,
                COALESCE(SUM(refund_usd), 0) AS refund_usd,
                COALESCE(SUM(refund_usd * exchange_rate), 0) AS refund_syp,
                COALESCE(SUM(store_credit_usd), 0) AS store_credit_usd,
                COALESCE(SUM(store_credit_usd * exchange_rate), 0) AS store_credit_syp,
                COALESCE(SUM(credit_applied_usd), 0) AS credit_applied_usd,
                COALESCE(SUM(credit_applied_usd * exchange_rate), 0) AS credit_applied_syp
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

    public function inventory(): array
    {
        $row = Product::query()->selectRaw(
            'COUNT(*) AS total,
             COALESCE(SUM(is_active), 0) AS active,
             COALESCE(SUM(stock_quantity <= min_stock_alert), 0) AS low_stock,
             COALESCE(SUM(stock_quantity <= 0), 0) AS out_of_stock,
             COALESCE(SUM(stock_quantity * cost_price_usd), 0) AS value_cost_usd,
             COALESCE(SUM(stock_quantity * pharmacist_price_usd), 0) AS value_pharmacist_usd,
             COALESCE(SUM(stock_quantity * public_price_usd), 0) AS value_public_usd'
        )->first();

        return [
            'total' => (int) $row->total,
            'active' => (int) $row->active,
            'low_stock' => (int) $row->low_stock,
            'out_of_stock' => (int) $row->out_of_stock,
            'value_cost_usd' => (float) $row->value_cost_usd,
            'value_pharmacist_usd' => (float) $row->value_pharmacist_usd,
            'value_public_usd' => (float) $row->value_public_usd,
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
            COALESCE(SUM(LEAST(adjusted_total_syp, paid_usd * adjusted_total_syp / NULLIF(adjusted_total_usd, 0))), 0) AS paid_syp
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
                SUM(LEAST(invoices.adjusted_total_syp, invoices.paid_usd * invoices.adjusted_total_syp / NULLIF(invoices.adjusted_total_usd, 0))) AS paid_syp,
                SUM(invoices.adjusted_total_usd - invoices.paid_usd) AS remaining_usd,
                SUM(invoices.adjusted_total_syp - LEAST(invoices.adjusted_total_syp, invoices.paid_usd * invoices.adjusted_total_syp / NULLIF(invoices.adjusted_total_usd, 0))) AS remaining_syp,
                MIN(invoices.finalized_at) AS oldest_invoice_at
            ");

        ($filters['sort'] ?? 'remaining') === 'oldest'
            ? $query->orderBy('oldest_invoice_at')
            : $query->orderByDesc('remaining_usd');

        return $query->paginate($perPage);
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
            ->when($filters['customer_name'] ?? null, fn ($q, $term) => $q->whereHas(
                'customer',
                fn ($c) => $c->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('shop_name', 'like', "%{$term}%"))
            ))
            ->when($filters['overdue'] ?? false, fn ($q) => $q
                ->whereNotNull('invoices.due_date')
                ->whereDate('invoices.due_date', '<', today()));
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
                invoice_items.quantity AS cost_qty,
                invoice_items.adjusted_unit_price_usd AS adjusted_price,
                invoice_items.real_unit_price_usd AS real_price,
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
                CASE WHEN invoice_return_items.restocked = 1 THEN -invoice_return_items.quantity ELSE 0 END AS cost_qty,
                invoice_return_items.adjusted_unit_price_usd AS adjusted_price,
                invoice_return_items.real_unit_price_usd AS real_price,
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
            COALESCE(SUM(l.qty), 0) AS units,
            COALESCE(SUM(l.qty * l.adjusted_price), 0) AS adjusted_usd,
            COALESCE(SUM(l.qty * l.real_price), 0) AS real_usd,
            COALESCE(SUM(l.cost_qty * l.cost_price), 0) AS cost_usd,
            COALESCE(SUM(l.qty * l.adjusted_price * l.rate), 0) AS adjusted_syp,
            COALESCE(SUM(l.qty * l.real_price * l.rate), 0) AS real_syp,
            COALESCE(SUM(l.cost_qty * l.cost_price * l.rate), 0) AS cost_syp";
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
        foreach (['product_id', 'seller_id', 'customer_id'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = (int) $data[$key];
            }
        }

        return $data;
    }
}

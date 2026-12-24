<?php

namespace App\Contracts\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ReportRepositoryInterface
{
    public function salesTotals(CarbonInterface $from, CarbonInterface $to, bool $knownCostOnly = false): array;

    public function salesSeries(CarbonInterface $from, CarbonInterface $to, string $groupBy): array;

    public function topProducts(CarbonInterface $from, CarbonInterface $to, int $limit, string $sortBy): array;

    public function sellers(CarbonInterface $from, CarbonInterface $to, ?int $sellerId = null): array;

    public function topCustomers(CarbonInterface $from, CarbonInterface $to, int $limit): array;

    public function adjustments(CarbonInterface $from, CarbonInterface $to, int $perPage): LengthAwarePaginator;

    public function returnsTotals(CarbonInterface $from, CarbonInterface $to): array;

    /** $rate لتحويل أسعار المنتجات المسعّرة بالليرة */
    public function inventory(float $rate): array;

    /** فلاتر الديون: status (unpaid|partial), customer_id, customer_name, seller_id, overdue, sort */
    public function debtInvoices(array $filters, int $perPage): LengthAwarePaginator;

    public function debtSummary(array $filters): array;

    public function debtors(array $filters, int $perPage): LengthAwarePaginator;

    /** منتجات فعّالة إلها مخزون وما انباعت من $before */
    public function stagnantProducts(CarbonInterface $before, array $filters, int $perPage): LengthAwarePaginator;

    /** مجاميع الديون لكل فترة عمر + نفس الشي لكل زبون: ['total' => row, 'customers' => page] */
    public function debtAging(array $filters, int $perPage): array;

    public function priceEdits(CarbonInterface $from, CarbonInterface $to): array;

    /** مجاميع البيع لكل فئة رئيسية (category_id = null للمنتجات بدون فئة) */
    public function categoryTotals(CarbonInterface $from, CarbonInterface $to, bool $knownCostOnly = false): array;

    /** المبيعات يلي تكلفتها مو معروفة: products_count, units, adjusted_usd, adjusted_syp */
    public function salesWithoutCost(CarbonInterface $from, CarbonInterface $to): array;

    public function lowStockProducts(int $limit): array;
}
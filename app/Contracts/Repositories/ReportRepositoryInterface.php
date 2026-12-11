<?php

namespace App\Contracts\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ReportRepositoryInterface
{
    public function salesTotals(CarbonInterface $from, CarbonInterface $to): array;

    public function salesSeries(CarbonInterface $from, CarbonInterface $to, string $groupBy): array;

    public function topProducts(CarbonInterface $from, CarbonInterface $to, int $limit, string $sortBy): array;

    public function sellers(CarbonInterface $from, CarbonInterface $to): array;

    public function topCustomers(CarbonInterface $from, CarbonInterface $to, int $limit): array;

    public function adjustments(CarbonInterface $from, CarbonInterface $to, int $perPage): LengthAwarePaginator;

    public function returnsTotals(CarbonInterface $from, CarbonInterface $to): array;

    public function inventory(): array;

    /** فلاتر الديون: status (unpaid|partial), customer_id, customer_name, seller_id, overdue, sort */
    public function debtInvoices(array $filters, int $perPage): LengthAwarePaginator;

    public function debtSummary(array $filters): array;

    public function debtors(array $filters, int $perPage): LengthAwarePaginator;

    public function lowStockProducts(int $limit): array;
}
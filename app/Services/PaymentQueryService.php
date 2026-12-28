<?php

namespace App\Services;

use App\Support\Amount;
use App\Support\ApiResponse;
use App\Support\BusinessTime;
use App\Support\MoneyRounding;
use App\Support\UsdAmount;
use App\Contracts\Repositories\PaymentRepositoryInterface;
use App\Models\Customer;
use App\Models\Invoice;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class PaymentQueryService
{
    public function __construct(
        private readonly PaymentRepositoryInterface $payments,
        private readonly CurrencyConverter $converter,
    ) {}

    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->payments->paginate($filters, $perPage);
    }

    public function forCustomer(Customer $customer, int $perPage): LengthAwarePaginator
    {
        return $this->payments->paginateForCustomer($customer->id, $perPage);
    }

    public function collections(CarbonInterface $from, CarbonInterface $to): array
    {
        $c = $this->payments->collections($from, $to);
        $usd = fn (array $row) => array_replace($row, array_filter([
            'amount' => ($row['currency'] ?? null) === 'usd' ? UsdAmount::of($row['amount']) : null,
            'amount_usd' => UsdAmount::of($row['amount_usd']),
        ]));

        return array_map(fn (array $rows) => array_map($usd, $rows), $c);
    }

    public function customerAccount(Customer $customer): array
    {
        $a = $this->payments->customerAccount($customer->id);
        $creditSyp = MoneyRounding::unitSyp($a['credit_usd'], $this->converter->rate());

        return [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'shop_name' => $customer->shop_name,
                'price_tier' => $customer->price_tier->value,
                'phone' => $customer->phone,
            ],
            'invoiced' => $this->money($a['invoiced_usd'], $a['invoiced_syp']),
            'paid' => $this->money($a['paid_usd'], $a['paid_syp']),
            'outstanding_debt' => $this->money($a['debt_usd'], $a['debt_syp']),
            'overdue_debt' => $this->money($a['overdue_usd'], $a['overdue_syp']),
            'credit' => $this->money($a['credit_usd'], $creditSyp),
            'net_balance' => $this->money($a['debt_usd'] - $a['credit_usd'], $a['debt_syp'] - $creditSyp),
            'open_invoices_count' => $a['open_invoices'],
            'open_invoices' => $this->payments->openInvoices($customer->id)
                ->map(fn (Invoice $i) => $this->openInvoice($i))
                ->all(),
        ];
    }

    public function debts(array $filters, string $sort, int $perPage): array
    {
        $s = $this->payments->debtSummary($filters);

        return [
            'summary' => [
                'debtors_count' => $s['debtors'],
                'open_invoices' => $s['open_invoices'],
                'overdue_invoices' => $s['overdue_invoices'],
                'total_debt' => $this->money($s['debt_usd'], $s['debt_syp']),
                'overdue_debt' => $this->money($s['overdue_usd'], $s['overdue_syp']),
            ],
            'debtors' => ApiResponse::page($this->payments->debtors($filters, $sort, $perPage)->through(fn ($r) => [
                'customer_id' => (int) $r->customer_id,
                'customer_name' => $r->customer_name,
                'customer_phone' => $r->customer_phone,
                'open_invoices' => (int) $r->open_invoices,
                'debt' => $this->money((float) $r->debt_usd, (float) $r->debt_syp),
                'overdue_usd' => UsdAmount::of($r->overdue_usd),
                'oldest_invoice_at' => $r->oldest_invoice_at,
            ])),
        ];
    }

    private function openInvoice(Invoice $invoice): array
    {
        $money = fn (Amount $a) => $this->money($a->usd, $a->syp);

        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'finalized_at' => $invoice->finalized_at?->toIso8601String(),
            'due_date' => $invoice->due_date?->toDateString(),
            'is_overdue' => $invoice->due_date !== null && $invoice->due_date->toDateString() < BusinessTime::today(),
            'payment_status' => $invoice->payment_status->value,
            'payment_status_label' => $invoice->payment_status->label(),
            'total' => $money($invoice->total()),
            'paid' => $money($invoice->paid()),
            'due' => $money($invoice->due()),
        ];
    }

    private function money(float $usd, float $syp): array
    {
        return ['usd' => UsdAmount::of($usd), 'syp' => round($syp, 2)];
    }
}
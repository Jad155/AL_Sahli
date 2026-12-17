<?php

namespace App\Services;

use App\Support\ApiResponse;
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
        return $this->payments->collections($from, $to);
    }

    public function customerAccount(Customer $customer): array
    {
        $a = $this->payments->customerAccount($customer->id);
        $creditSyp = $this->converter->usdToSyp($a['credit_usd']);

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

    public function debts(string $sort, int $perPage): array
    {
        $s = $this->payments->debtSummary();

        return [
            'summary' => [
                'debtors_count' => $s['debtors'],
                'open_invoices' => $s['open_invoices'],
                'overdue_invoices' => $s['overdue_invoices'],
                'total_debt' => $this->money($s['debt_usd'], $s['debt_syp']),
                'overdue_debt' => $this->money($s['overdue_usd'], $s['overdue_syp']),
            ],
            'debtors' => ApiResponse::page($this->payments->debtors($sort, $perPage)->through(fn ($r) => [
                'customer_id' => (int) $r->customer_id,
                'customer_name' => $r->customer_name,
                'customer_phone' => $r->customer_phone,
                'open_invoices' => (int) $r->open_invoices,
                'debt' => $this->money((float) $r->debt_usd, (float) $r->debt_syp),
                'overdue_usd' => round((float) $r->overdue_usd, 2),
                'oldest_invoice_at' => $r->oldest_invoice_at,
            ])),
        ];
    }

    private function openInvoice(Invoice $invoice): array
    {
        $rate = $invoice->sypRate(); // سعر الفاتورة الفعلي (مجموع الليرة المقرّب)
        $total = (float) $invoice->adjusted_total_usd;
        $paid = (float) $invoice->paid_usd;
        $due = max(0.0, $total - $paid);

        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'finalized_at' => $invoice->finalized_at?->toIso8601String(),
            'due_date' => $invoice->due_date?->toDateString(),
            'is_overdue' => $invoice->due_date !== null && $invoice->due_date->lt(today()),
            'payment_status' => $invoice->payment_status->value,
            'total' => $this->money($total, $total * $rate),
            'paid' => $this->money($paid, $paid * $rate),
            'due' => $this->money($due, $due * $rate),
        ];
    }

    private function money(float $usd, float $syp): array
    {
        return ['usd' => round($usd, 2), 'syp' => round($syp, 2)];
    }
}
<?php

namespace Tests\Feature\Api;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Carbon;

/** يوم الشغل بتوقيت دمشق (UTC+3)، والأوقات محفوظة ومبعوتة UTC */
class BusinessTimeTest extends ApiTestCase
{
    /** بيعة الساعة 00:30 يوم 15 كانون الثاني بدمشق = 21:30 يوم 14 بـ UTC */
    private function saleAtHalfPastMidnight(): Invoice
    {
        Payment::query()->delete();
        Invoice::query()->delete();
        $this->travelTo(Carbon::parse('2027-01-15 00:30', 'Asia/Damascus'));

        return $this->debtInvoice([['product_id' => $this->testProduct()->id, 'quantity' => 2]]);
    }

    public function test_a_sale_at_half_past_midnight_belongs_to_the_new_day_in_every_report(): void
    {
        $invoice = $this->saleAtHalfPastMidnight();
        $this->assertSame('2027-01-14 21:30:00', $invoice->getRawOriginal('finalized_at')); // محفوظ UTC
        $this->getJson("/api/v1/invoices/{$invoice->id}")->assertJsonPath('data.finalized_at', '2027-01-14T21:30:00+00:00');

        $get = fn (string $path) => $this->getJson("/api/v1/{$path}")->assertOk();

        $get('reports/daily-sales')->assertJsonPath('data.date', '2027-01-15')->assertJsonPath('data.total.units_sold', 2);
        $get('reports/daily-sales?date=2027-01-15')->assertJsonPath('data.total.units_sold', 2);
        $get('reports/daily-sales?date=2027-01-14')->assertJsonPath('data.total.units_sold', 0);

        $get('reports/dashboard')->assertJsonPath('data.today.units_sold', 2)->assertJsonPath('data.period.to', '2027-01-15');
        $get('reports/dashboard?from=2027-01-14&to=2027-01-14')->assertJsonPath('data.period.units_sold', 0);
        $get('reports/dashboard?from=2027-01-15&to=2027-01-15')->assertJsonPath('data.period.units_sold', 2);

        $get('reports/sales-series?from=2027-01-10&to=2027-01-15')->assertJsonPath('data.0.period', '2027-01-15')->assertJsonCount(1, 'data');
        $get('reports/debt-aging')->assertJsonPath('data.as_of', '2027-01-15');

        $get('invoices?date_from=2027-01-15&date_to=2027-01-15')->assertJsonPath('data.pagination.total', 1);
        $get('invoices?date_from=2027-01-14&date_to=2027-01-14')->assertJsonPath('data.pagination.total', 0);
    }

    public function test_the_last_second_of_the_day_is_included_and_the_next_one_is_not(): void
    {
        $invoice = $this->saleAtHalfPastMidnight();

        foreach (['2027-01-15 23:59:59' => 2, '2027-01-16 00:00:00' => 0] as $time => $units) {
            Invoice::whereKey($invoice->id)->update(['finalized_at' => Carbon::parse($time, 'Asia/Damascus')->utc()]);
            $this->getJson('/api/v1/reports/daily-sales?date=2027-01-15')->assertJsonPath('data.total.units_sold', $units);
        }
    }

    public function test_payments_are_grouped_by_the_business_day(): void
    {
        $invoice = $this->saleAtHalfPastMidnight();
        $this->postJson("/api/v1/invoices/{$invoice->id}/payments", ['amount' => 5])->assertCreated();

        $this->getJson('/api/v1/payments?date_from=2027-01-15&date_to=2027-01-15')->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->getJson('/api/v1/payments?date_from=2027-01-14&date_to=2027-01-14')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->assertSame(['2027-01-15'], array_column($this->getJson('/api/v1/payments/summary')->assertOk()->json('data.by_day'), 'day'));
    }

    public function test_a_debt_due_yesterday_is_overdue_right_after_midnight(): void
    {
        $invoice = $this->saleAtHalfPastMidnight();
        $overdue = fn () => $this->getJson("/api/v1/invoices/{$invoice->id}")->json('data.payment.is_overdue');

        Invoice::whereKey($invoice->id)->update(['due_date' => '2027-01-15']);
        $this->assertFalse($overdue());
        $this->getJson('/api/v1/invoices?overdue=1')->assertJsonPath('data.pagination.total', 0);

        Invoice::whereKey($invoice->id)->update(['due_date' => '2027-01-14']);
        $this->assertTrue($overdue());
        $this->getJson('/api/v1/invoices?overdue=1')->assertJsonPath('data.pagination.total', 1);
    }

    public function test_today_in_damascus_is_accepted_as_a_purchase_date_and_yesterday_is_refused_as_a_due_date(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 00:30', 'Asia/Damascus'));
        $product = $this->testProduct();
        $this->actingAsUser($this->superAdmin())->postJson('/api/v1/purchases', [
            'purchased_at' => '2027-01-15', 'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 1]],
        ])->assertCreated();

        $sale = fn (string $due) => $this->postJson('/api/v1/invoices', [
            'customer_id' => $this->customer()->id, 'payment_mode' => 'debt', 'due_date' => $due,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);
        $this->assertEnvelope($sale('2027-01-14'), false, 422, 'validation_failed');
        $sale('2027-01-15')->assertCreated();
    }
}

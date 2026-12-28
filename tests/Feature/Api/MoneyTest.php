<?php

namespace Tests\Feature\Api;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Testing\TestResponse;

/** بنود المال: 5 (الدفع بالليرة بالضبط)، 12 (التقريب)، 13 (خانتين للدولار)، 14 (اسم الدفع الجزئي) */
class MoneyTest extends ApiTestCase
{
    private function pay(Invoice $invoice, float $amount, string $currency): TestResponse
    {
        return $this->actingAsUser($this->admin())
            ->postJson("/api/v1/invoices/{$invoice->id}/payments", ['amount' => $amount, 'currency' => $currency]);
    }

    private function invoice(int $id): TestResponse
    {
        return $this->getJson("/api/v1/invoices/{$id}")->assertOk();
    }

    // 12

    /** الليرة المحسوبة من سعر بالدولار بتتقرب لأقرب 10 (المنتج المسعّر بالليرة بـ ProductPricingTest) */
    public function test_syp_of_a_usd_price_rounds_half_up_and_line_is_rounded_unit_times_quantity(): void
    {
        $ids = [];
        foreach (['4.4333' => 670, '4.4267' => 660] as $usd => $expected) {
            $product = $this->actingAsUser($this->admin())->postJson('/api/v1/products', [
                'name' => "منتج {$usd}", 'cost_price' => 0.1, 'first_price' => $usd, 'second_price' => $usd,
                'price_currency' => 'usd', 'initial_stock' => 50,
            ])->assertCreated()->assertJsonPath('data.prices.first.syp', $expected);
            $ids[] = $product->json('data.id');
        }

        $this->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $ids[0], 'quantity' => 3], ['product_id' => $ids[1], 'quantity' => 2]],
            'payment_mode' => 'full', 'payment_currency' => 'syp',
        ])->assertCreated()
            ->assertJsonPath('data.items.0.adjusted_line_total.syp', 2010)
            ->assertJsonPath('data.items.1.adjusted_line_total.syp', 1320)
            ->assertJsonPath('data.totals.adjusted.syp', 3330)
            ->assertJsonPath('data.payment.paid.syp', 3330)
            ->assertJsonPath('data.payment.due.syp', 0);
    }

    public function test_return_refund_in_syp_equals_the_rounded_lines(): void
    {
        $product = $this->testProduct(['first_price_usd' => 4.4333]); // 670 ل.س
        $sale = $this->actingAsUser($this->admin())->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'payment_mode' => 'full', 'payment_currency' => 'syp',
        ])->assertCreated();

        $this->postJson("/api/v1/invoices/{$sale->json('data.id')}/returns", [
            'items' => [['invoice_item_id' => $sale->json('data.items.0.id'), 'quantity' => 2]],
            'settlement' => 'refund', 'refund_currency' => 'syp',
        ])->assertCreated()
            ->assertJsonPath('data.items.0.line_total.syp', 1340)
            ->assertJsonPath('data.total.syp', 1340)
            ->assertJsonPath('data.settlement.refund.amount', 1340);

        $this->invoice($sale->json('data.id'))->assertJsonPath('data.returns.returned.syp', 1340);
    }

    // 5

    public function test_finalize_in_syp_with_the_exact_total_is_fully_paid(): void
    {
        foreach ([1.05, 2.37, 4.4333, 7.91] as $usd) {
            $sale = $this->actingAsUser($this->worker())->postJson('/api/v1/invoices', [
                'items' => [['product_id' => $this->testProduct(['first_price_usd' => $usd])->id, 'quantity' => 7]],
                'payment_mode' => 'full', 'payment_currency' => 'syp',
            ])->assertCreated();

            $sale->assertJsonPath('data.payment.status', 'paid')
                ->assertJsonPath('data.payment.paid.syp', $sale->json('data.totals.adjusted.syp'))
                ->assertJsonPath('data.payment.due.syp', 0)
                ->assertJsonPath('data.payment.due.usd', 0.0);
            $this->assertSame(
                (float) $sale->json('data.totals.adjusted.syp'),
                (float) Payment::latest('id')->first()->amount,
            );
        }
    }

    public function test_debt_paid_in_syp_installments_keeps_every_amount_exact(): void
    {
        $invoice = $this->debtInvoice([['product_id' => $this->testProduct(['first_price_usd' => 23.99])->id, 'quantity' => 2]]);
        $total = (float) $invoice->adjusted_total_syp; // 7200
        $this->assertSame(7200.0, $total);

        $paid = 0;
        foreach ([1255, 505, 3333] as $amount) {
            $payment = $this->pay($invoice, $amount, 'syp')->assertCreated();
            $payment->assertJsonPath('data.value.syp', $amount);
            $paid += $amount;

            $this->invoice($invoice->id)
                ->assertJsonPath('data.payment.status', 'partial')
                ->assertJsonPath('data.payment.paid.syp', $paid)
                ->assertJsonPath('data.payment.due.syp', 7200 - $paid);
        }

        $this->assertEnvelope($this->pay($invoice, 7200 - $paid + 5, 'syp'), false, 422);
        $this->pay($invoice, 7200 - $paid, 'syp')->assertCreated();

        $this->invoice($invoice->id)
            ->assertJsonPath('data.payment.status', 'paid')
            ->assertJsonPath('data.payment.paid.syp', 7200)
            ->assertJsonPath('data.payment.paid.usd', 47.98)
            ->assertJsonPath('data.payment.due.syp', 0)
            ->assertJsonPath('data.payment.due.usd', 0.0);
    }

    public function test_usd_and_syp_installments_can_be_mixed(): void
    {
        $invoice = $this->debtInvoice([['product_id' => $this->testProduct(['first_price_usd' => 9.99])->id, 'quantity' => 3]]);
        // 29.97 $ = 4500 ل.س
        $this->pay($invoice, 10.01, 'usd')->assertCreated();
        $due = $this->invoice($invoice->id)->assertJsonPath('data.payment.due.usd', 19.96)->json('data.payment.due.syp');
        $this->assertSame(0, $due % 10);

        $this->pay($invoice, $due, 'syp')->assertCreated();
        $this->invoice($invoice->id)->assertJsonPath('data.payment.status', 'paid')->assertJsonPath('data.payment.due.usd', 0.0);
    }

    public function test_syp_paid_amount_stays_exact_after_the_final_invoice_is_edited(): void
    {
        $invoice = $this->debtInvoice([['product_id' => $this->testProduct(['first_price_usd' => 24])->id, 'quantity' => 2]]);
        $this->pay($invoice, 1255, 'syp')->assertCreated();

        $this->actingAsUser($this->superAdmin())->putJson("/api/v1/invoices/{$invoice->id}/prices", [
            'currency' => 'syp',
            'items' => [['id' => $invoice->items()->value('id'), 'adjusted_unit_price' => 3755]],
        ])->assertOk()
            ->assertJsonPath('data.totals.adjusted.syp', 7520)
            ->assertJsonPath('data.payment.paid.syp', 1255)
            ->assertJsonPath('data.payment.due.syp', 6265);
    }

    public function test_syp_payment_on_account_settles_old_invoices_exactly(): void
    {
        $product = $this->testProduct(['first_price_usd' => 3.33]); // 500 ل.س
        $a = $this->debtInvoice([['product_id' => $product->id, 'quantity' => 1]]);
        $b = Invoice::findOrFail($this->postJson('/api/v1/invoices', [
            'customer_id' => $a->customer_id, 'payment_mode' => 'debt',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ])->json('data.id'));

        $this->actingAsUser($this->admin())
            ->postJson("/api/v1/customers/{$a->customer_id}/payments", ['amount' => 705, 'currency' => 'syp'])
            ->assertCreated();

        $this->invoice($a->id)->assertJsonPath('data.payment.status', 'paid')->assertJsonPath('data.payment.paid.syp', 500);
        $this->invoice($b->id)->assertJsonPath('data.payment.paid.syp', 205)->assertJsonPath('data.payment.due.syp', 795);
    }

    public function test_reissued_invoice_after_a_return_keeps_the_syp_payment_exact(): void
    {
        $sale = $this->actingAsUser($this->admin())->postJson('/api/v1/invoices', [
            'items' => [
                ['product_id' => $this->testProduct(['first_price_usd' => 4.4333])->id, 'quantity' => 3],
                ['product_id' => $this->testProduct(['first_price_usd' => 0.97])->id, 'quantity' => 5],
            ],
            'payment_mode' => 'full', 'payment_currency' => 'syp',
        ])->assertCreated()->assertJsonPath('data.totals.adjusted.syp', 2760); // 670×3 + 150×5

        $id = $sale->json('data.id');
        $this->postJson("/api/v1/invoices/{$id}/reissue", [
            'items' => [['invoice_item_id' => $sale->json('data.items.0.id'), 'quantity' => 1]],
            'settlement' => 'refund', 'refund_currency' => 'syp',
        ])->assertSuccessful()
            ->assertJsonPath('data.totals.adjusted.syp', 2090)
            ->assertJsonPath('data.payment.paid.syp', 2090)
            ->assertJsonPath('data.payment.status', 'paid');

        $this->getJson("/api/v1/invoices/{$id}/returns")->assertJsonPath('data.0.settlement.refund.amount', 670);
    }

    public function test_new_exchange_rate_reprices_draft_lines_from_the_product_price(): void
    {
        $product = $this->testProduct(['first_price_usd' => 4.4333]);
        $draft = $this->actingAsUser($this->admin())->postJson('/api/v1/invoices/draft', [])->json('data.id');
        $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $product->id, 'quantity' => 2])
            ->assertJsonPath('data.totals.adjusted.syp', 1340);

        foreach ([300 => 2660, 150 => 1340] as $rate => $total) {
            $this->postJson('/api/v1/exchange-rates', ['usd_to_syp' => $rate])->assertSuccessful();
            $this->invoice($draft)->assertJsonPath('data.totals.adjusted.syp', $total);
        }
    }

    // 13

    public function test_usd_is_always_serialized_with_two_decimals(): void
    {
        $product = $this->testProduct(['first_price_usd' => 1.8, 'second_price_usd' => 4.4333, 'cost_price_usd' => 1]);
        $invoice = $this->debtInvoice([['product_id' => $product->id, 'quantity' => 1]]);
        $this->pay($invoice, 0.5, 'usd')->assertCreated();

        $this->assertStringContainsString(
            '"first":{"usd":1.80,"syp":270}',
            $this->actingAsUser($this->admin())->getJson("/api/v1/products/{$product->id}")->getContent(),
        );

        $this->actingAsUser($this->superAdmin());
        $from = now()->subYear()->toDateString();
        $to = \App\Support\BusinessTime::today();

        foreach ([
            "/api/v1/products/{$product->id}", "/api/v1/products/search?q=".urlencode('منتج'), '/api/v1/products',
            "/api/v1/invoices/{$invoice->id}", '/api/v1/invoices', '/api/v1/payments', '/api/v1/purchases',
            "/api/v1/payments/summary?from={$from}&to={$to}",
            "/api/v1/reports/dashboard?from={$from}&to={$to}", '/api/v1/reports/sellers', '/api/v1/reports/top-products',
        ] as $uri) {
            $json = $this->getJson($uri)->assertOk()->getContent();
            preg_match_all('/"(?:\w+_)?usd":(-?[\d.]+)/', $json, $m);
            foreach ($m[1] as $value) {
                $this->assertMatchesRegularExpression('/^-?\d+\.\d{2}$/', $value, "{$uri}: {$value}");
            }
            $this->assertStringNotContainsString("\u{F8F0}", $json);
        }

        $payments = $this->getJson('/api/v1/payments')->getContent();
        $this->assertStringContainsString('"currency":"usd","amount":0.50', $payments);
    }

    // 14

    public function test_partial_payment_has_the_agreed_label(): void
    {
        $invoice = $this->debtInvoice([['product_id' => $this->testProduct()->id, 'quantity' => 1]]);
        $this->invoice($invoice->id)->assertJsonPath('data.payment_status_label', 'دين');

        $this->pay($invoice, 4, 'usd')->assertCreated();
        $this->invoice($invoice->id)
            ->assertJsonPath('data.payment_status', 'partial')
            ->assertJsonPath('data.payment_status_label', 'مدفوعة جزئياً')
            ->assertJsonPath('data.payment.status_label', 'مدفوعة جزئياً');

        $this->pay($invoice, 6, 'usd')->assertCreated();
        $this->invoice($invoice->id)->assertJsonPath('data.payment_status_label', 'مدفوعة');
    }
}

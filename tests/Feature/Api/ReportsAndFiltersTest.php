<?php

namespace Tests\Feature\Api;

use App\Models\Invoice;

/** بند 20 (التقارير) وبند 21 (الفلاتر) */
class ReportsAndFiltersTest extends ApiTestCase
{
    private function wipe(): void
    {
        Invoice::query()->delete();
    }

    private function sale(array $lines, string $date, ?\App\Models\User $seller = null): Invoice
    {
        $invoice = $this->debtInvoice($lines, $seller);
        Invoice::whereKey($invoice->id)->update(['finalized_at' => $date, 'created_at' => $date]);

        return $invoice->refresh();
    }

    private function report(string $uri): \Illuminate\Testing\TestResponse
    {
        return $this->actingAsUser($this->superAdmin())->getJson("/api/v1/reports/{$uri}")->assertOk();
    }

    // 20

    public function test_reports_are_for_super_admin_only(): void
    {
        foreach (['stagnant-products', 'debt-aging', 'price-edits', 'margin'] as $uri) {
            $this->assertEnvelope($this->actingAsUser($this->admin())->getJson("/api/v1/reports/{$uri}"), false, 403, 'forbidden');
        }
    }

    public function test_stagnant_products(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        \App\Models\Product::query()->update(['stock_quantity' => 0]);
        $never = $this->testProduct(['cost_price_usd' => 2, 'stock_quantity' => 3]);
        $old = $this->testProduct();
        $fresh = $this->testProduct();
        $never->forceFill(['created_at' => '2026-01-01'])->save();
        $old->forceFill(['created_at' => '2026-01-01'])->save();
        $fresh->forceFill(['created_at' => '2026-01-01'])->save();
        $this->testProduct(); // جديد اليوم، ما بينحسب راكد
        $this->sale([['product_id' => $old->id, 'quantity' => 1]], '2026-10-01 10:00:00');
        $this->sale([['product_id' => $fresh->id, 'quantity' => 1]], '2026-12-15 10:00:00');

        $r = $this->report('stagnant-products?days=60');
        $this->assertPaginatedEnvelope($r);
        $this->assertEqualsCanonicalizing([$never->id, $old->id], array_column($r->json('data.items'), 'product_id'));
        $rows = collect($r->json('data.items'))->keyBy('product_id');
        $this->assertNull($rows[$never->id]['last_sold_at']);
        $this->assertSame(80, $rows[$old->id]['days_without_sale']);
        $this->assertEquals(['usd' => 6, 'syp' => 900], $rows[$never->id]['stock_value']);
    }

    public function test_debt_aging_buckets(): void
    {
        $this->wipe();
        $this->travelTo('2026-12-20 12:00:00');
        $p = $this->testProduct();
        $line = fn (int $q) => [['product_id' => $p->id, 'quantity' => $q]];
        $this->sale($line(1), '2026-12-10 10:00:00');
        $b = $this->sale($line(2), '2026-11-10 10:00:00');
        $this->sale($line(3), '2026-10-10 10:00:00');
        $this->sale($line(4), '2026-06-10 10:00:00');
        $this->postJson("/api/v1/invoices/{$b->id}/payments", ['amount' => 5])->assertCreated();

        $data = $this->report('debt-aging')->json('data');
        $this->assertEquals(
            ['0_30' => 10, '31_60' => 15, '61_90' => 30, 'over_90' => 40],
            collect($data['buckets'])->mapWithKeys(fn ($x) => [$x['bucket'] => $x['debt']['usd']])->all(),
        );
        $this->assertEquals(95, $data['total']['usd']);
        $this->assertEquals(40, $data['customers']['items'][0]['over_90']['usd']);
        $this->assertCount(4, $data['customers']['items']);
    }

    public function test_price_edits_and_sales_share_per_worker(): void
    {
        $this->wipe();
        $p = $this->testProduct();
        $this->debtInvoice([['product_id' => $p->id, 'quantity' => 2, 'adjusted_unit_price' => 12]], $this->worker()); // +4
        $this->debtInvoice([['product_id' => $p->id, 'quantity' => 1, 'adjusted_unit_price' => 9]], $this->worker());  // -1
        $this->debtInvoice([['product_id' => $p->id, 'quantity' => 6, 'adjusted_unit_price' => 11.1667]], $this->admin());
        $this->debtInvoice([['product_id' => $p->id, 'quantity' => 1]], $this->superAdmin());

        $rows = collect($this->report('price-edits')->json('data'))->keyBy('seller_id');
        $w = $rows[$this->worker()->id];
        $this->assertSame([2, 1, 1], [$w['edited_lines'], $w['increased_lines'], $w['decreased_lines']]);
        $this->assertEquals([4, -1, 3], [$w['increase']['usd'], $w['decrease']['usd'], $w['net']['usd']]);
        $this->assertFalse($rows->has($this->superAdmin()->id));

        $share = collect($this->report('sellers')->json('data'))->pluck('sales_share_percent', 'seller_id');
        $this->assertEqualsWithDelta(100, $share->sum(), 0.05);
        $this->assertEquals(round(33 / 110.02 * 100, 2), $share[$this->worker()->id]);
    }

    public function test_weekly_and_monthly_sales(): void
    {
        $this->wipe();
        $p = $this->testProduct();
        // السبت 5-12 أول الأسبوع، الجمعة 11-12 آخره، السبت 12-12 أسبوع جديد
        foreach (['2026-12-05', '2026-12-11', '2026-12-12', '2026-11-20'] as $day) {
            $this->sale([['product_id' => $p->id, 'quantity' => 1]], "{$day} 10:00:00");
        }

        $week = $this->report('sales-series?group=week&from=2026-12-01&to=2026-12-31')->json('data');
        $this->assertSame([['2026-12-05', 2], ['2026-12-12', 1]], array_map(fn ($r) => [$r['period'], $r['invoices_count']], $week));
        $this->assertEquals(20, $week[0]['revenue']['usd']);

        $month = $this->report('sales-series?group=month&from=2026-11-01&to=2026-12-31')->json('data');
        $this->assertSame([['2026-11', 1], ['2026-12', 3]], array_map(fn ($r) => [$r['period'], $r['invoices_count']], $month));
    }

    public function test_margin_by_main_category(): void
    {
        $this->wipe();
        $dental = \App\Models\Category::where('key', 'dental')->first();
        $sub = \App\Models\Category::create(['name' => 'حشوات', 'parent_id' => $dental->id]);
        $a = $this->testProduct(['cost_price_usd' => 4]);
        $b = $this->testProduct(['cost_price_usd' => 5, 'category_id' => $sub->id]);
        $this->debtInvoice([['product_id' => $a->id, 'quantity' => 1], ['product_id' => $b->id, 'quantity' => 2]]);

        $data = $this->report('margin')->json('data');
        $this->assertEquals(16, $data['total']['profit']['total']['usd']);
        $this->assertEquals(53.33, $data['total']['margin_percent']);
        $rows = collect($data['by_category'])->keyBy('category_key');
        $this->assertEquals(50, $rows['dental']['margin_percent']);
        $this->assertEquals(60, $rows['human']['margin_percent']);
    }

    // 21

    public function test_invoice_filters(): void
    {
        $this->wipe();
        $dental = \App\Models\Category::where('key', 'dental')->first();
        $sub = \App\Models\Category::create(['name' => 'حشوات', 'parent_id' => $dental->id]);
        $a = $this->sale([['product_id' => $this->testProduct()->id, 'quantity' => 1]], '2026-12-01 10:00:00', $this->worker());
        $b = $this->sale([['product_id' => $this->testProduct(['category_id' => $sub->id])->id, 'quantity' => 1]], '2026-12-10 10:00:00');
        $this->postJson("/api/v1/invoices/{$b->id}/payments", ['amount' => 1])->assertCreated();

        $this->actingAsUser($this->admin());
        foreach ([
            'category_key=dental' => [$b->id], "category_id={$sub->id}" => [$b->id], 'payment_status=partial' => [$b->id],
            'date_from=2026-12-05&date_to=2026-12-10' => [$b->id], 'date_to=2026-12-05' => [$a->id],
            "seller_id={$this->worker()->id}" => [$a->id], "customer_id={$a->customer_id}" => [$a->id],
            "seller_id={$this->worker()->id}&category_key=dental" => [],
        ] as $query => $ids) {
            $this->assertSame($ids, array_column($this->getJson("/api/v1/invoices?{$query}")->assertOk()->json('data.items'), 'id'), $query);
        }
    }

    public function test_other_lists_accept_the_filters(): void
    {
        $dental = $this->testProduct(['category_id' => \App\Models\Category::where('key', 'dental')->value('id')]);
        $human = $this->testProduct();
        $this->actingAsUser($this->admin());
        foreach ([$dental, $human] as $p) {
            $this->postJson('/api/v1/purchases', ['items' => [['product_id' => $p->id, 'quantity' => 1, 'unit_cost' => 1]]])->assertCreated();
        }
        $today = \App\Support\BusinessTime::today();
        $admin = $this->admin()->id;

        $this->getJson("/api/v1/purchases?category_key=dental&date_from={$today}")->assertOk()->assertJsonCount(1, 'data.items');
        $moves = $this->getJson("/api/v1/stock-movements?category_key=dental&user_id={$admin}&date_from={$today}&type=purchase")->assertOk();
        $this->assertSame([$dental->id], array_values(array_unique(array_map(fn ($m) => $m['product']['id'], $moves->json('data.items')))));
        $this->getJson("/api/v1/stock-movements?date_from=2099-01-01")->assertJsonCount(0, 'data.items');

        $invoice = $this->debtInvoice([['product_id' => $human->id, 'quantity' => 1]]);
        $this->actingAsUser($this->admin())->postJson("/api/v1/invoices/{$invoice->id}/payments", ['amount' => 1])->assertCreated();
        foreach ($this->getJson("/api/v1/payments?received_by={$admin}")->assertOk()->json('data.items') as $p) {
            $this->assertSame($admin, $p['received_by']['id']);
        }
        $ids = array_column($this->getJson('/api/v1/customers?has_debt=1&per_page=100')->assertOk()->json('data.items'), 'id');
        $this->assertContains($invoice->customer_id, $ids);
        $this->getJson("/api/v1/returns?category_key=dental&processed_by={$admin}")->assertOk();
        $this->getJson('/api/v1/debts?seller_id='.$this->superAdmin()->id)->assertOk()->assertJsonPath('data.summary.debtors_count', 1);

        $human->update(['is_active' => false]);
        $inactive = array_column($this->getJson('/api/v1/products?is_active=0&per_page=100')->json('data.items'), 'is_active');
        $this->assertSame([false], array_values(array_unique($inactive)));
    }

    public function test_bad_filter_values_are_422_not_500(): void
    {
        $this->actingAsUser($this->superAdmin());
        foreach ([
            'invoices?date_from=abc', 'invoices?payment_status=foo', 'invoices?date_from=2026-12-10&date_to=2026-12-01',
            'payments?date_to=xyz', 'returns?date_from=xyz', 'purchases?date_from=xyz', 'stock-movements?date_from=xyz',
            'customers?date_from=xyz', 'debts?date_from=xyz', 'reports/debts?date_from=xyz', 'reports/stagnant-products?days=0',
        ] as $uri) {
            $this->assertEnvelope($this->getJson("/api/v1/{$uri}"), false, 422, 'validation_failed');
        }
    }
}

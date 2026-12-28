<?php

namespace Tests\Feature\Api;

use App\Models\Invoice;
use App\Models\Product;

/** سعر المنتج بالدولار أو بالليرة، والسعر أو التكلفة الفاضيين */
class ProductPricingTest extends ApiTestCase
{
    private function setRate(float $rate): void
    {
        $this->actingAsUser($this->superAdmin())->postJson('/api/v1/exchange-rates', ['usd_to_syp' => $rate])->assertCreated();
    }

    private function sypProduct(array $attributes = []): Product
    {
        return $this->testProduct($attributes + [
            'price_currency' => 'syp', 'first_price_syp' => 127, 'second_price_syp' => 180,
            'first_price_usd' => null, 'second_price_usd' => null,
        ]);
    }

    // 0d

    public function test_changing_the_product_price_never_changes_old_invoices(): void
    {
        $product = $this->testProduct();
        $invoice = $this->debtInvoice([['product_id' => $product->id, 'quantity' => 2]]);
        $before = $this->getJson("/api/v1/invoices/{$invoice->id}")->json('data');

        $this->patchJson("/api/v1/products/{$product->id}", ['first_price' => 99, 'second_price' => 98, 'cost_price' => 50])->assertOk();
        $this->setRate(300);

        $this->assertSame($before, $this->getJson("/api/v1/invoices/{$invoice->id}")->json('data'));
        $this->assertSame('10.0000', $invoice->items()->first()->adjusted_unit_price_usd);
    }

    // 0c

    public function test_a_usd_product_follows_the_rate_and_a_syp_product_keeps_its_price(): void
    {
        $this->actingAsUser($this->superAdmin());
        $body = ['cost_price' => 1, 'initial_stock' => 5];
        $usd = $this->postJson('/api/v1/products', $body + ['name' => 'بالدولار', 'price_currency' => 'usd', 'first_price' => 2, 'second_price' => 1.5])
            ->assertCreated()->assertJsonPath('data.price_currency', 'usd')->json('data.id');
        $syp = $this->postJson('/api/v1/products', $body + ['name' => 'بالليرة', 'price_currency' => 'syp', 'first_price' => 127, 'second_price' => 180])
            ->assertCreated()->assertJsonPath('data.price_currency', 'syp')->json('data.id');

        $this->setRate(200);

        $this->getJson("/api/v1/products/{$usd}")->assertJsonPath('data.prices.first', ['usd' => 2.0, 'syp' => 400]);
        $this->getJson("/api/v1/products/{$syp}")
            ->assertJsonPath('data.prices.first', ['usd' => 0.64, 'syp' => 127])
            ->assertJsonPath('data.prices.second', ['usd' => 0.9, 'syp' => 180]);
        $this->getJson('/api/v1/products/search?q='.urlencode('بالليرة'))->assertJsonPath('data.0.price.syp', 127)
            ->assertJsonPath('data.0.price_currency', 'syp');
    }

    public function test_a_syp_product_is_sold_at_exactly_its_price(): void
    {
        $product = $this->sypProduct(['first_price_syp' => 8.4]);
        $this->actingAsUser($this->admin())->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $product->id, 'quantity' => 10]], 'payment_mode' => 'full', 'payment_currency' => 'syp',
        ])->assertCreated()
            ->assertJsonPath('data.items.0.adjusted_unit_price.syp', 8.4)
            ->assertJsonPath('data.totals.adjusted.syp', 84)
            ->assertJsonPath('data.payment.paid.syp', 84)
            ->assertJsonPath('data.payment_status', 'paid');

        // سعر مكتوب بالإيد على منتج بالليرة: كمان بدون تقريب
        $this->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'adjusted_unit_price' => 23]], 'currency' => 'syp',
            'payment_mode' => 'full', 'payment_currency' => 'syp',
        ])->assertCreated()->assertJsonPath('data.totals.adjusted.syp', 23);
    }

    public function test_refunding_a_syp_product_returns_exactly_what_was_paid(): void
    {
        $product = $this->sypProduct();
        $id = $this->actingAsUser($this->admin())->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $product->id, 'quantity' => 2]], 'payment_mode' => 'full', 'payment_currency' => 'syp',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/invoices/{$id}/returns", [
            'items' => [['product_id' => $product->id, 'quantity' => 1]], 'settlement' => 'refund', 'refund_currency' => 'syp',
        ])->assertCreated()->assertJsonPath('data.settlement.refund.amount', 127);
    }

    public function test_open_drafts_keep_the_syp_price_when_the_rate_changes(): void
    {
        $syp = $this->sypProduct();
        $usd = $this->testProduct();
        $draft = $this->actingAsUser($this->superAdmin())->postJson('/api/v1/invoices/draft', [])->json('data.id');
        $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $syp->id])->assertCreated();
        $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $usd->id])->assertCreated();

        $this->setRate(200);

        $this->getJson("/api/v1/invoices/{$draft}")
            ->assertJsonPath('data.items.0.adjusted_unit_price', ['usd' => 0.64, 'syp' => 127])
            ->assertJsonPath('data.items.1.adjusted_unit_price', ['usd' => 10.0, 'syp' => 2000])
            ->assertJsonPath('data.totals.adjusted.syp', 2127);
    }

    public function test_switching_the_currency_converts_the_price_that_was_not_sent(): void
    {
        $product = $this->testProduct(); // 10 و 8 دولار، الصرف 150
        $this->actingAsUser($this->superAdmin())
            ->patchJson("/api/v1/products/{$product->id}", ['price_currency' => 'syp', 'first_price' => 1501])->assertOk()
            ->assertJsonPath('data.price_currency', 'syp')
            ->assertJsonPath('data.prices.first.syp', 1501)
            ->assertJsonPath('data.prices.second.syp', 1200);

        // بدون price_currency السعر بعملة المنتج
        $this->patchJson("/api/v1/products/{$product->id}", ['first_price' => 1600])->assertOk()
            ->assertJsonPath('data.price_currency', 'syp')->assertJsonPath('data.prices.first.syp', 1600);

        $this->patchJson("/api/v1/products/{$product->id}", ['price_currency' => 'usd'])->assertOk()
            ->assertJsonPath('data.price_currency', 'usd')->assertJsonPath('data.prices.second', ['usd' => 8.0, 'syp' => 1200]);
        $this->assertNull($product->fresh()->first_price_syp);
    }

    public function test_the_dashboard_toggle_does_not_turn_a_syp_product_into_usd(): void
    {
        // اللوحة الحالية بترجّع كل الحقول بالدولار متل ما وصلتها
        $product = $this->sypProduct(['manufacturer' => 'x']);
        $this->actingAsUser($this->superAdmin());
        $prices = $this->getJson("/api/v1/products/{$product->id}")->json('data.prices');

        $this->putJson("/api/v1/products/{$product->id}", [
            'name' => $product->name, 'product_code' => $product->product_code, 'manufacturer' => 'x', 'category_id' => $product->category_id,
            'price_currency' => 'usd', 'cost_price' => $prices['cost']['usd'], 'first_price' => $prices['first']['usd'],
            'second_price' => $prices['second']['usd'], 'min_stock_alert' => 1, 'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.price_currency', 'syp')->assertJsonPath('data.prices.first.syp', 127);
    }

    public function test_a_purchase_can_set_the_price_of_a_syp_product(): void
    {
        $product = $this->sypProduct();
        $this->actingAsUser($this->admin())->postJson('/api/v1/purchases', [
            'currency' => 'syp', 'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 90, 'first_price' => 133]],
        ])->assertCreated();

        $this->getJson("/api/v1/products/{$product->id}")->assertJsonPath('data.price_currency', 'syp')
            ->assertJsonPath('data.prices.first.syp', 133)->assertJsonPath('data.prices.second.syp', 180);
    }

    public function test_inventory_value_counts_syp_products(): void
    {
        Product::query()->update(['stock_quantity' => 0]);
        $this->sypProduct(['first_price_syp' => 300, 'stock_quantity' => 5, 'cost_price_usd' => null]);
        $this->testProduct(['stock_quantity' => 1]);

        $this->actingAsUser($this->superAdmin())->getJson('/api/v1/reports/inventory')->assertOk()
            ->assertJsonPath('data.stock_value.at_first_price.usd', 20.0)
            ->assertJsonPath('data.products_without_cost', 1);
    }

    // 2

    public function test_a_product_without_cost_has_no_below_cost_limit(): void
    {
        $product = $this->testProduct(['cost_price_usd' => null]);
        $this->actingAsUser($this->worker())->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'adjusted_unit_price' => 0.5]], 'payment_mode' => 'full',
        ])->assertCreated();

        $this->assertNull(Invoice::latest('id')->first()->items()->first()->cost_price_usd);
        $this->actingAsUser($this->superAdmin())->getJson("/api/v1/products/{$product->id}")->assertJsonPath('data.cost_missing', true);
        $this->assertArrayNotHasKey('cost_missing', $this->actingAsUser($this->admin())->getJson("/api/v1/products/{$product->id}")->json('data'));
    }

    public function test_margin_leaves_out_products_without_cost_and_counts_them(): void
    {
        Invoice::query()->delete();
        $known = $this->testProduct(['cost_price_usd' => 4]);
        $unknown = $this->testProduct(['cost_price_usd' => null]);
        $this->debtInvoice([['product_id' => $known->id, 'quantity' => 1], ['product_id' => $unknown->id, 'quantity' => 3]]);

        $this->getJson('/api/v1/reports/margin')->assertOk()
            ->assertJsonPath('data.total.revenue.usd', 10.0)
            ->assertJsonPath('data.total.margin_percent', 60)
            ->assertJsonPath('data.by_category.0.revenue.usd', 10.0)
            ->assertJsonPath('data.excluded_without_cost.products_count', 1)
            ->assertJsonPath('data.excluded_without_cost.units_sold', 3)
            ->assertJsonPath('data.excluded_without_cost.revenue.usd', 30.0);
        $this->getJson('/api/v1/reports/dashboard')->assertJsonPath('data.today.units_without_cost', 3);
    }

    public function test_cancelling_the_first_purchase_makes_the_cost_unknown_again(): void
    {
        $product = $this->testProduct(['cost_price_usd' => null]);
        $this->actingAsUser($this->superAdmin());
        $id = $this->postJson('/api/v1/purchases', ['items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 3]]])->json('data.id');
        $this->assertSame('3.0000', $product->fresh()->cost_price_usd);

        $this->postJson("/api/v1/purchases/{$id}/cancel", ['reason' => 'غلط'])->assertOk();
        $this->assertNull($product->fresh()->cost_price_usd);
    }

    // 3

    public function test_selling_at_a_missing_price_is_refused(): void
    {
        $product = $this->testProduct(['first_price_usd' => null]);
        $this->actingAsUser($this->superAdmin());
        $draft = $this->postJson('/api/v1/invoices/draft', [])->json('data.id');

        $r = $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $product->id]);
        $this->assertEnvelope($r, false, 422, 'price_missing');
        $this->assertStringContainsString('ليس له سعر الطبيب', $r->json('message'));
        $this->assertSame(100, $product->fresh()->stock_quantity);

        // السعر الثاني موجود
        $item = $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $product->id, 'price_tier' => 'second'])
            ->assertCreated()->json('data.items.0.id');
        $this->assertEnvelope($this->patchJson("/api/v1/invoices/draft/{$draft}/items/{$item}", ['price_tier' => 'first']), false, 422, 'price_missing');
        $this->assertEnvelope($this->patchJson("/api/v1/invoices/{$draft}", ['price_tier' => 'first']), false, 422, 'price_missing');
        $this->assertEnvelope($this->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]], 'payment_mode' => 'full',
        ]), false, 422, 'price_missing');
    }

    public function test_a_missing_price_is_reported_and_the_old_shape_stays(): void
    {
        $product = $this->testProduct(['first_price_usd' => null]);
        $this->actingAsUser($this->worker())->getJson("/api/v1/products/{$product->id}")
            ->assertJsonPath('data.prices.first', ['usd' => 0.0, 'syp' => 0])
            ->assertJsonPath('data.missing_prices', ['first']);

        // صفر = ما في سعر
        $this->actingAsUser($this->superAdmin())->patchJson("/api/v1/products/{$product->id}", ['first_price' => 3, 'second_price' => 0])
            ->assertOk()->assertJsonPath('data.missing_prices', ['second']);
        $this->assertNull($product->fresh()->second_price_usd);
    }

    public function test_a_new_rate_does_not_break_a_draft_whose_product_lost_its_price(): void
    {
        $product = $this->testProduct();
        $draft = $this->actingAsUser($this->superAdmin())->postJson('/api/v1/invoices/draft', [])->json('data.id');
        $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $product->id])->assertCreated();
        $product->update(['first_price_usd' => null]);

        $this->setRate(200);
        $this->getJson("/api/v1/invoices/{$draft}")->assertJsonPath('data.totals.adjusted', ['usd' => 10.0, 'syp' => 2000]);
    }
}

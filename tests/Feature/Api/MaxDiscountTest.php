<?php

namespace Tests\Feature\Api;

use App\Models\Product;

/** أقصى خصم لكل سعر: first/second_max_discount_percent */
class MaxDiscountTest extends ApiTestCase
{
    private function limited(array $attributes = []): Product
    {
        return $this->testProduct($attributes + ['first_max_discount_percent' => 10, 'second_max_discount_percent' => 25]); // 10$ => 9$ ، 8$ => 6$
    }

    public function test_products_show_the_limits_and_the_lowest_prices(): void
    {
        $limited = $this->limited();
        $free = $this->testProduct(['second_max_discount_percent' => 0]);
        $this->actingAsUser($this->worker());

        $this->getJson("/api/v1/products/{$limited->id}")
            ->assertJsonPath('data.first_max_discount_percent', 10)
            ->assertJsonPath('data.second_max_discount_percent', 25)
            ->assertJsonPath('data.min_prices', ['first' => ['usd' => 9.0, 'syp' => 1350], 'second' => ['usd' => 6.0, 'syp' => 900]]);
        $this->getJson("/api/v1/products/{$free->id}")
            ->assertJsonPath('data.first_max_discount_percent', null)
            ->assertJsonPath('data.min_prices', ['first' => null, 'second' => ['usd' => 8.0, 'syp' => 1200]]);
    }

    public function test_worker_and_admin_cannot_go_under_the_lowest_price(): void
    {
        $product = $this->limited();

        foreach ([$this->worker(), $this->admin()] as $user) {
            $draft = $this->actingAsUser($user)->postJson('/api/v1/invoices/draft', [])->json('data.id');
            $items = "/api/v1/invoices/{$draft}/items";

            $r = $this->postJson($items, ['product_id' => $product->id, 'adjusted_unit_price' => 8.99]);
            $this->assertEnvelope($r, false, 422, 'below_min_price');
            $this->assertArrayHasKey('adjusted_unit_price', $r->json('data.errors'));

            $line = $this->postJson($items, ['product_id' => $product->id, 'adjusted_unit_price' => 9])->assertCreated()->json('data.items.0.id');
            $this->assertEnvelope($this->patchJson("{$items}/{$line}", ['adjusted_unit_price' => 1340, 'currency' => 'syp']), false, 422, 'below_min_price');
            $this->patchJson("{$items}/{$line}", ['adjusted_unit_price' => 1350, 'currency' => 'syp'])->assertOk();

            // السعر الثاني إلو حدّه
            $this->patchJson("{$items}/{$line}", ['price_tier' => 'second', 'adjusted_unit_price' => 6])->assertOk();
            // رجوع الفاتورة كلها للسعر الأول مع سعر مكتوب 6
            $this->assertEnvelope($this->patchJson("/api/v1/invoices/{$draft}", ['price_tier' => 'first']), false, 422, 'below_min_price');
        }

        $this->assertEnvelope($this->putJson("/api/v1/invoices/{$draft}/prices", ['items' => [['id' => $line, 'adjusted_unit_price' => 5]]]), false, 422, 'below_min_price');
        $this->assertEnvelope($this->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'adjusted_unit_price' => 8]], 'payment_mode' => 'full',
        ]), false, 422, 'below_min_price')->assertJsonStructure(['data' => ['errors' => ['items.0.adjusted_unit_price']]]);
    }

    public function test_super_admin_is_exempt_and_no_percent_means_no_limit(): void
    {
        $sale = fn (Product $p) => $this->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $p->id, 'quantity' => 1, 'adjusted_unit_price' => 1]], 'payment_mode' => 'full',
        ]);
        $this->actingAsUser($this->superAdmin());
        $sale($this->limited())->assertCreated();
        $this->actingAsUser($this->worker());
        $sale($this->testProduct())->assertCreated();
    }

    public function test_the_limit_works_on_a_syp_product(): void
    {
        $product = $this->limited(['price_currency' => 'syp', 'first_price_syp' => 127, 'second_price_syp' => 180, 'first_price_usd' => null, 'second_price_usd' => null]);
        $sale = fn (float $price) => $this->actingAsUser($this->worker())->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'adjusted_unit_price' => $price]], 'currency' => 'syp', 'payment_mode' => 'full',
        ]);
        $this->assertEnvelope($sale(114), false, 422, 'below_min_price');
        $sale(114.3)->assertCreated();
    }

    public function test_only_super_admin_sets_the_limits(): void
    {
        $product = $this->testProduct();
        $body = ['first_max_discount_percent' => 15, 'second_max_discount_percent' => 5.5];

        $this->assertEnvelope($this->actingAsUser($this->admin())->patchJson("/api/v1/products/{$product->id}", $body), false, 403, 'forbidden');
        $this->actingAsUser($this->superAdmin())->patchJson("/api/v1/products/{$product->id}", $body)->assertOk()
            ->assertJsonPath('data.first_max_discount_percent', 15)->assertJsonPath('data.second_max_discount_percent', 5.5);
        $this->assertEnvelope($this->patchJson("/api/v1/products/{$product->id}", ['first_max_discount_percent' => 101]), false, 422, 'validation_failed');

        // PUT من واجهة ما بتعرف الحقول ما بيمسحهم، و null بيشيل الحد
        $this->actingAsUser($this->admin())->putJson("/api/v1/products/{$product->id}", [
            'name' => 'x', 'first_price' => 10, 'second_price' => 8, 'min_stock_alert' => 1, 'is_active' => true,
        ])->assertOk()->assertJsonPath('data.first_max_discount_percent', 15);
        $this->actingAsUser($this->superAdmin())->patchJson("/api/v1/products/{$product->id}", ['first_max_discount_percent' => null])
            ->assertOk()->assertJsonPath('data.first_max_discount_percent', null);
    }
}

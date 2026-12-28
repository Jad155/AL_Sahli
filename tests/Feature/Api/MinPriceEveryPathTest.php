<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\User;

/** below_min_price على كل طريق بيحدد سعر سطر. المنتج: أول 45$ وثاني 40$، وأقصى خصم 10% => أقل سعر 40.50$ و 36$ */
class MinPriceEveryPathTest extends ApiTestCase
{
    private function product(array $attributes = []): Product
    {
        return $this->testProduct($attributes + [
            'first_price_usd' => 45, 'second_price_usd' => 40, 'first_max_discount_percent' => 10, 'second_max_discount_percent' => 10,
            'barcode' => 'MIN-'.uniqid(),
        ]);
    }

    private function draft(User $user, Product $product, array $line = []): array
    {
        $this->actingAsUser($user);
        $id = $this->postJson('/api/v1/invoices/draft', [])->json('data.id');
        $item = $this->postJson("/api/v1/invoices/{$id}/items", ['product_id' => $product->id] + $line)->assertCreated()->json('data.items.0.id');

        return [$id, $item];
    }

    public function test_worker_and_admin_are_refused_below_the_minimum_and_pass_at_exactly_the_minimum(): void
    {
        $product = $this->product();

        foreach ([$this->worker(), $this->admin()] as $user) {
            [$id, $item] = $this->draft($user, $product);
            $fresh = fn () => $this->postJson('/api/v1/invoices/draft', [])->json('data.id');

            // كل طريق: [الطلب بسعر معين]
            $paths = [
                'add' => fn (float $p) => $this->postJson("/api/v1/invoices/{$fresh()}/items", ['product_id' => $product->id, 'adjusted_unit_price' => $p]),
                'add by barcode' => fn (float $p) => $this->postJson("/api/v1/invoices/{$fresh()}/items", ['barcode' => $product->barcode, 'adjusted_unit_price' => $p]),
                'patch item' => fn (float $p) => $this->patchJson("/api/v1/invoices/{$id}/items/{$item}", ['adjusted_unit_price' => $p]),
                'patch draft item' => fn (float $p) => $this->patchJson("/api/v1/invoices/draft/{$id}/items/{$item}", ['adjusted_unit_price' => $p]),
                'one request sale' => fn (float $p) => $this->postJson('/api/v1/invoices', [
                    'items' => [['product_id' => $product->id, 'quantity' => 1, 'adjusted_unit_price' => $p]], 'payment_mode' => 'full',
                ]),
            ];
            if ($user->role->canViewAllInvoices()) {
                $paths['put prices'] = fn (float $p) => $this->putJson("/api/v1/invoices/{$id}/prices", ['items' => [['id' => $item, 'adjusted_unit_price' => $p]]]);
            }

            foreach ($paths as $name => $send) {
                $this->assertSame('below_min_price', $send(40.49)->json('data.error_code'), "{$user->email}: {$name}");
                $this->assertContains($send(40.50)->status(), [200, 201], "{$user->email}: {$name}");
            }
        }
    }

    public function test_changing_the_tier_of_one_line_checks_the_other_tier(): void
    {
        $product = $this->product();
        [$id, $item] = $this->draft($this->worker(), $product);
        $patch = fn (array $body) => $this->patchJson("/api/v1/invoices/draft/{$id}/items/{$item}", $body);

        $patch(['price_tier' => 'second', 'adjusted_unit_price' => 36])->assertOk();
        // الرجوع للسعر الأول لحاله بيرجّع سعر القائمة، مو الـ 36
        $patch(['price_tier' => 'first'])->assertOk()->assertJsonPath('data.items.0.adjusted_unit_price.usd', 45.0);
        $this->assertEnvelope($patch(['price_tier' => 'first', 'adjusted_unit_price' => 36]), false, 422, 'below_min_price');
        $this->assertEnvelope($patch(['price_tier' => 'second', 'adjusted_unit_price' => 35.99]), false, 422, 'below_min_price');
    }

    public function test_finalize_checks_every_line_with_the_role_of_who_finalizes(): void
    {
        $product = $this->product();
        [$id, $item] = $this->draft($this->worker(), $product, ['adjusted_unit_price' => 40.50]);
        $finalize = fn (User $user) => $this->actingAsUser($user)->postJson("/api/v1/invoices/{$id}/finalize", ['payment_mode' => 'full']);

        // السوبر أدمن نزّل السعر تحت الحد: البائع والأدمن ما بينهوها، والسوبر أدمن بينهيها
        $this->actingAsUser($this->superAdmin())->patchJson("/api/v1/invoices/draft/{$id}/items/{$item}", ['adjusted_unit_price' => 30])->assertOk();
        foreach ([$this->worker(), $this->admin()] as $user) {
            $this->assertEnvelope($finalize($user), false, 422, 'below_min_price');
        }
        $finalize($this->superAdmin())->assertOk()->assertJsonPath('data.totals.adjusted.usd', 30.0);
    }

    public function test_finalize_passes_at_exactly_the_minimum_in_both_currencies(): void
    {
        foreach ([['adjusted_unit_price' => 40.50], ['adjusted_unit_price' => 6080, 'currency' => 'syp']] as $price) {
            [$id] = $this->draft($this->worker(), $this->product(), $price);
            $this->postJson("/api/v1/invoices/{$id}/finalize", ['payment_mode' => 'full'])->assertOk();
        }
    }

    public function test_a_new_exchange_rate_never_makes_an_allowed_price_forbidden(): void
    {
        $drafts = [];
        foreach ([36.41, 40.46, 12.35, 7.77, 3.33] as $price) {
            $product = $this->product(['first_price_usd' => $price]);
            $lowest = $this->actingAsUser($this->worker())->getJson("/api/v1/products/{$product->id}")->json('data.min_prices.first');
            foreach ([['adjusted_unit_price' => $lowest['usd']], ['adjusted_unit_price' => $lowest['syp'], 'currency' => 'syp']] as $line) {
                $drafts[] = $this->draft($this->worker(), $product, $line)[0];
            }
        }

        foreach ([161, 133.5, 172.25] as $rate) {
            $this->actingAsUser($this->superAdmin())->postJson('/api/v1/exchange-rates', ['usd_to_syp' => $rate])->assertCreated();
        }

        $this->actingAsUser($this->worker());
        foreach ($drafts as $id) {
            $this->postJson("/api/v1/invoices/{$id}/finalize", ['payment_mode' => 'full'])->assertOk();
        }
    }

    public function test_final_invoices_are_edited_by_super_admin_only_and_without_a_limit(): void
    {
        $product = $this->product();
        $invoice = $this->debtInvoice([['product_id' => $product->id, 'quantity' => 1]], $this->worker());
        $url = "/api/v1/invoices/{$invoice->id}/items/{$invoice->items()->value('id')}";

        foreach ([$this->worker(), $this->admin()] as $user) {
            $this->assertEnvelope($this->actingAsUser($user)->patchJson($url, ['adjusted_unit_price' => 44]), false, 403, 'invoice_edit_forbidden');
        }
        $this->actingAsUser($this->superAdmin())->patchJson($url, ['adjusted_unit_price' => 20])->assertOk()
            ->assertJsonPath('data.items.0.adjusted_unit_price.usd', 20.0);
    }

    public function test_returns_and_reissue_keep_the_sold_price_and_ignore_a_price_in_the_body(): void
    {
        $product = $this->product();
        $invoice = $this->debtInvoice([['product_id' => $product->id, 'quantity' => 3, 'adjusted_unit_price' => 41]], $this->worker());
        // الحد تغيّر بعد البيع: المرتجع والفاتورة البديلة ما بيتأثروا
        $product->update(['first_max_discount_percent' => 0]);

        $this->actingAsUser($this->admin())->postJson("/api/v1/invoices/{$invoice->id}/reissue", [
            'items' => [['invoice_item_id' => $invoice->items()->value('id'), 'quantity' => 1, 'adjusted_unit_price' => 1]],
        ])->assertCreated()
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.adjusted_unit_price.usd', 41.0);
    }
}

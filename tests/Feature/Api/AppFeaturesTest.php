<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\Product;

/** طلبات التطبيق واللوحة بـ v15 */
class AppFeaturesTest extends ApiTestCase
{
    // 8

    public function test_filtering_by_category_key_answers_the_full_product(): void
    {
        $product = $this->testProduct(['name' => 'منتج الشكل الكامل', 'category_id' => Category::where('key', 'dental')->value('id')]);
        $this->actingAsUser($this->superAdmin());

        $one = $this->getJson("/api/v1/products/{$product->id}")->json('data');
        $listed = collect($this->getJson('/api/v1/products?category_key=dental&per_page=100')->assertOk()->json('data.items'))->firstWhere('id', $product->id);

        $this->assertSame($one, $listed);
        $this->assertArrayHasKey('min_prices', $listed);
    }

    // 12 (BF-42)

    public function test_new_main_categories_name_their_prices_on_lines_and_search(): void
    {
        $main = Category::create(['name' => 'بيطري', 'first_price_label' => 'طبيب بيطري', 'second_price_label' => 'مربّي']);
        $sub = Category::create(['name' => 'لقاحات', 'parent_id' => $main->id]);
        $product = $this->testProduct(['name' => 'لقاح دواجن', 'category_id' => $sub->id]);
        $names = ['main_category_id' => $main->id, 'first_price_label' => 'طبيب بيطري', 'second_price_label' => 'مربّي'];
        $this->actingAsUser($this->worker());

        $invoice = $this->postJson('/api/v1/invoices', ['items' => [['product_id' => $product->id, 'quantity' => 1]], 'payment_mode' => 'full'])->assertCreated();
        $answers = [
            $invoice->json('data.items.0'),
            $this->getJson('/api/v1/products/search?q='.urlencode('لقاح دواجن'))->json('data.0'),
            $this->getJson("/api/v1/products/{$product->id}")->json('data'),
            $this->postJson('/api/v1/products/identify', ['barcode' => tap($product)->update(['barcode' => 'VET-1'])->barcode])->json('data.matches.0'),
        ];
        foreach ($answers as $answer) {
            $this->assertNull($answer['category_key']);
            $this->assertSame($names, array_intersect_key($answer, $names));
        }

        $this->testProduct(['name' => 'بلا فئة أبداً', 'category_id' => null]);
        $this->getJson('/api/v1/products/search?q='.urlencode('بلا فئة أبداً'))->assertJsonPath('data.0.main_category_id', null)
            ->assertJsonPath('data.0.first_price_label', null);
    }

    // 13 (BF-44)

    public function test_products_that_need_completion(): void
    {
        Product::query()->delete();
        $main = Category::where('key', 'dental')->firstOrFail();
        $general = Category::create(['name' => 'أسنان عام', 'parent_id' => $main->id]);
        $food = Category::create(['name' => 'طعام', 'parent_id' => $main->id]);
        $complete = function (array $attributes = []) use ($food): int {
            $product = $this->testProduct($attributes + ['description' => 'وصف', 'category_id' => $food->id]);
            $product->images()->create(['path' => 'images/products/x.png', 'sort_order' => 1]);

            return $product->id;
        };
        $complete();
        $complete(['price_currency' => 'syp', 'first_price_syp' => 5, 'second_price_syp' => 5, 'first_price_usd' => null, 'second_price_usd' => null]);
        $expected = [
            'missing_prices' => [
                $complete(['second_price_usd' => null]),
                $complete(['price_currency' => 'syp', 'first_price_syp' => 0, 'second_price_syp' => 5]),
            ],
            'cost_missing' => [$complete(['cost_price_usd' => null])],
            'no_images' => [$this->testProduct(['description' => 'وصف', 'category_id' => $food->id])->id],
            'no_description' => [$complete(['description' => '  '])],
            'out_of_stock' => [$complete(['stock_quantity' => 0]), $complete(['stock_quantity' => -1])],
            'general_subcategory' => [$complete(['category_id' => $general->id])],
        ];
        $ids = fn (string $query) => collect($this->getJson("/api/v1/products?per_page=100&{$query}")->assertOk()->json('data.items'))->pluck('id')->sort()->values()->all();

        $this->actingAsUser($this->superAdmin());
        foreach ($expected as $reason => $products) {
            $this->assertSame($products, $ids("needs_completion=1&reason={$reason}"), $reason);
        }
        $all = collect($expected)->flatten()->sort()->values()->all();
        $this->assertSame($all, $ids('needs_completion=1'));
        $this->assertCount(count($all) + 2, $ids('needs_completion=0'));

        $counts = fn (string $query = '') => $this->getJson("/api/v1/products/needs-completion/counts{$query}")->assertOk()->json('data');
        $this->assertSame(['all' => count($all)] + array_map('count', $expected), $counts());
        // العدّ على نفس فلاتر القائمة
        $this->assertSame(['all' => 1, 'general_subcategory' => 1], array_filter($counts("?category_id={$general->id}")));

        // الأدمن ما بيعرف إنه في تكلفة ناقصة
        $this->actingAsUser($this->admin());
        $this->assertArrayNotHasKey('cost_missing', $counts());
        $this->assertSame(count($all) - 1, $counts()['all']);
        $this->assertNotContains($expected['cost_missing'][0], $ids('needs_completion=1'));
        $this->assertEnvelope($this->getJson('/api/v1/products?needs_completion=1&reason=cost_missing'), false, 403, 'forbidden');
        $this->assertEnvelope($this->getJson('/api/v1/products?needs_completion=1&reason=abc'), false, 422, 'validation_failed');

        $this->actingAsUser($this->worker());
        $this->assertEnvelope($this->getJson('/api/v1/products?needs_completion=1'), false, 403, 'forbidden');
        $this->assertEnvelope($this->getJson('/api/v1/products/needs-completion/counts'), false, 403, 'forbidden');
    }

    // 14 (BF-46)

    public function test_unpaid_and_partial_debts_in_one_list(): void
    {
        Invoice::query()->delete();
        $lines = [['product_id' => $this->testProduct()->id, 'quantity' => 1]];
        $unpaid = $this->debtInvoice($lines)->id;
        $partial = $this->debtInvoice($lines)->id;
        $paid = $this->debtInvoice($lines)->id;
        $this->postJson("/api/v1/invoices/{$partial}/payments", ['amount' => 4])->assertCreated();
        $this->postJson("/api/v1/invoices/{$paid}/payments", ['amount' => 10])->assertCreated();
        $this->postJson('/api/v1/invoices/draft', [])->assertCreated();
        $ids = fn (string $status) => array_column($this->getJson("/api/v1/invoices?status=final&payment_status={$status}")->assertOk()->json('data.items'), 'id');

        $this->assertSame([$partial], $ids('partial'));
        $this->assertSame([$partial, $unpaid], $ids('unpaid,partial'));
        $this->assertSame([$paid], $ids('paid'));
        $this->assertEnvelope($this->getJson('/api/v1/invoices?payment_status=unpaid,abc'), false, 422, 'validation_failed');
    }

    // 15

    public function test_debt_aging_shares(): void
    {
        Invoice::query()->delete();
        $product = $this->testProduct();
        $this->actingAsUser($this->superAdmin());
        $shares = fn () => array_column($this->getJson('/api/v1/reports/debt-aging')->assertOk()->json('data.buckets'), 'share_percent', 'bucket');
        $this->assertEquals(['0_30' => 0, '31_60' => 0, '61_90' => 0, 'over_90' => 0], $shares());

        foreach ([0 => 1, 45 => 1, 200 => 1] as $daysAgo => $quantity) {
            $invoice = $this->debtInvoice([['product_id' => $product->id, 'quantity' => $quantity]]);
            Invoice::whereKey($invoice->id)->update(['finalized_at' => now()->subDays($daysAgo)]);
        }
        $this->assertEquals(['0_30' => 33.33, '31_60' => 33.33, '61_90' => 0, 'over_90' => 33.33], $shares());
    }

    // 16

    public function test_dashboard_shows_the_rate_change_in_30_days(): void
    {
        ExchangeRate::query()->delete();
        $rate = fn (float $value, int $daysAgo) => ExchangeRate::create(['usd_to_syp' => $value])->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        $changeAfter = function (float $current) {
            $this->postJson('/api/v1/exchange-rates', ['usd_to_syp' => $current])->assertCreated();

            return $this->getJson('/api/v1/reports/dashboard')->assertOk()->json('data.exchange_rate.change_30d');
        };
        $this->actingAsUser($this->superAdmin());

        $rate(150, 10);
        $this->assertNull($changeAfter(151)); // ما كان في سعر قبل 30 يوم

        ExchangeRate::query()->delete();
        $rate(120, 90);
        $rate(130.5, 40); // هاد يلي كان ماشي قبل 30 يوم
        $rate(140, 20);
        $this->assertEquals(9.5, $changeAfter(140));
        $this->assertEquals(-2.5, $changeAfter(128));
    }

    public function test_role_labels(): void
    {
        $this->actingAsUser($this->admin())->getJson('/api/v1/auth/me')->assertJsonPath('data.role_label', 'أدمن');
        $this->actingAsUser($this->worker())->getJson('/api/v1/auth/me')->assertJsonPath('data.role_label', 'عامل');
    }
}

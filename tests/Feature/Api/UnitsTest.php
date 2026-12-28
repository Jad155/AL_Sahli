<?php

namespace Tests\Feature\Api;

use App\Contracts\Services\ProductRecognizerInterface;
use App\DTOs\LabelReading;
use App\DTOs\RecognitionResult;
use App\Models\AiScan;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesXlsx;

/**
 * وحدات القياس. المنتج: 43 قطعة، العلبة = 10 قطع.
 * القطعة: أول 1$ وثاني 1.20$. العلبة: أول 9$ وثاني 11$. تكلفة القطعة 0.50$.
 */
class UnitsTest extends ApiTestCase
{
    use MakesXlsx;

    private function unitId(string $name): int
    {
        return Unit::where('name', $name)->firstOrFail()->id;
    }

    private function units(array $box = [], array $piece = []): array
    {
        return [
            $piece + ['unit_id' => $this->unitId('قطعة'), 'factor' => 1, 'is_base' => true],
            $box + ['unit_id' => $this->unitId('علبة'), 'factor' => 10, 'is_base' => false, 'first_price' => 9, 'second_price' => 11],
        ];
    }

    private function product(array $attributes = [], array $box = []): Product
    {
        $product = $this->testProduct($attributes + [
            'name' => 'كمامات', 'cost_price_usd' => 0.5, 'first_price_usd' => 1, 'second_price_usd' => 1.2, 'stock_quantity' => 43, 'barcode' => 'PCS-'.uniqid(),
        ]);
        $this->actingAsUser($this->superAdmin())->patchJson("/api/v1/products/{$product->id}", ['units' => $this->units($box + ['barcode' => 'BOX-'.$product->id])])->assertOk();

        return $product->refresh();
    }

    private function box(Product $product): ProductUnit
    {
        return $product->units()->where('is_base', false)->firstOrFail();
    }

    private function base(Product $product): ProductUnit
    {
        return $product->units()->where('is_base', true)->firstOrFail();
    }

    private function draft(?User $user = null): int
    {
        return $this->actingAsUser($user ?? $this->worker())->postJson('/api/v1/invoices/draft', [])->json('data.id');
    }

    private function add(int $invoice, Product $product, array $line = []): TestResponse
    {
        return $this->postJson("/api/v1/invoices/{$invoice}/items", $line + ['product_id' => $product->id]);
    }

    private function sell(Product $product, array $lines, ?User $seller = null): Invoice
    {
        return $this->debtInvoice(array_map(fn (array $l) => $l + ['product_id' => $product->id], $lines), $seller);
    }

    private function assertStock(int $expected, Product $product): void
    {
        $this->assertSame($expected, (int) $product->refresh()->stock_quantity);
    }

    // ---------- قائمة الوحدات ----------

    public function test_units_list_is_for_everyone_and_managed_by_super_admin_only(): void
    {
        $names = ['قطعة', 'علبة', 'كيس', 'عبوة', 'زوج', 'لفة', 'صندوق', 'كرتونة'];
        foreach ([$this->worker(), $this->admin(), $this->superAdmin()] as $user) {
            $response = $this->assertEnvelope($this->actingAsUser($user)->getJson('/api/v1/units'), true, 200);
            $this->assertSame($names, array_column($response->json('data'), 'name'));
        }

        foreach ([$this->worker(), $this->admin()] as $user) {
            $this->actingAsUser($user);
            $this->assertEnvelope($this->postJson('/api/v1/units', ['name' => 'شريط']), false, 403, 'forbidden');
            $this->assertEnvelope($this->patchJson('/api/v1/units/1', ['is_active' => false]), false, 403, 'forbidden');
        }

        $this->actingAsUser($this->superAdmin());
        $id = $this->postJson('/api/v1/units', ['name' => 'شريط'])->assertCreated()->assertJsonPath('data.is_active', true)->json('data.id');
        $this->assertEnvelope($this->postJson('/api/v1/units', ['name' => 'شريط']), false, 422, 'validation_failed');
        $this->patchJson("/api/v1/units/{$id}", ['name' => 'ظرف'])->assertOk()->assertJsonPath('data.name', 'ظرف');
        $this->assertEnvelope($this->patchJson("/api/v1/units/{$id}", ['name' => 'علبة']), false, 422, 'validation_failed');
        $this->assertEnvelope($this->patchJson('/api/v1/units/9999', ['is_active' => false]), false, 404, 'not_found');
    }

    public function test_a_deactivated_unit_stays_on_its_products_but_is_refused_for_others(): void
    {
        $product = $this->product();
        $this->patchJson('/api/v1/units/'.$this->unitId('علبة'), ['is_active' => false])->assertOk();

        $this->patchJson("/api/v1/products/{$product->id}", ['units' => $this->units()])->assertOk()->assertJsonCount(2, 'data.units');
        $other = $this->testProduct();
        $this->assertEnvelope($this->patchJson("/api/v1/products/{$other->id}", ['units' => $this->units()]), false, 422, 'validation_failed');
        $this->add($this->draft(), $product, ['product_unit_id' => $this->box($product)->id])->assertCreated();
    }

    // ---------- المنتج ----------

    public function test_a_product_without_units_is_unchanged(): void
    {
        $product = $this->testProduct();
        $this->actingAsUser($this->worker())->getJson("/api/v1/products/{$product->id}")->assertOk()
            ->assertJsonPath('data.units', [])->assertJsonPath('data.stock_breakdown', []);

        $invoice = $this->sell($product, [['quantity' => 3]], $this->worker());
        $this->getJson("/api/v1/invoices/{$invoice->id}")
            ->assertJsonPath('data.items.0.product_unit_id', null)->assertJsonPath('data.items.0.unit_name', null)
            ->assertJsonPath('data.items.0.unit_factor', 1)->assertJsonPath('data.items.0.base_quantity', 3)
            ->assertJsonPath('data.totals.adjusted.usd', 30.0);
        $this->assertStock(97, $product);
    }

    public function test_product_shows_units_prices_and_stock_breakdown(): void
    {
        $product = $this->product();
        $box = $this->box($product);
        $show = fn (User $user) => $this->actingAsUser($user)->getJson("/api/v1/products/{$product->id}")->assertOk()->json('data');

        $data = $show($this->superAdmin());
        $this->assertSame([['name' => 'علبة', 'qty' => 4], ['name' => 'قطعة', 'qty' => 3]], $data['stock_breakdown']);
        [$piece, $shownBox] = $data['units'];
        $this->assertSame([1, true, $product->barcode], [$piece['factor'], $piece['is_base'], $piece['barcode']]);
        $this->assertEquals(['cost' => ['usd' => 0.5, 'syp' => 80], 'first' => ['usd' => 1, 'syp' => 150], 'second' => ['usd' => 1.2, 'syp' => 180]], $piece['prices']);
        $this->assertSame([$box->id, 10, false, 'علبة', "BOX-{$product->id}"], [$shownBox['id'], $shownBox['factor'], $shownBox['is_base'], $shownBox['name'], $shownBox['barcode']]);
        $this->assertEquals(['cost' => ['usd' => 5, 'syp' => 750], 'first' => ['usd' => 9, 'syp' => 1350], 'second' => ['usd' => 11, 'syp' => 1650]], $shownBox['prices']);

        foreach ([$this->admin(), $this->worker()] as $user) {
            foreach ($show($user)['units'] as $unit) {
                $this->assertArrayNotHasKey('cost', $unit['prices']);
            }
        }

        $this->getJson('/api/v1/products/search?q='.urlencode('كمامات'))->assertOk();
        $found = collect($this->getJson("/api/v1/products/search?q=BOX-{$product->id}")->json('data'))->firstWhere('id', $product->id);
        $this->assertCount(2, $found['units'], 'البحث بباركود العلبة لازم يلاقي المنتج مع وحداته');
        $product->update(['stock_quantity' => 0]);
        $this->assertSame([['name' => 'قطعة', 'qty' => 0]], $show($this->worker())['stock_breakdown']);
    }

    public function test_create_a_product_with_units_in_one_request(): void
    {
        $body = [
            'name' => 'قفازات', 'cost_price' => 0.1, 'first_price' => 1, 'second_price' => 2, 'initial_stock' => 25,
            'units' => $this->units(['second_price' => null, 'barcode' => 'GLV-BOX']),
        ];
        $data = $this->actingAsUser($this->admin())->postJson('/api/v1/products', $body)->assertCreated()->json('data');
        $this->assertSame(['second'], $data['units'][1]['missing_prices']);
        $this->assertSame([], $data['units'][0]['missing_prices']);
        $this->assertSame([['name' => 'علبة', 'qty' => 2], ['name' => 'قطعة', 'qty' => 5]], $data['stock_breakdown']);

        // سعر ناقص على العلبة: بحاجة لإكمال، والبيع فيه ممنوع
        $this->assertContains($data['id'], array_column($this->getJson('/api/v1/products?reason=missing_prices&per_page=100')->json('data.items'), 'id'));
        $line = ['product_unit_id' => $data['units'][1]['id'], 'price_tier' => 'second'];
        $response = $this->assertEnvelope($this->add($this->draft(), Product::find($data['id']), $line), false, 422, 'price_missing');
        $this->assertStringContainsString('قفازات (علبة)', $response->json('message'));
    }

    public function test_invalid_units_are_refused(): void
    {
        $product = $this->testProduct(['barcode' => 'OWN']);
        $other = $this->product();
        $this->testProduct(['barcode' => 'TAKEN']);
        $bag = $this->unitId('كيس');
        [$piece, $box] = $this->units();
        $three = [$piece, $box, ['unit_id' => $bag, 'factor' => 20]];

        $bad = [
            'no base' => [$box],
            'two bases' => [$piece, ['is_base' => true, 'factor' => 1] + $box],
            'base factor' => [['factor' => 2] + $piece, $box],
            'factor 1' => [$piece, ['factor' => 1] + $box],
            'decimal factor' => [$piece, ['factor' => 2.5] + $box],
            'same factor' => [$piece, $box, ['unit_id' => $bag, 'factor' => 10]],
            'same unit' => [$piece, $box, ['factor' => 20] + $box],
            'four units' => [...$three, ['unit_id' => $this->unitId('كرتونة'), 'factor' => 100]],
            'unknown unit' => [$piece, ['unit_id' => 9999] + $box],
            'barcode of another product' => [$piece, ['barcode' => 'TAKEN'] + $box],
            'barcode of another unit' => [$piece, ['barcode' => "BOX-{$other->id}"] + $box],
            'own product barcode' => [$piece, ['barcode' => 'OWN'] + $box],
            'negative price' => [$piece, ['first_price' => -1] + $box],
        ];
        $this->actingAsUser($this->superAdmin());
        foreach ($bad as $name => $units) {
            $response = $this->patchJson("/api/v1/products/{$product->id}", ['units' => $units]);
            $this->assertSame([422, 'validation_failed'], [$response->status(), $response->json('data.error_code')], $name);
            $this->assertSame(0, $product->units()->count(), $name);
        }

        $this->patchJson("/api/v1/products/{$product->id}", ['units' => $three])->assertOk()->assertJsonCount(3, 'data.units');
        // باركود العلبة محجوز لباقي المنتجات كمان
        $this->assertEnvelope($this->patchJson("/api/v1/products/{$product->id}", ['barcode' => "BOX-{$other->id}"]), false, 422, 'validation_failed');
        // سعرين مختلفين للوحدة الأساسية بنفس الطلب
        $this->assertEnvelope($this->patchJson("/api/v1/products/{$product->id}", ['first_price' => 5, 'units' => [['first_price' => 6] + $piece]]), false, 422, 'validation_failed');
    }

    public function test_base_unit_price_is_the_product_price(): void
    {
        $product = $this->product();
        $this->patchJson("/api/v1/products/{$product->id}", ['units' => $this->units(piece: ['first_price' => 1.5])])->assertOk()
            ->assertJsonPath('data.prices.first.usd', 1.5)->assertJsonPath('data.units.0.prices.first.usd', 1.5);
        $this->patchJson("/api/v1/products/{$product->id}", ['first_price' => 2])->assertOk()
            ->assertJsonPath('data.units.0.prices.first.usd', 2.0)->assertJsonPath('data.units.1.prices.first.usd', 9.0);
    }

    public function test_updates_keep_what_was_not_sent_and_removing_a_unit_frees_its_barcode(): void
    {
        $product = $this->product(box: ['first_max_discount_percent' => 5]);
        $box = $this->box($product);

        // لوحة ما بتعرف الوحدات: PUT بدون units
        $this->actingAsUser($this->admin())->putJson("/api/v1/products/{$product->id}", [
            'name' => 'كمامات', 'barcode' => $product->barcode, 'first_price' => 1, 'second_price' => 1.2, 'min_stock_alert' => 1, 'is_active' => true,
        ])->assertOk()->assertJsonCount(2, 'data.units');

        // أدمن بيعدّل السعر: نسبة الخصم والباركود بيضلوا، والمعرّف نفسه
        $this->patchJson("/api/v1/products/{$product->id}", ['units' => $this->units(['first_price' => 8])])->assertOk()
            ->assertJsonPath('data.units.1.id', $box->id)->assertJsonPath('data.units.1.barcode', "BOX-{$product->id}")
            ->assertJsonPath('data.units.1.first_max_discount_percent', 5)->assertJsonPath('data.units.1.min_prices.first.usd', 7.6);

        $this->patchJson("/api/v1/products/{$product->id}", ['units' => []])->assertOk()->assertJsonPath('data.units', []);
        $this->getJson("/api/v1/products/barcode/BOX-{$product->id}")->assertNotFound();
        $this->patchJson('/api/v1/products/'.$this->testProduct()->id, ['barcode' => "BOX-{$product->id}"])->assertOk();
    }

    public function test_the_base_unit_is_locked_while_there_is_stock(): void
    {
        $product = $this->product();
        $changed = [['unit_id' => $this->unitId('زوج'), 'factor' => 1, 'is_base' => true]];
        $this->assertEnvelope($this->patchJson("/api/v1/products/{$product->id}", ['units' => $changed]), false, 422, 'base_unit_locked');

        $product->update(['stock_quantity' => 0]);
        $this->patchJson("/api/v1/products/{$product->id}", ['units' => $changed])->assertOk()->assertJsonPath('data.units.0.name', 'زوج');
    }

    public function test_max_discount_of_a_unit_is_for_super_admin_only(): void
    {
        $product = $this->product();
        $body = ['units' => $this->units(['first_max_discount_percent' => 50])];
        $this->assertEnvelope($this->actingAsUser($this->admin())->patchJson("/api/v1/products/{$product->id}", $body), false, 403, 'forbidden');
        $this->assertEnvelope($this->actingAsUser($this->worker())->patchJson("/api/v1/products/{$product->id}", ['units' => $this->units()]), false, 403, 'forbidden');
    }

    public function test_changing_the_price_currency_converts_the_unit_prices(): void
    {
        $product = $this->product();
        $this->patchJson("/api/v1/products/{$product->id}", ['price_currency' => 'syp'])->assertOk()
            ->assertJsonPath('data.units.1.prices.first', ['usd' => 9.0, 'syp' => 1350]);
        $this->postJson('/api/v1/exchange-rates', ['usd_to_syp' => 100])->assertCreated();
        $this->getJson("/api/v1/products/{$product->id}")->assertJsonPath('data.units.1.prices.first', ['usd' => 13.5, 'syp' => 1350]);

        // اللوحة بترجّع نفس الدولار يلي شافته: الليرة ما بتتغير
        $this->patchJson("/api/v1/products/{$product->id}", [
            'price_currency' => 'usd', 'first_price' => 1.5, 'second_price' => 1.8, 'units' => $this->units(['first_price' => 13.5, 'second_price' => 16.5]),
        ])->assertOk()->assertJsonPath('data.price_currency', 'syp')->assertJsonPath('data.units.1.prices.first.syp', 1350);
    }

    public function test_barcode_returns_the_matched_unit(): void
    {
        $product = $this->product();
        $this->actingAsUser($this->worker());
        $get = fn (string $code) => $this->getJson("/api/v1/products/barcode/{$code}")->assertOk()->assertJsonPath('data.id', $product->id);

        $get("BOX-{$product->id}")->assertJsonPath('data.matched_unit.name', 'علبة')->assertJsonPath('data.matched_unit.factor', 10);
        $get($product->barcode)->assertJsonPath('data.matched_unit.name', 'قطعة');
        $this->postJson('/api/v1/products/identify', ['barcode' => "BOX-{$product->id}"])->assertOk()->assertJsonPath('data.matched_unit.name', 'علبة');

        $plain = $this->testProduct(['barcode' => 'PLAIN']);
        $this->getJson('/api/v1/products/barcode/PLAIN')->assertOk()->assertJsonPath('data.id', $plain->id)->assertJsonPath('data.matched_unit', null);
    }

    // ---------- البيع ----------

    public function test_worker_and_admin_sell_a_box_and_loose_pieces_of_the_same_product(): void
    {
        foreach ([$this->worker(), $this->admin()] as $user) {
            $product = $this->product();
            $id = $this->draft($user);
            $this->add($id, $product, ['quantity' => 2])->assertCreated()->assertJsonPath('data.items.0.unit_name', 'قطعة');
            $response = $this->add($id, $product, ['product_unit_id' => $this->box($product)->id])->assertCreated();
            $this->add($id, $product, ['quantity' => 1])->assertCreated()->assertJsonCount(2, 'data.items')->assertJsonPath('data.items.0.quantity', 3);

            $response->assertJsonPath('data.items.1.product_unit_id', $this->box($product)->id)->assertJsonPath('data.items.1.unit_name', 'علبة')
                ->assertJsonPath('data.items.1.unit_factor', 10)->assertJsonPath('data.items.1.quantity', 1)->assertJsonPath('data.items.1.base_quantity', 10)
                ->assertJsonPath('data.items.1.adjusted_unit_price', ['usd' => 9.0, 'syp' => 1350]);
            $this->assertStock(30, $product);
            $this->postJson("/api/v1/invoices/{$id}/finalize", ['payment_mode' => 'full'])->assertOk()->assertJsonPath('data.totals.adjusted.usd', 12.0);
        }
    }

    public function test_one_request_sale_takes_both_units_but_not_the_same_unit_twice(): void
    {
        $product = $this->product();
        $box = $this->box($product)->id;
        $post = fn (array $lines) => $this->actingAsUser($this->worker())->postJson('/api/v1/invoices', [
            'items' => array_map(fn (array $l) => $l + ['product_id' => $product->id, 'quantity' => 1], $lines), 'payment_mode' => 'full',
        ]);

        foreach ([[['product_unit_id' => $box], ['product_unit_id' => $box]], [[], []], [[], ['product_unit_id' => $this->base($product)->id]]] as $lines) {
            $response = $this->assertEnvelope($post($lines), false, 422, 'validation_failed');
            $this->assertArrayHasKey('items.1.product_id', $response->json('data.errors'));
        }
        $post([['product_unit_id' => $box], []])->assertCreated()->assertJsonPath('data.totals.adjusted.usd', 10.0);
        $this->assertStock(32, $product);
        $this->assertEnvelope($post([['product_unit_id' => $this->box($this->product())->id]]), false, 422, 'validation_failed');
    }

    public function test_box_barcode_adds_a_box(): void
    {
        $product = $this->product();
        $id = $this->draft();
        $this->postJson("/api/v1/invoices/{$id}/items", ['barcode' => "BOX-{$product->id}"])->assertCreated()->assertJsonPath('data.items.0.unit_name', 'علبة');
        $this->assertStock(33, $product);

        $response = $this->postJson("/api/v1/invoices/{$id}/scan", ['barcode' => "BOX-{$product->id}"])->assertCreated()->assertJsonPath('data.invoice.items.0.quantity', 2);
        $this->assertStringContainsString('خصم 10 من المخزون', $response->json('message'));
        $this->postJson("/api/v1/invoices/{$id}/scan", ['barcode' => $product->barcode])->assertCreated()->assertJsonPath('data.invoice.items.1.unit_name', 'قطعة');
        $this->assertStock(22, $product);
    }

    private ?ProductRecognizerInterface $recognizer = null;

    /** الكنترولر بيضل محفوظ بين طلبات نفس التست، فمنغيّر نفس الكائن */
    private function fakeRecognizer(int $productId, ?string $barcode, float $confidence = 0.99): void
    {
        if ($this->recognizer !== null) {
            [$this->recognizer->id, $this->recognizer->barcode, $this->recognizer->confidence] = [$productId, $barcode, $confidence];

            return;
        }

        $this->app->instance(ProductRecognizerInterface::class, $this->recognizer = new class($productId, $barcode, $confidence) implements ProductRecognizerInterface
        {
            public function __construct(public int $id, public ?string $barcode, public float $confidence) {}

            public function readLabel(UploadedFile $image): LabelReading
            {
                return new LabelReading($this->barcode, []);
            }

            public function identify(UploadedFile $image, array $catalog): RecognitionResult
            {
                return new RecognitionResult($this->id, $this->confidence, $this->barcode, [], 'ok');
            }
        });
    }

    public function test_photo_sells_the_base_unit_unless_the_box_barcode_or_a_unit_is_given(): void
    {
        $product = $this->product();
        $scan = fn (array $body = []) => $this->post('/api/v1/invoices/'.$this->draft().'/scan', $body + ['image' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json']);

        $this->fakeRecognizer($product->id, null);
        $scan()->assertCreated()->assertJsonPath('data.invoice.items.0.unit_name', 'قطعة');
        $scan(['product_unit_id' => $this->box($product)->id])->assertCreated()->assertJsonPath('data.invoice.items.0.unit_name', 'علبة');
        $this->fakeRecognizer($product->id, "BOX-{$product->id}");
        $scan()->assertCreated()->assertJsonPath('data.invoice.items.0.unit_name', 'علبة');

        $this->fakeRecognizer($product->id, null, 0.5);
        $response = $scan()->assertOk();
        $scanId = $response->json('data.scan_id');
        $invoiceId = AiScan::findOrFail($scanId)->invoice_id;
        $this->postJson("/api/v1/invoices/{$invoiceId}/scan/{$scanId}/confirm", ['product_id' => $product->id, 'product_unit_id' => $this->box($product)->id])
            ->assertCreated()->assertJsonPath('data.items.0.unit_name', 'علبة');
    }

    public function test_insufficient_stock_is_compared_in_base_units(): void
    {
        $product = $this->product();
        $id = $this->draft();
        $box = ['product_unit_id' => $this->box($product)->id];

        $response = $this->assertEnvelope($this->add($id, $product, $box + ['quantity' => 5]), false, 422, 'insufficient_stock');
        $this->assertStringContainsString('المتاح: 43 قطعة', $response->json('message'));
        $item = $this->add($id, $product, $box + ['quantity' => 4])->assertCreated()->json('data.items.0.id');
        $this->assertEnvelope($this->patchJson("/api/v1/invoices/{$id}/items/{$item}", ['quantity' => 5]), false, 422, 'insufficient_stock');
        $this->assertStock(3, $product);
        $this->patchJson("/api/v1/invoices/{$id}/items/{$item}", ['quantity' => 1])->assertOk();
        $this->assertStock(33, $product);
    }

    public function test_switching_the_unit_of_a_draft_line(): void
    {
        $product = $this->product();
        $id = $this->draft();
        $box = ['product_unit_id' => $this->box($product)->id];
        $piece = ['product_unit_id' => $this->base($product)->id];
        $item = $this->add($id, $product, ['quantity' => 2, 'adjusted_unit_price' => 1.1])->json('data.items.0.id');
        $patch = fn (array $body) => $this->patchJson("/api/v1/invoices/draft/{$id}/items/{$item}", $body);

        $patch($box)->assertOk()->assertJsonPath('data.items.0.unit_name', 'علبة')->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.adjusted_unit_price.usd', 9.0);
        $this->assertStock(23, $product);
        $patch($piece + ['quantity' => 5, 'price_tier' => 'second'])->assertOk()->assertJsonPath('data.items.0.adjusted_unit_price.usd', 1.2);
        $this->assertStock(38, $product);
        $patch($box + ['quantity' => 1, 'price_tier' => 'first', 'adjusted_unit_price' => 9.5])->assertOk()->assertJsonPath('data.items.0.adjusted_unit_price.usd', 9.5);
        // نفس الوحدة: السعر المعدّل بيضل
        $patch($box + ['quantity' => 2])->assertOk()->assertJsonPath('data.items.0.adjusted_unit_price.usd', 9.5);

        $this->add($id, $product)->assertCreated();
        $this->assertEnvelope($patch($piece), false, 422, 'unit_already_in_invoice');
        $this->assertStock(22, $product);
        $this->assertEnvelope($patch(['product_unit_id' => $this->box($this->product())->id]), false, 422, 'validation_failed');
    }

    public function test_the_unit_of_a_final_invoice_line_cannot_change(): void
    {
        $product = $this->product();
        $invoice = $this->sell($product, [['quantity' => 1]]);
        $url = "/api/v1/invoices/{$invoice->id}/items/{$invoice->items()->value('id')}";
        $this->assertEnvelope($this->patchJson($url, ['product_unit_id' => $this->box($product)->id]), false, 422, 'unit_draft_only');
    }

    public function test_tier_switch_and_new_exchange_rate_use_the_unit_price(): void
    {
        $product = $this->product();
        $id = $this->draft();
        $item = $this->add($id, $product, ['product_unit_id' => $this->box($product)->id])->json('data.items.0.id');

        $this->patchJson("/api/v1/invoices/draft/{$id}/items/{$item}", ['price_tier' => 'second'])->assertJsonPath('data.items.0.adjusted_unit_price.usd', 11.0);
        $this->patchJson("/api/v1/invoices/{$id}", ['price_tier' => 'first'])->assertOk()->assertJsonPath('data.items.0.adjusted_unit_price.usd', 9.0);
        $this->actingAsUser($this->superAdmin())->postJson('/api/v1/exchange-rates', ['usd_to_syp' => 200])->assertCreated();
        $this->getJson("/api/v1/invoices/{$id}")->assertJsonPath('data.items.0.adjusted_unit_price', ['usd' => 9.0, 'syp' => 1800]);
    }

    public function test_min_price_is_per_unit(): void
    {
        // القطعة 10%، والعلبة 20% على السعر الأول وبلا نسبة على الثاني (بتاخد نسبة المنتج)
        $product = $this->product(['first_max_discount_percent' => 10, 'second_max_discount_percent' => 10], ['first_max_discount_percent' => 20]);
        $box = ['product_unit_id' => $this->box($product)->id];

        foreach ([$this->worker(), $this->admin()] as $user) {
            $id = $this->draft($user);
            $response = $this->assertEnvelope($this->add($id, $product, $box + ['adjusted_unit_price' => 7.19]), false, 422, 'below_min_price');
            $this->assertStringContainsString('«كمامات (علبة)»', $response->json('message'));
            $this->assertStringContainsString('$7.20', $response->json('message'));
            $item = $this->add($id, $product, $box + ['adjusted_unit_price' => 7.2])->assertCreated()->json('data.items.0.id');
            $this->assertEnvelope($this->add($id, $product, ['adjusted_unit_price' => 0.89]), false, 422, 'below_min_price');
            $this->assertEnvelope($this->patchJson("/api/v1/invoices/{$id}/items/{$item}", ['price_tier' => 'second', 'adjusted_unit_price' => 9.89]), false, 422, 'below_min_price');
            $this->patchJson("/api/v1/invoices/{$id}/items/{$item}", ['price_tier' => 'second', 'adjusted_unit_price' => 9.9])->assertOk();
            $this->postJson("/api/v1/invoices/{$id}/finalize", ['payment_mode' => 'full'])->assertOk();
        }

        // finalize بيفحص حد العلبة كمان
        $id = $this->draft($this->worker());
        $this->add($id, $product, $box + ['adjusted_unit_price' => 7.2])->assertCreated();
        $this->box($product)->update(['first_max_discount_percent' => 10]);
        $this->assertEnvelope($this->postJson("/api/v1/invoices/{$id}/finalize", ['payment_mode' => 'full']), false, 422, 'below_min_price');
    }

    public function test_below_cost_uses_the_cost_of_the_unit(): void
    {
        $product = $this->product();
        $box = ['product_unit_id' => $this->box($product)->id];
        $id = $this->draft();
        $this->assertEnvelope($this->add($id, $product, $box + ['adjusted_unit_price' => 4.99]), false, 422, 'below_cost');
        $item = $this->add($id, $product, $box + ['adjusted_unit_price' => 5])->assertCreated()->json('data.items.0.id');
        $this->assertEnvelope($this->patchJson("/api/v1/invoices/{$id}/items/{$item}", ['adjusted_unit_price' => 4.99]), false, 422, 'below_cost');
        $this->assertEnvelope($this->actingAsUser($this->admin())->putJson("/api/v1/invoices/{$id}/prices", ['items' => [['id' => $item, 'adjusted_unit_price' => 4.99]]]), false, 422, 'below_cost');
    }

    // ---------- رجوع المخزون ----------

    public function test_stock_43_sell_one_box_33_return_it_43(): void
    {
        $product = $this->product();
        $invoice = $this->sell($product, [['product_unit_id' => $this->box($product)->id, 'quantity' => 1]]);
        $this->assertStock(33, $product);

        $return = fn (int $quantity) => $this->actingAsUser($this->admin())->postJson("/api/v1/invoices/{$invoice->id}/returns", ['items' => [
            ['invoice_item_id' => $invoice->items()->value('id'), 'quantity' => $quantity],
        ]]);
        $this->assertEnvelope($return(2), false, 422, 'return_quantity_exceeded');
        $return(1)->assertCreated()->assertJsonPath('data.items.0.unit_name', 'علبة')->assertJsonPath('data.items.0.unit_factor', 10)
            ->assertJsonPath('data.items.0.base_quantity', 10)->assertJsonPath('data.total.usd', 9.0);
        $this->assertStock(43, $product);
    }

    public function test_a_new_factor_never_touches_the_old_invoice_or_its_return(): void
    {
        $product = $this->product();
        $boxId = $this->box($product)->id;
        $invoice = $this->sell($product, [['product_unit_id' => $boxId, 'quantity' => 2]]);
        $draft = $this->draft();
        $line = $this->add($draft, $product, ['product_unit_id' => $boxId])->json('data.items.0.id');
        $this->assertStock(13, $product);

        $this->actingAsUser($this->superAdmin())->patchJson("/api/v1/products/{$product->id}", ['units' => $this->units(['factor' => 12, 'first_price' => 10])])->assertOk();
        $this->getJson("/api/v1/invoices/{$invoice->id}")->assertJsonPath('data.items.0.unit_factor', 10)->assertJsonPath('data.totals.adjusted.usd', 18.0);
        $this->postJson("/api/v1/invoices/{$invoice->id}/returns", ['items' => [['invoice_item_id' => $invoice->items()->value('id'), 'quantity' => 1]]])->assertCreated();
        $this->assertStock(23, $product);

        // المسودة: السطر القديم على معامله، والعلبة الجديدة سطر لحالها
        $this->actingAsUser($this->worker());
        $this->add($draft, $product, ['product_unit_id' => $boxId])->assertCreated()->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.unit_factor', 10)->assertJsonPath('data.items.1.unit_factor', 12);
        $this->assertStock(11, $product);
        // ما منحط سعر علبة الـ 12 على علبة الـ 10
        $this->assertEnvelope($this->patchJson("/api/v1/invoices/draft/{$draft}/items/{$line}", ['price_tier' => 'second']), false, 422, 'unit_changed');
        $this->postJson("/api/v1/invoices/{$draft}/cancel")->assertOk();
        $this->assertStock(33, $product);
    }

    public function test_deleting_cancelling_and_expiring_give_back_the_whole_box(): void
    {
        $product = $this->product();
        $box = ['product_unit_id' => $this->box($product)->id];

        $id = $this->draft();
        $item = $this->add($id, $product, $box)->json('data.items.0.id');
        $this->deleteJson("/api/v1/invoices/{$id}/items/{$item}")->assertOk();
        $this->assertStock(43, $product);

        $this->add($id, $product, $box)->assertCreated();
        $this->postJson("/api/v1/invoices/{$id}/cancel")->assertOk();
        $this->assertStock(43, $product);

        $this->add($id = $this->draft(), $product, $box)->assertCreated();
        $this->assertStock(33, $product);
        Invoice::whereKey($id)->update(['expires_at' => now()->subMinute()]);
        app(InvoiceService::class)->expireDueDrafts();
        $this->assertStock(43, $product);
    }

    public function test_the_replacement_invoice_keeps_the_unit(): void
    {
        $product = $this->product();
        $invoice = $this->sell($product, [['product_unit_id' => $this->box($product)->id, 'quantity' => 3], ['quantity' => 2]]);
        $this->assertStock(11, $product);
        $boxLine = $invoice->items()->where('unit_factor', 10)->value('id');

        $new = $this->actingAsUser($this->admin())->postJson("/api/v1/invoices/{$invoice->id}/reissue", ['items' => [['invoice_item_id' => $boxLine, 'quantity' => 1]]])
            ->assertCreated()->assertJsonPath('data.items.0.unit_name', 'علبة')->assertJsonPath('data.items.0.unit_factor', 10)->assertJsonPath('data.items.0.quantity', 2)->json('data');
        $this->assertStock(21, $product);
        $this->postJson("/api/v1/invoices/{$new['id']}/returns", ['items' => [['invoice_item_id' => $new['items'][0]['id'], 'quantity' => 2]]])->assertCreated();
        $this->assertStock(41, $product);
    }

    public function test_return_by_barcode_picks_the_line_of_its_unit_and_a_product_id_can_be_ambiguous(): void
    {
        $product = $this->product();
        $invoice = $this->sell($product, [['quantity' => 3], ['product_unit_id' => $this->box($product)->id, 'quantity' => 2]]);
        $this->fakeRecognizer($product->id, null);
        $this->actingAsUser($this->admin());
        $return = fn (array $line) => $this->postJson("/api/v1/invoices/{$invoice->id}/returns", ['items' => [$line + ['quantity' => 1]]]);

        $this->assertEnvelope($return(['product_id' => $product->id]), false, 422, 'return_line_ambiguous');
        $return(['barcode' => "BOX-{$product->id}"])->assertCreated()->assertJsonPath('data.items.0.unit_name', 'علبة');
        $return(['barcode' => $product->barcode])->assertCreated()->assertJsonPath('data.items.0.unit_name', 'قطعة');
        $this->assertStock(31, $product);

        $scan = fn (array $body) => $this->post("/api/v1/invoices/{$invoice->id}/returns/scan", $body, ['Accept' => 'application/json']);
        $scan(['barcode' => "BOX-{$product->id}"])->assertCreated();
        $this->assertStock(41, $product);
        $scan(['image' => UploadedFile::fake()->image('a.jpg')])->assertOk()->assertJsonPath('data.result', 'needs_confirmation')
            ->assertJsonPath('data.candidate_items.0.unit_name', 'قطعة');

        // انباعت علب بس: باركود القطعة ما إلو سطر
        $boxes = $this->sell($product, [['product_unit_id' => $this->box($product)->id, 'quantity' => 1]]);
        $this->assertEnvelope($this->postJson("/api/v1/invoices/{$boxes->id}/returns", ['items' => [['barcode' => $product->barcode, 'quantity' => 1]]]), false, 422, 'item_not_in_invoice');
        $this->postJson("/api/v1/invoices/{$boxes->id}/returns", ['items' => [['product_id' => $product->id, 'quantity' => 1]]])->assertCreated();
    }

    public function test_lines_sold_before_units_were_defined_count_as_base_units(): void
    {
        $product = $this->testProduct(['barcode' => 'OLD', 'stock_quantity' => 43]);
        $invoice = $this->sell($product, [['quantity' => 3]]);
        $draft = $this->draft();
        $this->add($draft, $product, ['quantity' => 2])->assertCreated();
        $this->actingAsUser($this->superAdmin())->patchJson("/api/v1/products/{$product->id}", ['units' => $this->units()])->assertOk();

        $this->postJson("/api/v1/invoices/{$invoice->id}/returns", ['items' => [['barcode' => 'OLD', 'quantity' => 3]]])->assertCreated();
        $this->add($draft, $product)->assertCreated()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.quantity', 3)->assertJsonPath('data.items.0.unit_name', 'قطعة');
        $this->assertStock(40, $product);
    }

    // ---------- الشراء ----------

    public function test_purchase_by_box_adds_base_units_and_sets_the_cost_per_piece(): void
    {
        $product = $this->product();
        $box = $this->box($product);
        $purchase = $this->actingAsUser($this->superAdmin())->postJson('/api/v1/purchases', ['items' => [
            ['product_id' => $product->id, 'product_unit_id' => $box->id, 'quantity' => 2, 'unit_cost' => 6, 'first_price' => 9.5],
            ['barcode' => "BOX-{$product->id}", 'quantity' => 1, 'unit_cost' => 7],
            ['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 0.8],
        ]])->assertCreated()
            ->assertJsonPath('data.items.0.unit_name', 'علبة')->assertJsonPath('data.items.0.unit_factor', 10)->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.base_quantity', 20)->assertJsonPath('data.items.0.unit_cost.usd', 6.0)->assertJsonPath('data.items.0.line_total.usd', 12.0)
            ->assertJsonPath('data.items.1.unit_name', 'علبة')->assertJsonPath('data.items.2.unit_name', 'قطعة')
            ->assertJsonPath('data.total_quantity', 35)->assertJsonPath('data.total.usd', 23.0)->json('data');

        $this->assertStock(78, $product);
        $this->assertSame(0.8, (float) $product->cost_price_usd);
        $this->assertSame([9.5, 1.0], [(float) $box->refresh()->first_price_usd, (float) $product->first_price_usd]);

        $this->postJson("/api/v1/purchases/{$purchase['id']}/cancel")->assertOk();
        $this->assertStock(43, $product);
        $this->assertSame(0.5, (float) $product->cost_price_usd);
    }

    public function test_a_box_can_be_sold_at_exactly_what_it_cost_when_the_piece_cost_does_not_divide(): void
    {
        $product = $this->product(box: ['factor' => 12]);
        $box = ['product_unit_id' => $this->box($product)->id];
        // 20 ÷ 12 = 1.6667، و 1.6667 × 12 = 20.0004
        $this->actingAsUser($this->admin())->postJson('/api/v1/purchases', ['items' => [$box + ['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 20]]])->assertCreated();
        $id = $this->draft();
        $this->add($id, $product, $box + ['adjusted_unit_price' => 20])->assertCreated();
        $this->assertEnvelope($this->add($id, $product, $box + ['adjusted_unit_price' => 19.99]), false, 422, 'below_cost');
    }

    // ---------- التقارير ----------

    public function test_reports_count_base_units_and_real_profit(): void
    {
        $from = now()->addYear();
        $this->travelTo($from);
        $product = $this->product();
        $invoice = $this->sell($product, [['product_unit_id' => $this->box($product)->id, 'quantity' => 3], ['quantity' => 4]], $this->worker());
        $this->actingAsUser($this->superAdmin())->postJson("/api/v1/invoices/{$invoice->id}/returns", [
            'items' => [['invoice_item_id' => $invoice->items()->where('unit_factor', 10)->value('id'), 'quantity' => 1]],
        ])->assertCreated();

        // 2 علبة + 4 قطع = 24 قطعة. الإيراد 22$، التكلفة 12$، الربح 10$
        $row = $this->getJson('/api/v1/reports/top-products?from='.$from->toDateString().'&to='.$from->toDateString())->assertOk()->json('data');
        $row = collect($row['items'] ?? $row['products'] ?? $row)->firstWhere('product_id', $product->id);
        $this->assertSame(24, $row['units_sold']);
        $this->assertEquals([22, 12, 10], [$row['revenue']['usd'], $row['cost']['usd'], $row['profit']['total']['usd']]);
        $this->getJson('/api/v1/reports/daily-sales?date='.$from->toDateString())->assertJsonPath('data.total.units_sold', 24);
    }

    // ---------- الاستيراد ----------

    public function test_saving_a_second_product_keeps_its_unit_ids(): void
    {
        $this->product();
        $product = $this->product();
        $ids = $product->units()->pluck('id')->all();
        $this->patchJson("/api/v1/products/{$product->id}", ['units' => $this->units(['first_price' => 8])])->assertOk()->assertJsonCount(2, 'data.units');
        $this->assertSame($ids, $product->units()->pluck('id')->all());
    }

    public function test_stock_import_counts_base_units(): void
    {
        $product = $this->product();
        $path = $this->makeXlsx([['product_code', 'quantity', 'cost'], [$product->product_code, 57, 0.6]]);
        $this->post('/api/v1/products/import?type=stock', ['file' => new UploadedFile($path, 'stock.xlsx', null, null, true), 'dry_run' => 0], ['Accept' => 'application/json'])->assertOk();
        $this->getJson("/api/v1/products/{$product->id}")->assertJsonPath('data.stock_breakdown.0.qty', 5)->assertJsonPath('data.units.1.prices.cost.usd', 6.0);
    }

    public function test_barcodes_of_a_deleted_product_are_not_found(): void
    {
        $product = $this->product();
        $this->deleteJson("/api/v1/products/{$product->id}")->assertOk();
        $this->getJson("/api/v1/products/barcode/BOX-{$product->id}")->assertNotFound();
    }
}

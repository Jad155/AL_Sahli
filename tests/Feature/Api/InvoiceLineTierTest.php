<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Customer;

/** بند 3 (سعر أول/ثاني لكل سطر) وبند 16 (حذف سطر من المسودة) */
class InvoiceLineTierTest extends ApiTestCase
{
    private function draftWithTwoLines(array $body = []): array
    {
        $a = $this->testProduct(['first_price_usd' => 10, 'second_price_usd' => 8]);
        $b = $this->testProduct(['first_price_usd' => 5, 'second_price_usd' => 4]);
        $draft = $this->actingAsUser($this->worker())->postJson('/api/v1/invoices/draft', $body)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $a->id, 'quantity' => 2])->assertCreated();
        $data = $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $b->id, 'quantity' => 3])->assertCreated()->json('data');

        return [$draft, $data, $a, $b];
    }

    public function test_one_line_can_switch_to_the_second_price_and_totals_follow(): void
    {
        [$draft, $data] = $this->draftWithTwoLines();
        $this->assertSame(['first', 'first'], array_column($data['items'], 'price_tier'));

        $this->patchJson("/api/v1/invoices/draft/{$draft}/items/{$data['items'][1]['id']}", ['price_tier' => 'second'])
            ->assertOk()
            ->assertJsonPath('data.items.0.price_tier', 'first')
            ->assertJsonPath('data.items.0.adjusted_line_total.usd', 20.0)
            ->assertJsonPath('data.items.1.price_tier', 'second')
            ->assertJsonPath('data.items.1.adjusted_line_total.usd', 12.0)
            ->assertJsonPath('data.totals.adjusted.usd', 32.0)
            ->assertJsonPath('data.totals.adjusted.syp', 4800);

        // الرابط القديم كمان
        $this->patchJson("/api/v1/invoices/{$draft}/items/{$data['items'][0]['id']}", ['price_tier' => 'second'])
            ->assertOk()->assertJsonPath('data.totals.adjusted.usd', 28.0);
    }

    public function test_new_lines_start_at_first_price_whatever_the_customer_is(): void
    {
        $customer = Customer::where('price_tier', 'second')->firstOrFail();
        [$draft, $data] = $this->draftWithTwoLines(['customer_id' => $customer->id]);
        $this->assertSame(['first', 'first'], array_column($data['items'], 'price_tier'));

        // تغيير الزبون ما بيغيّر سعر ولا سطر
        $this->patchJson("/api/v1/invoices/{$draft}", ['customer_id' => null])
            ->assertOk()->assertJsonPath('data.totals.adjusted.usd', 35.0);
    }

    public function test_invoice_level_tier_still_sets_every_line(): void
    {
        [$draft] = $this->draftWithTwoLines();

        $response = $this->patchJson("/api/v1/invoices/{$draft}", ['price_tier' => 'second'])
            ->assertOk()->assertJsonPath('data.totals.adjusted.usd', 28.0);
        $this->assertSame(['second', 'second'], array_column($response->json('data.items'), 'price_tier'));
    }

    public function test_line_tier_can_be_sent_when_adding_and_in_the_one_request_sale(): void
    {
        [$draft, , $a] = $this->draftWithTwoLines();
        $c = $this->testProduct();
        $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $c->id, 'quantity' => 1, 'price_tier' => 'second'])
            ->assertCreated()->assertJsonPath('data.items.2.price_tier', 'second')
            ->assertJsonPath('data.items.2.adjusted_unit_price.usd', 8.0);

        $this->postJson('/api/v1/invoices', [
            'payment_mode' => 'full',
            'items' => [
                ['product_id' => $a->id, 'quantity' => 1],
                ['product_id' => $c->id, 'quantity' => 1, 'price_tier' => 'second'],
            ],
        ])->assertCreated()->assertJsonPath('data.totals.adjusted.usd', 18.0)
            ->assertJsonPath('data.items.1.price_tier', 'second');
    }

    public function test_tier_cannot_change_on_a_final_invoice(): void
    {
        $invoice = $this->debtInvoice([['product_id' => $this->testProduct()->id, 'quantity' => 1]]);
        $item = $invoice->items()->value('id');

        $this->assertEnvelope($this->patchJson("/api/v1/invoices/{$invoice->id}", ['price_tier' => 'second']), false, 422, 'price_tier_draft_only');
        $this->assertEnvelope($this->patchJson("/api/v1/invoices/{$invoice->id}/items/{$item}", ['price_tier' => 'second']), false, 422, 'price_tier_draft_only');
        // نفس القيمة الحالية ما بتعمل مشكلة (نموذج انبعت كامل)
        $this->patchJson("/api/v1/invoices/{$invoice->id}", ['price_tier' => 'first', 'notes' => 'x'])->assertOk()->assertJsonPath('data.notes', 'x');
    }

    public function test_wrong_tier_is_refused(): void
    {
        [$draft, $data] = $this->draftWithTwoLines();
        $r = $this->patchJson("/api/v1/invoices/draft/{$draft}/items/{$data['items'][0]['id']}", ['price_tier' => 'third']);
        $this->assertEnvelope($r, false, 422, 'validation_failed');
    }

    public function test_category_key_is_the_main_category_on_lines_and_products(): void
    {
        $dental = Category::where('key', 'dental')->firstOrFail();
        $sub = Category::create(['name' => 'حشوات', 'parent_id' => $dental->id]);
        $product = $this->testProduct(['name' => 'حشوة ضوئية', 'category_id' => $sub->id, 'barcode' => '99887766']);

        $this->actingAsUser($this->worker());
        $this->getJson("/api/v1/products/{$product->id}")->assertJsonPath('data.category_key', 'dental');
        $this->getJson('/api/v1/products/barcode/99887766')->assertJsonPath('data.category_key', 'dental');
        $this->getJson('/api/v1/products?search='.urlencode('حشوة'))->assertJsonPath('data.items.0.category_key', 'dental');
        $this->getJson('/api/v1/products/search?q='.urlencode('حشوة'))->assertJsonPath('data.0.category_key', 'dental');

        $draft = $this->postJson('/api/v1/invoices/draft', [])->json('data.id');
        $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $product->id])
            ->assertJsonPath('data.items.0.category_key', 'dental');
    }

    // 16

    public function test_deleting_a_draft_line_releases_its_stock(): void
    {
        [$draft, $data, $a] = $this->draftWithTwoLines();
        $this->assertSame(98, $a->fresh()->stock_quantity);

        $r = $this->deleteJson("/api/v1/invoices/draft/{$draft}/items/{$data['items'][0]['id']}")
            ->assertOk()->assertJsonPath('data.totals.adjusted.usd', 15.0);
        $this->assertCount(1, $r->json('data.items'));
        $this->assertSame(100, $a->fresh()->stock_quantity);
    }
}

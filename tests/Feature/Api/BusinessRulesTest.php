<?php

namespace Tests\Feature\Api;

use App\Models\Invoice;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

class BusinessRulesTest extends ApiTestCase
{
    private function product(): Product
    {
        return Product::query()->where('is_active', true)->where('stock_quantity', '>', 5)->orderBy('id')->firstOrFail();
    }

    /** فاتورة نهائية مدفوعة بالكامل */
    private function finalInvoice(): Invoice
    {
        $response = $this->actingAsUser($this->superAdmin())->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $this->product()->id, 'quantity' => 1]],
            'payment_mode' => 'full',
        ]);
        $response->assertCreated();

        return Invoice::findOrFail($response->json('data.id'));
    }

    public function test_invalid_credentials(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'superadmin@example.com',
            'password' => 'wrong-password',
        ]);

        $this->assertEnvelope($response, false, 401, 'invalid_credentials');
        $response->assertExactJson([
            'success' => false,
            'code' => 401,
            'message' => 'بيانات الدخول غير صحيحة.',
            'data' => ['error_code' => 'invalid_credentials'],
        ]);
    }

    public function test_insufficient_stock_is_keyed_to_the_item_field(): void
    {
        $ok = $this->product();
        $short = Product::query()->where('is_active', true)->where('id', '!=', $ok->id)->orderBy('id')->firstOrFail();
        $tooMany = $short->stock_quantity + 1;

        $response = $this->actingAsUser($this->worker())->postJson('/api/v1/invoices', [
            'items' => [
                ['product_id' => $ok->id, 'quantity' => 1],
                ['product_id' => $short->id, 'quantity' => $tooMany],
            ],
            'payment_mode' => 'full',
        ]);

        $this->assertEnvelope($response, false, 422, 'insufficient_stock');
        $response->assertJsonPath('message', "المخزون غير كافٍ للمنتج «{$short->name}» (المتاح: {$short->stock_quantity}).");
        $response->assertJsonPath('data.errors', ['items.1.quantity' => ["المتاح: {$short->stock_quantity}"]]);

        // ولا شي انخصم من المخزون (transaction)
        $this->assertSame($ok->stock_quantity, $ok->fresh()->stock_quantity);
    }

    public function test_insufficient_stock_on_single_item_uses_quantity_field(): void
    {
        $draft = $this->actingAsUser($this->worker())->postJson('/api/v1/invoices/draft', [])->json('data.id');
        $product = $this->product();

        $response = $this->postJson("/api/v1/invoices/{$draft}/items", [
            'product_id' => $product->id,
            'quantity' => $product->stock_quantity + 10,
        ]);

        $this->assertEnvelope($response, false, 422, 'insufficient_stock');
        $response->assertJsonPath('data.errors.quantity.0', "المتاح: {$product->stock_quantity}");
    }

    public function test_below_cost_for_worker_has_no_figures(): void
    {
        $product = $this->product();
        $below = round((float) $product->cost_price_usd / 2, 2);

        $response = $this->actingAsUser($this->worker())->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'adjusted_unit_price' => $below]],
            'payment_mode' => 'full',
        ]);

        $this->assertEnvelope($response, false, 422, 'below_cost');
        $this->assertDoesNotMatchRegularExpression('/[0-9٠-٩]/u', $response->json('message'));
        $this->assertDoesNotMatchRegularExpression('/[0-9٠-٩]/u', $response->json('data.errors')['items.0.adjusted_unit_price'][0]);
    }

    public function test_below_cost_on_item_price_edit(): void
    {
        $draft = $this->actingAsUser($this->admin())->postJson('/api/v1/invoices/draft', [])->json('data.id');
        $product = $this->product();
        $item = $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $product->id, 'quantity' => 1])
            ->json('data.items.0.id');

        $response = $this->patchJson("/api/v1/invoices/{$draft}/items/{$item}", ['adjusted_unit_price' => 0.01]);

        $this->assertEnvelope($response, false, 422, 'below_cost');
        $response->assertJsonPath('data.errors.adjusted_unit_price.0', $response->json('message'));
    }

    public function test_super_admin_may_sell_below_cost(): void
    {
        $product = $this->product();

        $response = $this->actingAsUser($this->superAdmin())->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'adjusted_unit_price' => 0.01]],
            'payment_mode' => 'full',
        ]);

        $this->assertEnvelope($response, true, 201);
    }

    public function test_customer_required_for_debt_without_customer(): void
    {
        $response = $this->actingAsUser($this->worker())->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $this->product()->id, 'quantity' => 1]],
            'payment_mode' => 'debt',
        ]);

        $this->assertEnvelope($response, false, 422, 'customer_required');
        $response->assertJsonPath('message', 'اربط الفاتورة بزبون قبل البيع بالدين أو بدفعة جزئية.');
        $response->assertJsonPath('data.errors.customer_id.0', 'اربط الفاتورة بزبون قبل البيع بالدين أو بدفعة جزئية.');
    }

    public function test_return_window_closed(): void
    {
        $invoice = $this->finalInvoice();
        $invoice->forceFill(['finalized_at' => now()->subDays(40)])->save();
        $itemId = $invoice->items()->value('id');

        $payload = ['items' => [['invoice_item_id' => $itemId, 'quantity' => 1]], 'settlement' => 'refund'];

        $response = $this->actingAsUser($this->admin())->postJson("/api/v1/invoices/{$invoice->id}/returns", $payload);
        $this->assertEnvelope($response, false, 422, 'return_window_closed');

        // الأدمن ما بيقدر يتجاوز المدة
        $response = $this->postJson("/api/v1/invoices/{$invoice->id}/returns", $payload + ['override_window' => true]);
        $this->assertEnvelope($response, false, 422, 'return_window_closed');

        // السوبر أدمن بيقدر
        $response = $this->actingAsUser($this->superAdmin())
            ->postJson("/api/v1/invoices/{$invoice->id}/returns", $payload + ['override_window' => true]);
        $this->assertEnvelope($response, true, 201);
    }

    public function test_draft_not_found_when_finalizing_a_non_draft(): void
    {
        $invoice = $this->finalInvoice();

        $response = $this->postJson("/api/v1/invoices/{$invoice->id}/finalize", ['payment_mode' => 'full']);

        $this->assertEnvelope($response, false, 404, 'draft_not_found');
    }

    public function test_product_not_found_by_barcode_on_identify_and_cart(): void
    {
        $this->actingAsUser($this->worker());

        $response = $this->postJson('/api/v1/products/identify', ['barcode' => '0000000000000']);
        $this->assertEnvelope($response, false, 404, 'product_not_found');
        $response->assertJsonPath('message', 'لا يوجد منتج بالباركود 0000000000000.');

        $draft = $this->postJson('/api/v1/invoices/draft', [])->json('data.id');
        $response = $this->postJson("/api/v1/invoices/{$draft}/items", ['barcode' => '0000000000000', 'quantity' => 1]);
        $this->assertEnvelope($response, false, 404, 'product_not_found');
        $response->assertJsonPath('message', 'لا يوجد منتج بهذا الباركود.');
    }

    public function test_service_busy_when_gemini_is_down(): void
    {
        config([
            'ai.driver' => 'gemini',
            'ai.drivers.gemini.api_key' => 'test-key',
            'ai.drivers.gemini.retries' => 1,
            'ai.drivers.gemini.retry_delay_ms' => 0,
            'ai.drivers.gemini.fallback_models' => '',
        ]);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['error' => ['code' => 503, 'message' => 'overloaded']], 503)]);

        $response = $this->actingAsUser($this->worker())->post('/api/v1/products/identify', [
            'image' => UploadedFile::fake()->image('product.jpg', 200, 200),
        ]);

        $this->assertEnvelope($response, false, 503, 'service_busy');
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $response->json('message'));
        $response->assertJsonPath('data', ['error_code' => 'service_busy']);
    }
}

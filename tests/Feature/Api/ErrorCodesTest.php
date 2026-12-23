<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Payment;

/** بند 22: كل رفض إلو error_code محدد */
class ErrorCodesTest extends ApiTestCase
{
    public function test_business_refusals_have_specific_codes(): void
    {
        $super = $this->superAdmin();
        $product = $this->testProduct();
        $invoice = $this->debtInvoice([['product_id' => $product->id, 'quantity' => 2]]);
        $url = "/api/v1/invoices/{$invoice->id}";
        $item = $invoice->items()->value('id');
        $check = fn ($r, string $code, int $status = 422) => $this->assertEnvelope($r, false, $status, $code);

        // دفعات
        $check($this->postJson("$url/payments", ['amount' => 999]), 'amount_exceeds_due');
        $check($this->patchJson("$url/payment-status", ['payment_status' => 'unpaid']), 'no_payments');
        $this->postJson("$url/payments", ['amount' => 15])->assertCreated();
        $check($this->postJson("$url/cancel", ['reason' => 'x']), 'invoice_has_payments');
        $check($this->patchJson("$url/items/{$item}", ['quantity' => 1]), 'total_below_paid');
        $check($this->patchJson("$url/items/{$item}", ['price_tier' => 'second']), 'price_tier_draft_only');
        $check($this->patchJson($url, ['customer_id' => $this->customer()->id]), 'customer_change_forbidden');
        $check($this->deleteJson("/api/v1/customers/{$invoice->customer_id}"), 'customer_has_debt');
        $payment = Payment::latest('id')->first();
        $this->postJson("/api/v1/payments/{$payment->id}/void", ['reason' => 'x'])->assertOk();
        $check($this->postJson("/api/v1/payments/{$payment->id}/void", ['reason' => 'x']), 'payment_already_voided');
        $this->patchJson("$url/payment-status", ['payment_status' => 'paid'])->assertOk();
        $check($this->patchJson("$url/payment-status", ['payment_status' => 'paid']), 'already_paid');
        $check($this->postJson("$url/settle"), 'already_paid');

        // مرتجعات
        $check($this->postJson("$url/returns", ['items' => [['invoice_item_id' => $item, 'quantity' => 9]]]), 'return_quantity_exceeded');
        $check($this->postJson("$url/reissue"), 'nothing_to_reissue');
        $this->postJson("$url/returns", ['items' => [['invoice_item_id' => $item, 'quantity' => 1]]])->assertCreated();
        $check($this->patchJson("$url/items/{$item}", ['quantity' => 5]), 'invoice_has_returns');

        // مسودة
        $draft = $this->postJson('/api/v1/invoices/draft', [])->json('data.id');
        $check($this->postJson("/api/v1/invoices/{$draft}/finalize", ['payment_mode' => 'full']), 'invoice_empty');
        $check($this->postJson("/api/v1/invoices/{$draft}/payments", ['amount' => 1]), 'invoice_not_final');
        $inactive = $this->testProduct(['is_active' => false]);
        $check($this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $inactive->id]), 'product_inactive');
        $check($this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $product->id, 'quantity' => 9999]), 'insufficient_stock');

        // فئات ومستخدمين
        $dental = Category::where('key', 'dental')->first();
        $check($this->deleteJson("/api/v1/categories/{$dental->id}"), 'category_protected');
        $human = Category::create(['name' => 'رئيسية', 'parent_id' => null]);
        Category::create(['name' => 'فرعية', 'parent_id' => $human->id]);
        $check($this->deleteJson("/api/v1/categories/{$human->id}"), 'category_not_empty');
        $check($this->patchJson("/api/v1/users/{$super->id}", ['is_active' => false]), 'cannot_change_own_account');
    }

    public function test_refusals_keep_the_field_errors_map(): void
    {
        $invoice = $this->debtInvoice([['product_id' => $this->testProduct()->id, 'quantity' => 1]]);
        $r = $this->postJson("/api/v1/invoices/{$invoice->id}/payments", ['amount' => 999]);
        $this->assertSame([$r->json('message')], $r->json('data.errors.amount'));
    }

    public function test_http_errors_have_codes_too(): void
    {
        $this->actingAsUser($this->superAdmin());
        $this->assertEnvelope($this->deleteJson('/api/v1/exchange-rates'), false, 405, 'method_not_allowed');
        $this->assertEnvelope($this->getJson('/api/v1/nothing-here'), false, 404, 'not_found');
    }

    public function test_no_service_throws_a_generic_validation_error_for_a_business_rule(): void
    {
        // المسموح: طلب ناقص (لا صورة ولا باركود، ولا product_id)
        $allowed = 0;
        foreach (glob(app_path('Services').'/*.php') as $file) {
            preg_match_all("/ValidationException::withMessages\(\s*\[\s*'(\w+)' => '([^']*)/u", file_get_contents($file), $m, PREG_SET_ORDER);
            foreach ($m as [, , $message]) {
                $this->assertMatchesRegularExpression('/^(حدد|أرسل)/u', $message, basename($file));
                $allowed++;
            }
        }
        $this->assertGreaterThan(0, $allowed);
    }
}

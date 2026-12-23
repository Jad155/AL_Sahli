<?php

namespace Tests\Feature\Api;

use App\Models\Payment;

/** بنود 8 (إلغاء النهائية)، 9 (دين بلا زبون)، 10 (بلا دفع جزئي عند البيع)، 18 (سبب ومين وإيمتى) */
class InvoiceRulesTest extends ApiTestCase
{
    // 8

    public function test_only_super_admin_cancels_a_final_invoice_and_must_give_a_reason(): void
    {
        $product = $this->testProduct();
        $invoice = $this->debtInvoice([['product_id' => $product->id, 'quantity' => 5]]);
        $uri = "/api/v1/invoices/{$invoice->id}/cancel";

        $this->assertEnvelope($this->actingAsUser($this->admin())->postJson($uri, ['reason' => 'x']), false, 403, 'forbidden');
        $invoice->update(['seller_id' => $this->worker()->id]);
        $this->assertEnvelope($this->actingAsUser($this->worker())->postJson($uri, ['reason' => 'x']), false, 403, 'forbidden');

        $r = $this->actingAsUser($this->superAdmin())->postJson($uri);
        $this->assertEnvelope($r, false, 422, 'validation_failed');
        $this->assertArrayHasKey('reason', $r->json('data.errors'));
        $this->assertSame(95, $product->fresh()->stock_quantity);

        $this->postJson($uri, ['reason' => 'فاتورة مكررة'])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.history.0.action', 'cancel')
            ->assertJsonPath('data.history.0.reason', 'فاتورة مكررة')
            ->assertJsonPath('data.history.0.user.id', $this->superAdmin()->id);
        $this->assertSame(100, $product->fresh()->stock_quantity);
    }

    // 9

    public function test_unpaid_without_customer_is_refused(): void
    {
        $id = $this->actingAsUser($this->superAdmin())->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $this->testProduct()->id, 'quantity' => 1]], 'payment_mode' => 'full',
        ])->json('data.id');

        $r = $this->patchJson("/api/v1/invoices/{$id}/payment-status", ['payment_status' => 'unpaid', 'reason' => 'غلط']);
        $this->assertEnvelope($r, false, 422, 'customer_required');
        $this->getJson("/api/v1/invoices/{$id}")->assertJsonPath('data.payment.status', 'paid');
    }

    // 10

    public function test_partial_is_refused_at_sale_and_allowed_later(): void
    {
        $body = ['payment_mode' => 'partial', 'paid_amount' => 3];
        $product = $this->testProduct();
        $draft = $this->actingAsUser($this->worker())->postJson('/api/v1/invoices/draft', ['customer_id' => $this->customer()->id])->json('data.id');
        $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $product->id]);

        $r = $this->postJson("/api/v1/invoices/{$draft}/finalize", $body);
        $this->assertEnvelope($r, false, 422, 'validation_failed');
        $this->assertArrayHasKey('payment_mode', $r->json('data.errors'));
        $this->assertEnvelope($this->postJson('/api/v1/invoices', $body + [
            'customer_id' => $this->customer()->id, 'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]), false, 422, 'validation_failed');

        $this->postJson("/api/v1/invoices/{$draft}/finalize", ['payment_mode' => 'debt'])->assertOk();
        $this->actingAsUser($this->admin())->postJson("/api/v1/invoices/{$draft}/payments", ['amount' => 3])->assertCreated();
        $this->getJson("/api/v1/invoices/{$draft}")->assertJsonPath('data.payment.status', 'partial');
    }

    public function test_debt_without_customer_is_refused(): void
    {
        $r = $this->actingAsUser($this->worker())->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $this->testProduct()->id, 'quantity' => 1]], 'payment_mode' => 'debt',
        ]);
        $this->assertEnvelope($r, false, 422, 'customer_required');
    }

    // 18

    public function test_final_edits_and_voids_are_recorded_with_reason_user_and_time(): void
    {
        $invoice = $this->debtInvoice([['product_id' => $this->testProduct()->id, 'quantity' => 2]]);
        $item = $invoice->items()->value('id');
        $super = $this->superAdmin();

        $this->patchJson("/api/v1/invoices/{$invoice->id}/items/{$item}", ['quantity' => 3, 'reason' => 'غلط بالكمية'])->assertOk();
        $this->putJson("/api/v1/invoices/{$invoice->id}/prices", ['items' => [['id' => $item, 'adjusted_unit_price' => 11]], 'reason' => 'سعر خاص'])->assertOk();
        $this->patchJson("/api/v1/invoices/{$invoice->id}", ['notes' => 'ملاحظة', 'reason' => 'توضيح'])->assertOk();
        $extra = $this->postJson("/api/v1/invoices/{$invoice->id}/items", ['product_id' => $this->testProduct()->id, 'reason' => 'نسينا بند'])->assertCreated();
        $this->deleteJson("/api/v1/invoices/{$invoice->id}/items/{$extra->json('data.items.1.id')}", ['reason' => 'زيادة'])->assertOk();
        $this->postJson("/api/v1/invoices/{$invoice->id}/payments", ['amount' => 5])->assertCreated();
        $payment = Payment::latest('id')->first();
        $this->postJson("/api/v1/payments/{$payment->id}/void", ['reason' => 'دفعة غلط'])->assertOk();

        $history = $this->getJson("/api/v1/invoices/{$invoice->id}")->assertOk()->json('data.history');
        $this->assertSame(
            [['payment_void', 'دفعة غلط'], ['edit', 'زيادة'], ['edit', 'نسينا بند'], ['edit', 'توضيح'], ['edit', 'سعر خاص'], ['edit', 'غلط بالكمية']],
            array_map(fn ($h) => [$h['action'], $h['reason']], $history),
        );
        $this->assertSame($payment->id, $history[0]['payment_id']);
        foreach ($history as $h) {
            $this->assertSame($super->id, $h['user']['id']);
            $this->assertNotNull($h['at']);
        }
    }

    public function test_draft_edits_are_not_recorded(): void
    {
        $id = $this->actingAsUser($this->worker())->postJson('/api/v1/invoices/draft', [])->json('data.id');
        $this->postJson("/api/v1/invoices/{$id}/items", ['product_id' => $this->testProduct()->id])
            ->assertCreated()->assertJsonPath('data.history', []);
    }

    public function test_purchase_cancel_keeps_its_reason(): void
    {
        $id = $this->actingAsUser($this->superAdmin())->postJson('/api/v1/purchases', [
            'items' => [['product_id' => $this->testProduct()->id, 'quantity' => 1, 'unit_cost' => 1]],
        ])->json('data.id');

        $this->postJson("/api/v1/purchases/{$id}/cancel", ['reason' => 'مورد غلط'])
            ->assertOk()->assertJsonPath('data.cancel_reason', 'مورد غلط');
    }
}

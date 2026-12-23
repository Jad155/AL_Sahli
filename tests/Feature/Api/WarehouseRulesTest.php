<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Support\SypRounding;

/**
 * تعديلات 2026-12-17:
 * التقريب لأقرب 10 ليرات، الفئات الست، السعر الأول والثاني والتكلفة، صلاحيات الوركر،
 * السعر قبل الزيادة للسوبر أدمن بس، فواتير الشراء، وتعديل الفاتورة النهائية للسوبر أدمن بس.
 */
class WarehouseRulesTest extends ApiTestCase
{
    private function product(): Product
    {
        return Product::query()->where('is_active', true)->where('stock_quantity', '>', 5)->orderBy('id')->firstOrFail();
    }

    /** فاتورة نهائية بسعر مع زيادة (adjusted أعلى من السعر الأصلي) */
    private function finalInvoiceWithIncrease(string $paymentMode = 'full', ?int $customerId = null): Invoice
    {
        $product = $this->product();

        $response = $this->actingAsUser($this->superAdmin())->postJson('/api/v1/invoices', array_filter([
            'customer_id' => $customerId,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'adjusted_unit_price' => (float) $product->first_price_usd + 1]],
            'payment_mode' => $paymentMode,
        ]));
        $response->assertCreated();

        return Invoice::findOrFail($response->json('data.id'));
    }

    // 1) التقريب

    public function test_syp_prices_round_to_nearest_ten(): void
    {
        $this->assertSame(400.0, SypRounding::round(396));
        $this->assertSame(390.0, SypRounding::round(392));
        $this->assertSame(1250.0, SypRounding::round(1248.7));
        $this->assertSame(400.0, SypRounding::round(395)); // 5 وأكثر => لفوق (كانت 395 بتضل 395)
    }

    public function test_product_and_invoice_syp_prices_are_multiples_of_ten(): void
    {
        $product = $this->product();
        $product->update(['first_price_usd' => 2.64]); // 2.64 × 150 = 396

        $response = $this->actingAsUser($this->admin())->getJson("/api/v1/products/{$product->id}");
        $response->assertJsonPath('data.prices.first.syp', 400);

        $invoice = $this->postJson('/api/v1/invoices', [
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'payment_mode' => 'full',
        ]);
        $invoice->assertCreated();
        $invoice->assertJsonPath('data.items.0.adjusted_unit_price.syp', 400);
        $invoice->assertJsonPath('data.totals.adjusted.syp', 1200);
    }

    // 2) الفئات

    public function test_main_categories_are_the_six_new_ones(): void
    {
        $response = $this->actingAsUser($this->worker())->getJson('/api/v1/categories');

        $this->assertEnvelope($response, true, 200);
        $names = collect($response->json('data'))->pluck('name')->all();
        $this->assertSame(['بشري', 'مخابر', 'أسنان', 'صيادلة', 'مشدات', 'أجهزة طبية'], $names);
        $keys = collect($response->json('data'))->pluck('key')->all();
        $this->assertSame(['human', 'labs', 'dental', 'pharmacists', 'braces', 'medical_devices'], $keys);
    }

    public function test_category_key_is_fixed_and_filters_products(): void
    {
        $dental = \App\Models\Category::where('key', 'dental')->firstOrFail();

        // تعديل الاسم ما بيغيّر المفتاح
        $response = $this->actingAsUser($this->superAdmin())->putJson("/api/v1/categories/{$dental->id}", [
            'name' => 'طب أسنان', 'key' => 'hacked', 'sort_order' => 3, 'is_active' => true,
        ]);
        $this->assertEnvelope($response, true, 200);
        $response->assertJsonPath('data.key', 'dental');
        $response->assertJsonPath('data.name', 'طب أسنان');

        // ما بتنحذف
        $this->assertEnvelope($this->deleteJson("/api/v1/categories/{$dental->id}"), false, 422, 'category_protected');

        // فلترة المنتجات بالمفتاح
        $list = $this->actingAsUser($this->worker())->getJson('/api/v1/products?category_key=dental&per_page=50');
        $this->assertPaginatedEnvelope($list);
        $this->assertNotEmpty($list->json('data.items'));
        foreach ($list->json('data.items') as $product) {
            $this->assertSame('dental', $product['category']['key']);
        }

        $none = $this->getJson('/api/v1/products?category_key=nothing');
        $this->assertSame([], $none->json('data.items'));

        $search = $this->getJson('/api/v1/products/search?q=غسول&category_key=dental');
        $this->assertCount(1, $search->json('data'));
    }

    // 3) السعر الأول والثاني والتكلفة

    public function test_product_has_first_second_and_cost_visible_to_super_admin_only(): void
    {
        $product = $this->product();

        $admin = $this->actingAsUser($this->admin())->getJson("/api/v1/products/{$product->id}");
        $this->assertSame(['first', 'second'], array_keys($admin->json('data.prices')));

        $super = $this->actingAsUser($this->superAdmin())->getJson("/api/v1/products/{$product->id}");
        $this->assertSame(['cost', 'first', 'second'], array_keys($super->json('data.prices')));
        $super->assertJsonPath('data.prices.cost.usd', (float) $product->cost_price_usd);
    }

    public function test_create_product_with_first_and_second_price(): void
    {
        $response = $this->actingAsUser($this->admin())->postJson('/api/v1/products', [
            'name' => 'مشد رقبة طبي',
            'category_id' => \App\Models\Category::where('name', 'مشدات')->value('id'),
            'cost_price' => 4, 'first_price' => 7, 'second_price' => 6,
            'initial_stock' => 5,
        ]);

        $this->assertEnvelope($response, true, 201);
        $response->assertJsonPath('data.prices.first.usd', 7.0);
        $response->assertJsonPath('data.prices.second.usd', 6.0);
        $this->assertArrayNotHasKey('cost', $response->json('data.prices'));
        $this->assertSame(4.0, (float) Product::findOrFail($response->json('data.id'))->cost_price_usd);
    }

    public function test_customer_tier_no_longer_sets_the_invoice_price(): void
    {
        $customer = Customer::where('price_tier', 'second')->firstOrFail();
        $product = $this->product();

        $response = $this->actingAsUser($this->worker())->postJson('/api/v1/invoices', [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_mode' => 'full',
        ]);

        $response->assertCreated();
        // السطور الجديدة بتبلّش بالسعر الأول دايماً، والبياع بيبدّل كل سطر لحالو
        $response->assertJsonPath('data.price_tier', 'first');
        $response->assertJsonPath('data.items.0.price_tier', 'first');
        $response->assertJsonPath('data.items.0.adjusted_unit_price.usd', (float) $product->first_price_usd);
    }

    // 4) الوركر: فواتير دين بس، بلا تسديد وبلا مرتجعات

    public function test_worker_creates_debt_invoice_but_cannot_pay_settle_or_return(): void
    {
        $customer = Customer::firstOrFail();

        $response = $this->actingAsUser($this->worker())->postJson('/api/v1/invoices', [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $this->product()->id, 'quantity' => 1]],
            'payment_mode' => 'debt',
        ]);
        $this->assertEnvelope($response, true, 201);
        $response->assertJsonPath('data.payment.status', 'unpaid');

        $id = $response->json('data.id');
        $itemId = $response->json('data.items.0.id');

        $forbidden = [
            ['post', "/api/v1/invoices/{$id}/payments", ['amount' => 1]],
            ['post', "/api/v1/customers/{$customer->id}/payments", ['amount' => 1]],
            ['post', "/api/v1/invoices/{$id}/settle", []],
            ['post', "/api/v1/invoices/{$id}/items/{$itemId}/return", []],
            ['post', "/api/v1/invoices/{$id}/reissue", []],
            ['post', "/api/v1/invoices/{$id}/returns", ['items' => [['invoice_item_id' => $itemId, 'quantity' => 1]]]],
        ];

        foreach ($forbidden as [$method, $uri, $body]) {
            $this->assertEnvelope($this->json($method, $uri, $body), false, 403, 'forbidden');
        }

        $this->assertSame(0.0, (float) Invoice::findOrFail($id)->paid_usd);
    }

    // 5) السعر قبل الزيادة للسوبر أدمن بس

    public function test_admin_sees_only_price_with_increase_and_super_admin_sees_both(): void
    {
        $invoice = $this->finalInvoiceWithIncrease();

        foreach ([$this->admin(), $this->worker()] as $user) {
            $invoice->update(['seller_id' => $user->id]);
            $response = $this->actingAsUser($user)->getJson("/api/v1/invoices/{$invoice->id}");
            $this->assertEnvelope($response, true, 200);
            $this->assertSame(['adjusted'], array_keys($response->json('data.totals')));
            $this->assertArrayNotHasKey('real_unit_price', $response->json('data.items.0'));
            $this->assertArrayNotHasKey('real_line_total', $response->json('data.items.0'));
            $this->assertArrayHasKey('adjusted_unit_price', $response->json('data.items.0'));
        }

        $response = $this->actingAsUser($this->superAdmin())->getJson("/api/v1/invoices/{$invoice->id}");
        $this->assertSame(['real', 'adjusted'], array_keys($response->json('data.totals')));
        $this->assertGreaterThan(
            $response->json('data.items.0.real_unit_price.usd'),
            $response->json('data.items.0.adjusted_unit_price.usd'),
        );

        // القائمة كمان
        $list = $this->actingAsUser($this->admin())->getJson('/api/v1/invoices');
        $this->assertArrayNotHasKey('real', $list->json('data.items.0.totals'));
    }

    // 6) فواتير الشراء

    public function test_admin_creates_purchase_invoice_with_line_prices_and_total(): void
    {
        $product = $this->product();
        $before = $product->stock_quantity;

        $response = $this->actingAsUser($this->admin())->postJson('/api/v1/purchases', [
            'supplier_name' => 'شركة الأمل للتجهيزات الطبية',
            'supplier_invoice_number' => 'A-7781',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 50, 'unit_cost' => 0.5],
                ['barcode' => '6291000000356', 'quantity' => 5, 'unit_cost' => 10, 'first_price' => 16],
            ],
        ]);

        $this->assertEnvelope($response, true, 201);
        $response->assertJsonPath('data.status', 'final');
        $response->assertJsonPath('data.total_quantity', 55);
        $this->assertStringStartsWith('PUR-', $response->json('data.purchase_number'));
        // الأدمن بيدخّل المبالغ بس ما بترجعلو
        $this->assertArrayNotHasKey('total', $response->json('data'));
        $this->assertArrayNotHasKey('unit_cost', $response->json('data.items.0'));
        $this->assertArrayNotHasKey('line_total', $response->json('data.items.0'));

        $product->refresh();
        $this->assertSame($before + 50, $product->stock_quantity);
        $this->assertSame(0.5, (float) $product->cost_price_usd);

        $brace = Product::where('barcode', '6291000000356')->firstOrFail();
        $this->assertSame(10.0, (float) $brace->cost_price_usd);
        $this->assertSame(16.0, (float) $brace->first_price_usd);

        // حركة المخزون مربوطة بفاتورة الشراء
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id, 'quantity' => 50, 'type' => 'purchase', 'source' => 'purchase',
            'purchase_invoice_id' => $response->json('data.id'),
        ]);

        // السوبر أدمن بيشوف المبالغ
        $super = $this->actingAsUser($this->superAdmin())->getJson('/api/v1/purchases/'.$response->json('data.id'));
        $super->assertJsonPath('data.total.usd', 75.0);
        $super->assertJsonPath('data.items.0.unit_cost.usd', 0.5);
        $super->assertJsonPath('data.items.0.line_total.usd', 25.0);
        $super->assertJsonPath('data.items.1.line_total.usd', 50.0);

        $list = $this->getJson('/api/v1/purchases?search=A-7781');
        $this->assertPaginatedEnvelope($list);
        $this->assertCount(1, $list->json('data.items'));
    }

    public function test_purchase_in_syp_converts_to_usd(): void
    {
        $product = $this->product();

        $response = $this->actingAsUser($this->superAdmin())->postJson('/api/v1/purchases', [
            'currency' => 'syp',
            'update_cost_price' => false,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 150]],
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.items.0.unit_cost.usd', 1.0);
        $response->assertJsonPath('data.total.syp', 300);
        $response->assertJsonPath('data.items.0.unit_cost.syp', 150);
        $this->assertSame((float) $product->cost_price_usd, (float) $product->fresh()->cost_price_usd);
    }

    public function test_worker_cannot_use_purchases_and_admin_cannot_cancel(): void
    {
        $this->actingAsUser($this->worker());
        $this->assertEnvelope($this->getJson('/api/v1/purchases'), false, 403, 'forbidden');
        $this->assertEnvelope(
            $this->postJson('/api/v1/purchases', ['items' => [['product_id' => 1, 'quantity' => 1, 'unit_cost' => 1]]]),
            false, 403, 'forbidden'
        );

        $id = $this->actingAsUser($this->admin())->postJson('/api/v1/purchases', [
            'items' => [['product_id' => $this->product()->id, 'quantity' => 1, 'unit_cost' => 1]],
        ])->json('data.id');

        $this->assertEnvelope($this->postJson("/api/v1/purchases/{$id}/cancel"), false, 403, 'forbidden');
    }

    public function test_super_admin_cancels_purchase_and_stock_and_cost_go_back(): void
    {
        $product = $this->product();
        $stock = $product->stock_quantity;
        $cost = (float) $product->cost_price_usd;

        $id = $this->actingAsUser($this->superAdmin())->postJson('/api/v1/purchases', [
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => $cost + 1]],
        ])->json('data.id');

        $response = $this->postJson("/api/v1/purchases/{$id}/cancel");
        $this->assertEnvelope($response, true, 200);
        $response->assertJsonPath('data.status', 'cancelled');

        $product->refresh();
        $this->assertSame($stock, $product->stock_quantity);
        $this->assertSame($cost, (float) $product->cost_price_usd);

        $this->assertEnvelope($this->postJson("/api/v1/purchases/{$id}/cancel"), false, 422, 'purchase_already_cancelled');
    }

    public function test_purchase_validation(): void
    {
        $response = $this->actingAsUser($this->admin())->postJson('/api/v1/purchases', ['items' => []]);
        $this->assertEnvelope($response, false, 422, 'validation_failed');

        $response = $this->postJson('/api/v1/purchases', ['items' => [['product_id' => 1, 'quantity' => 1]]]);
        $this->assertEnvelope($response, false, 422, 'validation_failed');
        $response->assertJsonPath('data.errors', ['items.0.unit_cost' => ['سعر الشراء مطلوب لكل سطر.']]);

        $response = $this->postJson('/api/v1/purchases', ['items' => [['barcode' => '0000000', 'quantity' => 1, 'unit_cost' => 2]]]);
        $this->assertEnvelope($response, false, 404, 'product_not_found');
        $response->assertJsonPath('data.errors', ['items.0.barcode' => ['لا يوجد منتج بهذا الباركود. ضيف المنتج أولاً.']]);
    }

    // 7) تعديل الفاتورة النهائية للسوبر أدمن بس

    public function test_only_super_admin_edits_a_final_invoice(): void
    {
        $invoice = $this->finalInvoiceWithIncrease('full', Customer::firstOrFail()->id);
        $itemId = $invoice->items()->value('id');
        $product = $this->product();

        $edits = [
            ['patch', "/api/v1/invoices/{$invoice->id}", ['notes' => 'تعديل']],
            ['post', "/api/v1/invoices/{$invoice->id}/items", ['product_id' => $product->id, 'quantity' => 1]],
            ['patch', "/api/v1/invoices/{$invoice->id}/items/{$itemId}", ['quantity' => 2]],
            ['delete', "/api/v1/invoices/{$invoice->id}/items/{$itemId}", []],
            ['put', "/api/v1/invoices/{$invoice->id}/prices", ['items' => [['id' => $itemId, 'adjusted_unit_price' => 50]]]],
        ];

        foreach ([$this->admin(), $this->worker()] as $user) {
            $invoice->update(['seller_id' => $user->id]);
            $this->actingAsUser($user);

            foreach ($edits as [$method, $uri, $body]) {
                $response = $this->json($method, $uri, $body);
                $this->assertContains($response->json('data.error_code'), ['invoice_edit_forbidden', 'forbidden'], "{$method} {$uri}");
                $this->assertSame(403, $response->status());
            }
        }

        $this->actingAsUser($this->superAdmin());
        $this->assertEnvelope($this->patchJson("/api/v1/invoices/{$invoice->id}", ['notes' => 'تعديل']), true, 200);
        $this->assertEnvelope($this->patchJson("/api/v1/invoices/{$invoice->id}/items/{$itemId}", ['quantity' => 2]), true, 200);
    }

    public function test_admin_and_worker_still_edit_their_drafts(): void
    {
        foreach ([$this->admin(), $this->worker()] as $user) {
            $draft = $this->actingAsUser($user)->postJson('/api/v1/invoices/draft', [])->json('data.id');
            $item = $this->postJson("/api/v1/invoices/{$draft}/items", ['product_id' => $this->product()->id, 'quantity' => 1]);
            $this->assertEnvelope($item, true, 201);

            $itemId = $item->json('data.items.0.id');
            $this->assertEnvelope($this->patchJson("/api/v1/invoices/{$draft}/items/{$itemId}", ['quantity' => 2]), true, 200);
            $this->assertEnvelope($this->patchJson("/api/v1/invoices/{$draft}", ['notes' => 'سلة']), true, 200);
        }
    }

    // 8) تغيير حالة الدفع (أدمن + سوبر أدمن)

    public function test_admin_marks_debt_invoice_paid_then_back_to_debt(): void
    {
        $invoice = $this->finalInvoiceWithIncrease('debt', Customer::firstOrFail()->id);
        $this->assertSame('unpaid', $invoice->payment_status->value);

        $response = $this->actingAsUser($this->admin())
            ->patchJson("/api/v1/invoices/{$invoice->id}/payment-status", ['payment_status' => 'paid', 'currency' => 'syp']);
        $this->assertEnvelope($response, true, 200);
        $response->assertJsonPath('data.payment.status', 'paid');
        $response->assertJsonPath('data.payment.due.syp', 0);

        $again = $this->patchJson("/api/v1/invoices/{$invoice->id}/payment-status", ['payment_status' => 'paid']);
        $this->assertEnvelope($again, false, 422, 'already_paid');

        $response = $this->patchJson("/api/v1/invoices/{$invoice->id}/payment-status", ['payment_status' => 'unpaid', 'reason' => 'غلط']);
        $this->assertEnvelope($response, true, 200);
        $response->assertJsonPath('data.payment.status', 'unpaid');
        $this->assertSame(0.0, (float) $invoice->fresh()->paid_usd);
    }

    public function test_worker_cannot_change_payment_status(): void
    {
        $invoice = $this->finalInvoiceWithIncrease('debt', Customer::firstOrFail()->id);
        $invoice->update(['seller_id' => $this->worker()->id]);

        $response = $this->actingAsUser($this->worker())
            ->patchJson("/api/v1/invoices/{$invoice->id}/payment-status", ['payment_status' => 'paid']);
        $this->assertEnvelope($response, false, 403, 'forbidden');
    }

    public function test_unpaid_refuses_payment_shared_with_other_invoices(): void
    {
        $customer = Customer::firstOrFail();
        $a = $this->finalInvoiceWithIncrease('debt', $customer->id);
        $b = $this->finalInvoiceWithIncrease('debt', $customer->id);

        // دفعة على حساب الزبون بتتوزع على أكتر من فاتورة
        $this->actingAsUser($this->admin())->postJson("/api/v1/customers/{$customer->id}/payments", [
            'amount' => (float) $a->adjusted_total_usd + (float) $b->adjusted_total_usd + 100,
        ])->assertCreated();

        $response = $this->patchJson("/api/v1/invoices/{$a->id}/payment-status", ['payment_status' => 'unpaid']);
        $this->assertEnvelope($response, false, 422, 'payment_shared');
        $this->assertStringContainsString('موزّعة على فواتير تانية', $response->json('message'));
    }
}

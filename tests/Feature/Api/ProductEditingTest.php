<?php

namespace Tests\Feature\Api;

use App\Models\Category;

/** تعديل المنتج (PATCH) ونقل منتجات كتير لفئة وحدة */
class ProductEditingTest extends ApiTestCase
{
    public function test_patch_changes_only_the_sent_fields(): void
    {
        $sub = Category::create(['name' => 'حشوات', 'parent_id' => Category::where('key', 'dental')->value('id')]);
        $product = $this->testProduct(['description' => 'قديم']);
        $this->actingAsUser($this->superAdmin());

        foreach (['category_id' => $sub->id, 'description' => 'جديد', 'manufacturer' => 'GC', 'barcode' => '5901234123457'] as $field => $value) {
            $this->patchJson("/api/v1/products/{$product->id}", [$field => $value])->assertOk();
            $this->assertEquals($value, $product->fresh()->{$field});
        }
        $this->assertSame([$product->name, '10.0000', '0.1000'], array_values($product->fresh()->only('name', 'first_price_usd', 'cost_price_usd')));
        $this->getJson("/api/v1/products/{$product->id}")->assertJsonPath('data.category_key', 'dental');
    }

    public function test_bulk_moves_products_to_a_category(): void
    {
        $sub = Category::create(['name' => 'حشوات', 'parent_id' => Category::where('key', 'dental')->value('id')]);
        [$a, $b, $c] = [$this->testProduct(), $this->testProduct(), $this->testProduct()];

        $this->actingAsUser($this->superAdmin())->patchJson('/api/v1/products/bulk', ['product_ids' => [$a->id, $b->id], 'category_id' => $sub->id])
            ->assertOk()->assertJsonPath('data.updated_count', 2)->assertJsonPath('data.category.id', $sub->id);

        $this->assertSame([$sub->id, $sub->id, $c->category_id], [$a->fresh()->category_id, $b->fresh()->category_id, $c->fresh()->category_id]);
    }

    public function test_bulk_is_all_or_nothing_and_super_admin_only(): void
    {
        $dental = Category::where('key', 'dental')->value('id');
        $product = $this->testProduct();
        $url = '/api/v1/products/bulk';

        $this->assertEnvelope($this->actingAsUser($this->admin())->patchJson($url, ['product_ids' => [$product->id], 'category_id' => $dental]), false, 403, 'forbidden');
        $this->actingAsUser($this->superAdmin());
        $r = $this->patchJson($url, ['product_ids' => [$product->id, 999999], 'category_id' => $dental]);
        $this->assertEnvelope($r, false, 422, 'validation_failed');
        $this->assertStringContainsString('999999', $r->json('message'));
        $this->assertEnvelope($this->patchJson($url, ['product_ids' => [$product->id], 'category_id' => 999999]), false, 422, 'validation_failed');
        $this->assertEnvelope($this->patchJson($url, ['product_ids' => [], 'category_id' => $dental]), false, 422, 'validation_failed');
        $this->assertSame($product->category_id, $product->fresh()->category_id);
    }
}

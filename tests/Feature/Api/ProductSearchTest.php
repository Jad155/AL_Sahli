<?php

namespace Tests\Feature\Api;

use App\Models\Product;

class ProductSearchTest extends ApiTestCase
{
    private function makeProduct(array $attributes): Product
    {
        return Product::create($attributes + [
            'cost_price_usd' => 1, 'student_price_usd' => 2, 'doctor_price_usd' => 2,
            'pharmacist_price_usd' => 1.5, 'public_price_usd' => 2.5,
            'stock_quantity' => 10, 'min_stock_alert' => 2, 'is_active' => true,
        ]);
    }

    public function test_search_text_is_kept_in_sync_and_hidden(): void
    {
        $product = $this->makeProduct(['name' => 'شراب السعال', 'manufacturer' => 'Pharma', 'barcode' => '111222333']);

        $this->assertStringContainsString('سعال', $product->search_text);

        $product->update(['name' => 'فيتامين سي']);
        $this->assertStringContainsString('فيتامين', $product->fresh()->search_text);
        $this->assertArrayNotHasKey('search_text', $product->toArray());
    }

    public function test_list_search_ignores_hamza_taa_marbuta_and_article(): void
    {
        $product = $this->makeProduct(['name' => 'أسبرين الأطفال', 'barcode' => '900100200']);

        $this->actingAsUser($this->admin());

        foreach (['اسبرين', 'أسبرين اطفال', 'الأسبرين', 'اسبر'] as $term) {
            $ids = collect($this->getJson('/api/v1/products?search='.urlencode($term))->json('data.items'))->pluck('id');
            $this->assertContains($product->id, $ids, "search: {$term}");
        }
    }

    public function test_all_words_must_match(): void
    {
        $this->makeProduct(['name' => 'Panadol Extra 500mg']);
        $this->makeProduct(['name' => 'Panadol Night']);

        $names = collect($this->actingAsUser($this->admin())
            ->getJson('/api/v1/products?search=panadol%20extra')->json('data.items'))->pluck('name');

        $this->assertSame(['Panadol Extra 500mg'], $names->all());
    }

    public function test_exact_barcode_or_code_comes_first(): void
    {
        $this->makeProduct(['name' => 'AAA product 777000111']);
        $exact = $this->makeProduct(['name' => 'ZZZ product', 'barcode' => '777000111', 'product_code' => 'P-77777']);

        $first = $this->actingAsUser($this->admin())
            ->getJson('/api/v1/products/search?q=777000111')->json('data.0.id');

        $this->assertSame($exact->id, $first);

        $byCode = $this->getJson('/api/v1/products/search?q='.urlencode($exact->product_code))->json('data.0.id');
        $this->assertSame($exact->id, $byCode);
    }

    public function test_suggestions_endpoint_shape_limit_and_tier_price(): void
    {
        foreach (range(1, 5) as $i) {
            $this->makeProduct(['name' => "Gauze roll {$i}"]);
        }

        $response = $this->actingAsUser($this->admin())->getJson('/api/v1/products/search?q=gauze&limit=3&price_tier=doctor');

        $this->assertEnvelope($response, true, 200);
        $this->assertCount(3, $response->json('data'));
        $response->assertJsonPath('data.0.price.tier', 'doctor');
        $response->assertJsonPath('data.0.price.usd', 2);
        $this->assertArrayNotHasKey('pagination', $response->json('data'));
        $this->assertArrayNotHasKey('cost', $response->json('data.0.price'));
    }

    public function test_worker_suggestions_hide_inactive_products(): void
    {
        $this->makeProduct(['name' => 'Bandage active']);
        $this->makeProduct(['name' => 'Bandage hidden', 'is_active' => false]);

        $names = collect($this->actingAsUser($this->worker())
            ->getJson('/api/v1/products/search?q=bandage')->json('data'))->pluck('name');

        $this->assertSame(['Bandage active'], $names->all());
    }

    public function test_search_requires_q(): void
    {
        $this->assertEnvelope(
            $this->actingAsUser($this->admin())->getJson('/api/v1/products/search'),
            false, 422, 'validation_failed'
        );
    }
}

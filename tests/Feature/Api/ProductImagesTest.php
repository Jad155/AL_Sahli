<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** بند 15: لحد 6 صور للمنتج */
class ProductImagesTest extends ApiTestCase
{
    private function images(int $count): array
    {
        return array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", 40, 40), range(1, $count));
    }

    private function create(int $count): \Illuminate\Testing\TestResponse
    {
        Storage::fake('public');

        return $this->actingAsUser($this->admin())->post('/api/v1/products', [
            'name' => 'منتج بصور', 'cost_price' => 1, 'first_price' => 3, 'second_price' => 2, 'images' => $this->images($count),
        ]);
    }

    public function test_product_is_created_with_several_images_and_the_first_is_primary(): void
    {
        $data = $this->create(3)->assertCreated()->json('data');
        $this->assertCount(3, $data['images']);
        $this->assertSame([true, false, false], array_column($data['images'], 'is_primary'));
        $this->assertSame($data['images'][0]['url'], $data['image_url']);
        $this->assertCount(3, Storage::disk('public')->allFiles('products'));

        $this->getJson("/api/v1/products/{$data['id']}")->assertJsonCount(3, 'data.images');
    }

    public function test_seventh_image_is_refused_and_nothing_is_stored(): void
    {
        $r = $this->create(7);
        $this->assertEnvelope($r, false, 422, 'too_many_images');
        $this->assertSame([], Storage::disk('public')->allFiles('products'));

        $id = $this->create(5)->assertCreated()->json('data.id');
        $r = $this->post("/api/v1/products/{$id}", ['_method' => 'PATCH', 'images' => $this->images(2)]);
        $this->assertEnvelope($r, false, 422, 'too_many_images');
        $this->post("/api/v1/products/{$id}", ['_method' => 'PATCH', 'images' => $this->images(1)])
            ->assertOk()->assertJsonCount(6, 'data.images')->assertJsonPath('data.name', 'منتج بصور');
    }

    public function test_images_can_be_reordered_and_the_primary_changed(): void
    {
        $data = $this->create(3)->json('data');
        [$a, $b, $c] = array_column($data['images'], 'id');

        $r = $this->patchJson("/api/v1/products/{$data['id']}/images", ['order' => [$c, $a, $b], 'primary_id' => $b])->assertOk();
        $this->assertSame([$c, $a, $b], array_column($r->json('data.images'), 'id'));
        $this->assertSame([false, false, true], array_column($r->json('data.images'), 'is_primary'));
        $this->assertSame($r->json('data.images.2.url'), $r->json('data.image_url'));

        $other = $this->create(1)->json('data.images.0.id');
        $this->assertEnvelope($this->patchJson("/api/v1/products/{$data['id']}/images", ['primary_id' => $other]), false, 422, 'validation_failed');
        $this->assertEnvelope($this->patchJson("/api/v1/products/{$data['id']}/images", ['order' => [$a]]), false, 422, 'validation_failed');
    }

    public function test_deleting_the_primary_image_promotes_the_next_one(): void
    {
        $data = $this->create(2)->json('data');
        [$a, $b] = $data['images'];

        $r = $this->deleteJson("/api/v1/products/{$data['id']}/images/{$a['id']}")->assertOk();
        $this->assertSame([$b['id']], array_column($r->json('data.images'), 'id'));
        $r->assertJsonPath('data.images.0.is_primary', true)->assertJsonPath('data.image_url', $b['url']);
        $this->assertCount(1, Storage::disk('public')->allFiles('products'));

        $this->deleteJson("/api/v1/products/{$data['id']}/images/{$b['id']}")
            ->assertOk()->assertJsonPath('data.image_url', null)->assertJsonPath('data.images', []);

        $other = $this->create(1)->json('data');
        $this->assertEnvelope($this->deleteJson("/api/v1/products/{$data['id']}/images/{$other['images'][0]['id']}"), false, 404, 'not_found');
        $this->actingAsUser($this->worker());
        $this->assertEnvelope($this->deleteJson("/api/v1/products/{$other['id']}/images/{$other['images'][0]['id']}"), false, 403, 'forbidden');
    }

    public function test_old_single_image_field_still_replaces_the_primary(): void
    {
        $data = $this->create(2)->json('data');
        $r = $this->post("/api/v1/products/{$data['id']}", ['_method' => 'PATCH', 'image' => UploadedFile::fake()->image('new.jpg')])->assertOk();

        $r->assertJsonCount(2, 'data.images');
        $this->assertNotSame($data['image_url'], $r->json('data.image_url'));
        $this->assertCount(2, Storage::disk('public')->allFiles('products'));
    }

    public function test_seeded_products_have_their_image_in_the_list(): void
    {
        $product = Product::whereNotNull('image_path')->first();
        $this->actingAsUser($this->worker())->getJson("/api/v1/products/{$product->id}")
            ->assertJsonCount(1, 'data.images')->assertJsonPath('data.images.0.is_primary', true);
    }
}

<?php

namespace Tests\Feature\Api;

use App\Models\Product;

class EnvelopeSuccessTest extends ApiTestCase
{
    public function test_success_single_object(): void
    {
        $product = Product::query()->firstOrFail();

        $response = $this->actingAsUser($this->superAdmin())->getJson("/api/v1/products/{$product->id}");

        $this->assertEnvelope($response, true, 200);
        $response->assertJsonPath('message', 'تم جلب البيانات بنجاح.');
        $response->assertJsonPath('data.id', $product->id);
        $response->assertJsonPath('data.name', $product->name);
    }

    public function test_success_list_has_items_and_pagination(): void
    {
        $response = $this->actingAsUser($this->superAdmin())->getJson('/api/v1/products?per_page=5&page=2');

        $this->assertPaginatedEnvelope($response);
        $response->assertJsonPath('data.pagination.current_page', 2);
        $response->assertJsonPath('data.pagination.per_page', 5);
        $this->assertCount(5, $response->json('data.items'));
    }

    public function test_success_created_returns_201(): void
    {
        $response = $this->actingAsUser($this->worker())->postJson('/api/v1/customers', [
            'name' => 'زبون تجريبي',
            'phone' => '0999111222',
            'price_tier' => 'second',
        ]);

        $this->assertEnvelope($response, true, 201);
        $response->assertJsonPath('data.name', 'زبون تجريبي');
        $response->assertJsonPath('data.price_tier', 'second');
    }

    public function test_success_null_on_logout(): void
    {
        $user = $this->superAdmin();
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withToken($token)->postJson('/api/v1/auth/logout');

        $this->assertEnvelope($response, true, 200);
        $response->assertExactJson([
            'success' => true,
            'code' => 200,
            'message' => 'تم تسجيل الخروج.',
            'data' => null,
        ]);
    }

    public function test_login_success_shape(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'superadmin@example.com',
            'password' => 'password',
        ]);

        $this->assertEnvelope($response, true, 200);
        $response->assertJsonPath('message', 'تم تسجيل الدخول بنجاح.');
        $response->assertJsonPath('data.token_type', 'Bearer');
        $response->assertJsonStructure(['data' => ['token', 'token_type', 'user' => ['id', 'email', 'role']]]);
    }
}

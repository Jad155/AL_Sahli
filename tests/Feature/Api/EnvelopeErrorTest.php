<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Route;
use RuntimeException;

class EnvelopeErrorTest extends ApiTestCase
{
    public function test_validation_failed_has_field_errors_and_first_message(): void
    {
        $response = $this->actingAsUser($this->worker())->postJson('/api/v1/customers', []);

        $this->assertEnvelope($response, false, 422, 'validation_failed');
        $response->assertJsonPath('message', 'اسم الزبون مطلوب.');
        $response->assertJsonPath('data.errors.name.0', 'اسم الزبون مطلوب.');
    }

    public function test_default_validation_messages_are_arabic(): void
    {
        // per_page من غير رسالة مخصّصة => من lang/ar/validation.php
        $response = $this->actingAsUser($this->superAdmin())->postJson('/api/v1/exchange-rates', ['usd_to_syp' => 'abc']);

        $this->assertEnvelope($response, false, 422, 'validation_failed');
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $response->json('message'));
    }

    public function test_unauthenticated_without_token(): void
    {
        $response = $this->getJson('/api/v1/auth/me');

        $this->assertEnvelope($response, false, 401, 'unauthenticated');
        $response->assertExactJson([
            'success' => false,
            'code' => 401,
            'message' => 'انتهت الجلسة، سجّل الدخول مجدداً.',
            'data' => ['error_code' => 'unauthenticated'],
        ]);
    }

    public function test_revoked_token_is_unauthenticated(): void
    {
        $this->withToken('1|not-a-real-token')
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('data.error_code', 'unauthenticated');
    }

    public function test_json_even_without_accept_header(): void
    {
        // كان يرجع 500 (redirect لصفحة login مو موجودة)
        $response = $this->get('/api/v1/auth/me');

        $this->assertEnvelope($response, false, 401, 'unauthenticated');
    }

    public function test_forbidden_for_wrong_role(): void
    {
        $response = $this->actingAsUser($this->worker())->getJson('/api/v1/users');

        $this->assertEnvelope($response, false, 403, 'forbidden');
        $response->assertJsonPath('message', 'ليس لديك صلاحية لتنفيذ هذا الإجراء.');
    }

    public function test_product_not_found_by_id(): void
    {
        $response = $this->actingAsUser($this->worker())->getJson('/api/v1/products/999999');

        $this->assertEnvelope($response, false, 404, 'product_not_found');
        $response->assertExactJson([
            'success' => false,
            'code' => 404,
            'message' => 'المنتج غير موجود.',
            'data' => ['error_code' => 'product_not_found'],
        ]);
    }

    public function test_product_not_found_by_barcode(): void
    {
        $response = $this->actingAsUser($this->worker())->getJson('/api/v1/products/barcode/NO-SUCH-CODE');

        $this->assertEnvelope($response, false, 404, 'product_not_found');
    }

    public function test_generic_not_found_for_other_models_and_routes(): void
    {
        $this->assertEnvelope(
            $this->actingAsUser($this->superAdmin())->getJson('/api/v1/customers/999999'), false, 404, 'not_found'
        )->assertJsonPath('message', 'الزبون غير موجود.');

        $this->assertEnvelope(
            $this->actingAsUser($this->superAdmin())->getJson('/api/v1/invoices/999999'), false, 404, 'not_found'
        )->assertJsonPath('message', 'الفاتورة غير موجودة.');

        $this->assertEnvelope(
            $this->actingAsUser($this->superAdmin())->getJson('/api/v1/invoices/number/INV-NOPE'), false, 404, 'not_found'
        )->assertJsonPath('message', 'لا يوجد فاتورة بهالرقم.');

        $this->assertEnvelope(
            $this->getJson('/api/v1/this-route-does-not-exist'), false, 404, 'not_found'
        )->assertJsonPath('message', 'الرابط المطلوب غير موجود.');
    }

    public function test_draft_not_found_on_sale_cart_routes(): void
    {
        $response = $this->actingAsUser($this->worker())->postJson('/api/v1/invoices/999999/items', [
            'product_id' => 1,
            'quantity' => 1,
        ]);

        $this->assertEnvelope($response, false, 404, 'draft_not_found');
        $response->assertJsonPath('message', 'الفاتورة غير موجودة.');
    }

    public function test_method_not_allowed_keeps_real_status(): void
    {
        $response = $this->actingAsUser($this->superAdmin())->deleteJson('/api/v1/auth/me');

        $this->assertEnvelope($response, false, 405);
        $response->assertJsonPath('data', null);
    }

    public function test_too_many_requests(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'x']);
        }

        $response = $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'x']);

        $this->assertEnvelope($response, false, 429, 'too_many_requests');
        $this->assertNotNull($response->headers->get('Retry-After'));
    }

    public function test_server_error_is_generic_and_hides_exception_details(): void
    {
        config(['app.debug' => true]); // حتى مع debug ما لازم يطلع شي

        Route::middleware('api')->get('api/_test/boom', function () {
            throw new RuntimeException('SQLSTATE[42S02]: secret_table at /var/www/app/Secret.php');
        });

        $response = $this->getJson('/api/_test/boom');

        $this->assertEnvelope($response, false, 500, 'server_error');
        $response->assertExactJson([
            'success' => false,
            'code' => 500,
            'message' => 'حدث خطأ في الخادم، حاول لاحقاً.',
            'data' => ['error_code' => 'server_error'],
        ]);

        $body = $response->getContent();
        foreach (['SQLSTATE', 'secret_table', '/var/www', 'Secret.php', 'RuntimeException', 'trace'] as $leak) {
            $this->assertStringNotContainsString($leak, $body);
        }
    }

    public function test_web_routes_keep_default_behaviour(): void
    {
        $response = $this->get('/this-web-page-does-not-exist');

        $response->assertStatus(404);
        $this->assertStringNotContainsString('"success"', (string) $response->getContent());
    }
}

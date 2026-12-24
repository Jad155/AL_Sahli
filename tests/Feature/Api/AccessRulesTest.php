<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Hash;

/** بنود 2 (CORS)، 6 (أسماء الأسعار)، 7 (إخفاء التكلفة)، 11 و17 (الحسابات)، 19 (تعديل حقل واحد) */
class AccessRulesTest extends ApiTestCase
{
    // 2

    public function test_dashboard_origin_passes_cors_and_others_do_not(): void
    {
        $preflight = fn (string $origin) => $this->call('OPTIONS', '/api/v1/auth/login', server: [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
        ]);
        config(['cors.allowed_origins' => ['http://localhost:5173', 'https://dashboard.example.com']]);

        foreach (['http://localhost:5173', 'https://dashboard.example.com'] as $origin) {
            $r = $preflight($origin);
            $this->assertSame(204, $r->getStatusCode());
            $r->assertHeader('Access-Control-Allow-Origin', $origin);
            $this->assertStringContainsString('POST', $r->headers->get('Access-Control-Allow-Methods'));
            $this->assertStringContainsString('authorization', $r->headers->get('Access-Control-Allow-Headers'));
            $r->assertHeaderMissing('Access-Control-Allow-Credentials');
        }

        $preflight('https://evil.example.com')->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_cors_file_reads_origins_from_the_environment(): void
    {
        $this->assertFileExists(config_path('cors.php'));
        $this->assertSame(['api/*'], config('cors.paths'));

        // القيمة من البيئة، مهما كان مكتوب بملف .env تبع الجهاز
        $env = Env::getRepository();
        $env->clear('CORS_ALLOWED_ORIGINS');
        $env->set('CORS_ALLOWED_ORIGINS', 'http://localhost:5173, https://dashboard.example.com/');
        $this->assertSame(['http://localhost:5173', 'https://dashboard.example.com'], (require config_path('cors.php'))['allowed_origins']);
        $env->clear('CORS_ALLOWED_ORIGINS');

        $this->assertFalse(config('cors.supports_credentials'));
    }

    // 6

    public function test_categories_return_price_labels_and_subcategories_use_the_parents(): void
    {
        $main = collect($this->actingAsUser($this->worker())->getJson('/api/v1/categories?tree=1')->json('data'));
        $labels = $main->mapWithKeys(fn ($c) => [$c['key'] => [$c['first_price_label'], $c['second_price_label']]])->all();
        $this->assertSame([
            'human' => ['طبيب', 'عموم'], 'labs' => ['طبيب', 'عموم'], 'dental' => ['طبيب', 'طالب'],
            'pharmacists' => ['صيدلي', 'عموم'], 'braces' => ['صيدلي', 'عموم'], 'medical_devices' => ['صيدلي', 'عموم'],
        ], $labels);

        $dental = Category::where('key', 'dental')->first();
        $sub = Category::create(['name' => 'حشوات', 'parent_id' => $dental->id]);
        $this->getJson("/api/v1/categories/{$sub->id}")
            ->assertJsonPath('data.first_price_label', 'طبيب')->assertJsonPath('data.second_price_label', 'طالب');
        $this->getJson("/api/v1/categories?parent_id={$dental->id}")
            ->assertJsonPath('data.0.second_price_label', 'طالب')->assertJsonPath('data.0.parent.key', 'dental');
        $this->getJson('/api/v1/categories?tree=1')->assertJsonPath('data.2.subcategories.0.second_price_label', 'طالب');
    }

    public function test_only_super_admin_creates_main_categories_and_sets_labels(): void
    {
        $body = ['name' => 'بيطري', 'first_price_label' => 'طبيب بيطري', 'second_price_label' => 'مربي'];
        $this->assertEnvelope($this->actingAsUser($this->admin())->postJson('/api/v1/categories', $body), false, 403, 'forbidden');
        $this->assertEnvelope($this->postJson('/api/v1/categories', ['name' => 'بيطري']), false, 403, 'forbidden');

        $id = $this->actingAsUser($this->superAdmin())->postJson('/api/v1/categories', $body)
            ->assertCreated()->assertJsonPath('data.first_price_label', 'طبيب بيطري')->json('data.id');
        $this->assertEnvelope($this->postJson('/api/v1/categories', ['name' => 'x', 'first_price_label' => 'أ']), false, 422, 'validation_failed');

        // الأدمن: تصنيف فرعي عادي، وتعديل الاسم بلا الأسماء بيضل محافظ عليها، وتغيير الأسماء ممنوع
        $this->actingAsUser($this->admin());
        $this->postJson('/api/v1/categories', ['name' => 'أدوية بيطرية', 'parent_id' => $id])
            ->assertCreated()->assertJsonPath('data.second_price_label', 'مربي');
        $this->putJson("/api/v1/categories/{$id}", ['name' => 'بيطرة'])
            ->assertOk()->assertJsonPath('data.first_price_label', 'طبيب بيطري');
        $this->assertEnvelope(
            $this->putJson("/api/v1/categories/{$id}", ['name' => 'بيطرة', 'first_price_label' => 'س', 'second_price_label' => 'ص']),
            false, 403, 'forbidden'
        );
    }

    // 7

    public function test_admin_never_receives_cost_or_purchase_amounts(): void
    {
        $product = $this->testProduct(['barcode' => '55667788']);
        $this->actingAsUser($this->admin());
        $created = $this->postJson('/api/v1/purchases', [
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 7.77]],
        ])->assertCreated();
        $id = $created->json('data.id');

        foreach ([$created, $this->getJson("/api/v1/purchases/{$id}"), $this->getJson('/api/v1/purchases')] as $r) {
            $purchase = $r->json('data.items.0.items') !== null || $r->json('data.pagination') ? $r->json('data.items.0') : $r->json('data');
            $this->assertArrayNotHasKey('total', $purchase);
        }
        $this->assertArrayNotHasKey('unit_cost', $created->json('data.items.0'));
        $this->assertArrayNotHasKey('line_total', $created->json('data.items.0'));

        foreach ([$this->admin(), $this->worker()] as $user) {
            $this->actingAsUser($user);
            foreach (["products/{$product->id}", 'products', 'products/barcode/55667788', 'products/search?q=55667788', 'purchases', "purchases/{$id}", 'stock-movements'] as $uri) {
                $json = $this->getJson("/api/v1/{$uri}")->getContent();
                $this->assertDoesNotMatchRegularExpression('/"[a-z_]*cost[a-z_]*"|7\.77|38\.85/', $json, "{$user->role->value} {$uri}");
            }
        }

        $this->actingAsUser($this->superAdmin())->getJson("/api/v1/purchases/{$id}")
            ->assertJsonPath('data.total.usd', 38.85)->assertJsonPath('data.items.0.unit_cost.usd', 7.77);
        $this->getJson("/api/v1/products/{$product->id}")->assertJsonPath('data.prices.cost.usd', 7.77);
    }

    public function test_admin_updates_a_product_without_knowing_its_cost(): void
    {
        $product = $this->testProduct(['cost_price_usd' => 3.21]);
        $body = ['name' => 'اسم جديد', 'first_price' => 12, 'second_price' => 11, 'min_stock_alert' => 2, 'is_active' => true];

        $this->actingAsUser($this->admin())->putJson("/api/v1/products/{$product->id}", $body)
            ->assertOk()->assertJsonPath('data.name', 'اسم جديد');
        $this->assertSame(3.21, (float) $product->fresh()->cost_price_usd);

        $this->putJson("/api/v1/products/{$product->id}", $body + ['cost_price' => 4])->assertOk();
        $this->assertSame(4.0, (float) $product->fresh()->cost_price_usd);
    }

    // 11 + 17

    private function login(User $user, string $password = 'password'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => $password]);
    }

    private function me(string $token): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson('/api/v1/auth/me', ['Authorization' => "Bearer {$token}"]);
    }

    public function test_deactivated_user_is_told_the_account_is_disabled(): void
    {
        $worker = $this->worker();
        $token = $this->login($worker)->assertOk()->json('data.token');
        $this->me($token)->assertOk();
        $super = $this->login($this->superAdmin())->json('data.token');

        $this->app['auth']->forgetGuards();
        $this->patchJson("/api/v1/users/{$worker->id}", ['is_active' => false], ['Authorization' => "Bearer {$super}"])
            ->assertOk()->assertJsonPath('data.is_active', false);

        $this->assertEnvelope($this->me($token), false, 403, 'account_disabled');
        $this->flushHeaders();
        $this->assertEnvelope($this->login($worker), false, 403, 'account_disabled');
        $this->assertEnvelope($this->login($worker, 'wrong-pass'), false, 401, 'invalid_credentials');

        // رجع تفعّل: التوكن القديم بيضل ملغى ولازم يسجّل دخول من جديد
        $worker->refresh()->update(['is_active' => true]);
        $this->assertEnvelope($this->me($token), false, 401, 'unauthenticated');
        $this->flushHeaders();
        $this->login($worker)->assertOk();
    }

    public function test_super_admin_resets_a_password_and_old_tokens_stop_working(): void
    {
        $worker = $this->worker();
        $token = $this->login($worker)->json('data.token');

        $this->actingAsUser($this->admin());
        $this->assertEnvelope($this->putJson("/api/v1/users/{$worker->id}/password", ['password' => 'NewPass123']), false, 403, 'forbidden');

        $this->actingAsUser($this->superAdmin());
        $this->assertEnvelope($this->putJson("/api/v1/users/{$worker->id}/password", ['password' => '123']), false, 422, 'validation_failed');
        $this->putJson("/api/v1/users/{$worker->id}/password", ['password' => 'NewPass123'])->assertOk();

        $this->assertTrue(Hash::check('NewPass123', $worker->fresh()->password));
        $this->assertSame(0, $worker->tokens()->count());
        $this->assertEnvelope($this->me($token), false, 401, 'unauthenticated');
    }

    // 19

    public function test_patch_accepts_only_is_active(): void
    {
        $product = $this->testProduct(['first_price_usd' => 4.4333, 'barcode' => '11223344']);
        $before = $product->fresh()->only(['name', 'barcode', 'first_price_usd', 'second_price_usd', 'cost_price_usd', 'min_stock_alert', 'category_id']);

        $this->actingAsUser($this->admin())->patchJson("/api/v1/products/{$product->id}", ['is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertSame($before, $product->fresh()->only(array_keys($before)));

        $this->patchJson("/api/v1/products/{$product->id}", ['first_price' => 665, 'price_currency' => 'syp'])
            ->assertOk()->assertJsonPath('data.prices.first.syp', 665)->assertJsonPath('data.prices.second.usd', 8.0);

        $worker = $this->worker();
        $this->actingAsUser($this->superAdmin())->patchJson("/api/v1/users/{$worker->id}", ['is_active' => false])
            ->assertOk()->assertJsonPath('data.name', $worker->name)->assertJsonPath('data.role', 'worker');
        // PUT بيضل بدو كل الحقول
        $this->assertEnvelope($this->putJson("/api/v1/users/{$worker->id}", ['is_active' => true]), false, 422, 'validation_failed');
    }
}

<?php

namespace Tests\Feature\Api;

use App\Models\Invoice;
use App\Support\BusinessTime;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Route;

/** مبيعات اليوم لكل الأدوار، وكل روابط التقارير */
class DailySalesTest extends ApiTestCase
{
    public function test_admin_sees_all_sellers_and_worker_sees_only_own_sales(): void
    {
        Invoice::query()->delete();
        $p = $this->testProduct();
        $this->debtInvoice([['product_id' => $p->id, 'quantity' => 1]], $this->worker());
        $this->debtInvoice([['product_id' => $p->id, 'quantity' => 2]], $this->admin());
        $old = $this->debtInvoice([['product_id' => $p->id, 'quantity' => 4]], $this->worker());
        $yesterday = now()->subDay();
        Invoice::whereKey($old->id)->update(['finalized_at' => $yesterday]);

        $all = $this->actingAsUser($this->admin())->getJson('/api/v1/reports/daily-sales')->assertOk()
            ->assertJsonPath('data.date', BusinessTime::today())
            ->assertJsonPath('data.scope', 'all')
            ->assertJsonPath('data.total', ['invoices_count' => 2, 'units_sold' => 3, 'revenue' => ['usd' => 30.0, 'syp' => 4500]]);
        $this->assertCount(2, $all->json('data.sellers'));
        $this->assertStringNotContainsString('cost', $all->getContent());
        $this->assertStringNotContainsString('profit', $all->getContent());

        $this->actingAsUser($this->worker())->getJson('/api/v1/reports/daily-sales')->assertOk()
            ->assertJsonPath('data.scope', 'own')
            ->assertJsonPath('data.total.revenue.usd', 10.0)
            ->assertJsonCount(1, 'data.sellers')
            ->assertJsonPath('data.sellers.0.seller_id', $this->worker()->id);
        $this->getJson('/api/v1/reports/daily-sales?date='.BusinessTime::date($yesterday))->assertJsonPath('data.total.units_sold', 4);
        $this->assertEnvelope($this->getJson('/api/v1/reports/daily-sales?date=abc'), false, 422, 'validation_failed');
    }

    public function test_a_day_without_sales_is_zero(): void
    {
        $this->actingAsUser($this->worker())->getJson('/api/v1/reports/daily-sales?date=2020-01-01')->assertOk()
            ->assertJsonPath('data.total', ['invoices_count' => 0, 'units_sold' => 0, 'revenue' => ['usd' => 0.0, 'syp' => 0]])
            ->assertJsonPath('data.sellers', []);
    }

    public function test_every_report_answers_200_for_super_admin(): void
    {
        $reports = collect(Route::getRoutes())->map->uri()->filter(fn ($uri) => str_starts_with($uri, 'api/v1/reports/'))->values();
        $this->assertContains('api/v1/reports/stagnant-products', $reports);
        $this->assertContains('api/v1/reports/categories', $reports);
        $this->actingAsUser($this->superAdmin());
        foreach ($reports as $uri) {
            $this->assertEnvelope($this->getJson("/{$uri}"), true, 200);
        }
    }

    public function test_sales_per_main_category(): void
    {
        Invoice::query()->delete();
        $p = $this->testProduct(['cost_price_usd' => null]);
        $this->debtInvoice([['product_id' => $p->id, 'quantity' => 2]]);

        $this->getJson('/api/v1/reports/categories')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.category_key', 'human')->assertJsonPath('data.0.revenue.usd', 20.0);
        $this->assertEnvelope($this->actingAsUser($this->admin())->getJson('/api/v1/reports/categories'), false, 403, 'forbidden');
    }

    public function test_the_dashboard_origins_are_allowed(): void
    {
        // القيمة الافتراضية بالكود، مو يلي بملف .env تبع الجهاز
        Env::getRepository()->clear('CORS_ALLOWED_ORIGINS');
        config(['cors' => require config_path('cors.php')]);

        foreach (['https://dental-admin-du0.pages.dev', 'http://localhost:5173'] as $origin) {
            $this->options('/api/v1/auth/login', [], ['Origin' => $origin, 'Access-Control-Request-Method' => 'POST'])
                ->assertHeader('Access-Control-Allow-Origin', $origin);
        }
        // dental-admin.pages.dev مو إلنا (لحدا تاني على Cloudflare)
        foreach (['https://dental-admin.pages.dev', 'https://evil.example'] as $origin) {
            $this->options('/api/v1/auth/login', [], ['Origin' => $origin, 'Access-Control-Request-Method' => 'POST'])
                ->assertHeaderMissing('Access-Control-Allow-Origin');
        }
    }
}

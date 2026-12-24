<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AssertsApiEnvelope;
use Tests\TestCase;

abstract class ApiTestCase extends TestCase
{
    use AssertsApiEnvelope;
    use RefreshDatabase;

    /** بيانات تجريبية: المستخدمين، سعر الصرف، الفئات، الزباين، المنتجات، فواتير */
    protected bool $seed = true;

    protected string $seeder = \Tests\Seeders\TestDatabaseSeeder::class;

    protected function superAdmin(): User
    {
        return User::where('email', 'superadmin@example.com')->firstOrFail();
    }

    protected function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    protected function worker(): User
    {
        return User::where('email', 'field@example.com')->firstOrFail();
    }

    protected function actingAsUser(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    /** منتج جديد بأسعار معروفة */
    protected function testProduct(array $attributes = []): \App\Models\Product
    {
        static $n = 0;
        $n++;

        return \App\Models\Product::create($attributes + [
            'name' => "منتج اختبار {$n}",
            'product_code' => "TST-{$n}-".uniqid(),
            'category_id' => \App\Models\Category::where('key', 'human')->value('id'),
            'cost_price_usd' => 0.1,
            'first_price_usd' => 10,
            'second_price_usd' => 8,
            'stock_quantity' => 100,
            'min_stock_alert' => 1,
            'is_active' => true,
        ]);
    }

    protected function customer(): \App\Models\Customer
    {
        return \App\Models\Customer::query()->orderBy('id')->firstOrFail();
    }

    /** فاتورة نهائية دين (بالسوبر أدمن) */
    protected function debtInvoice(array $lines, ?User $seller = null): \App\Models\Invoice
    {
        $id = $this->actingAsUser($seller ?? $this->superAdmin())->postJson('/api/v1/invoices', [
            'customer_id' => \App\Models\Customer::create(['name' => 'زبون اختبار '.uniqid(), 'price_tier' => 'first'])->id,
            'items' => $lines,
            'payment_mode' => 'debt',
        ])->assertCreated()->json('data.id');

        return \App\Models\Invoice::findOrFail($id);
    }
}

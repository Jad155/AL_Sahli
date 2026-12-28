<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Unit;
use App\Models\User;
use App\Services\BusinessDataResetter;
use App\Services\DatabaseBackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery\MockInterface;
use RuntimeException;

/**
 * business:reset. النسخة الاحتياطية بدّها MySQL، فهون بديل عنها بيرجّع أعداد السطور الحقيقية.
 */
class ResetBusinessDataTest extends ApiTestCase
{
    private const SETTINGS = ['users', 'personal_access_tokens', 'categories', 'units', 'exchange_rates'];

    private function fakeBackup(?callable $afterwards = null): void
    {
        $this->mock(DatabaseBackupService::class, fn (MockInterface $mock) => $mock->shouldReceive('create')->once()->andReturnUsing(function () use ($afterwards) {
            $tables = $this->counts();
            $afterwards && $afterwards();

            return ['path' => 'database/backup-test.sql.gz', 'bytes' => 1, 'rows' => array_sum($tables), 'tables' => $tables];
        }));
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return collect(Schema::getTableListing(schemaQualified: false))->mapWithKeys(fn (string $t) => [$t => DB::table($t)->count()])->all();
    }

    private function runReset(array $options = [], ?string $answer = null)
    {
        $name = DB::connection()->getDatabaseName();

        return $this->artisan('business:reset', $options)
            ->expectsQuestion("المسح نهائي. للموافقة اكتب اسم القاعدة ({$name})", $answer ?? $name);
    }

    private function purchase(Product $product): void
    {
        $this->actingAsUser($this->admin())->postJson('/api/v1/purchases', [
            'supplier_name' => 'مورد', 'currency' => 'usd',
            'items' => [['product_id' => $product->id, 'quantity' => 7, 'unit_cost' => 3]],
        ])->assertCreated();
    }

    /** صف واحد على الأقل بكل جدول رح ينمسح */
    private function fillEveryTable(): Product
    {
        $product = $this->testProduct();
        $this->purchase($product);
        $invoice = $this->debtInvoice([['product_id' => $product->id, 'quantity' => 2]]);
        $this->postJson("/api/v1/invoices/{$invoice->id}/payments", ['amount' => 5])->assertCreated();
        $this->superAdmin()->createToken('phone');
        ProductImage::create(['product_id' => $product->id, 'path' => 'products/a.jpg', 'sort_order' => 0]);
        $product->units()->create(['unit_id' => Unit::value('id'), 'factor' => 1, 'is_base' => true]);
        DB::table('ai_scans')->insert(['image_path' => 'x.jpg', 'status' => 'matched', 'invoice_id' => $invoice->id]);
        DB::table('invoice_audits')->insert(['invoice_id' => $invoice->id, 'action' => 'cancelled']);
        foreach (['invoice_returns', 'invoice_return_items'] as $table) {
            $this->assertGreaterThan(0, DB::table($table)->count(), $table);
        }

        return $product;
    }

    public function test_every_table_is_classified_as_deleted_or_kept(): void
    {
        $framework = ['migrations', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];
        $known = [...BusinessDataResetter::BUSINESS, ...BusinessDataResetter::PRODUCTS, ...self::SETTINGS, ...$framework];

        $this->assertEqualsCanonicalizing(array_keys($this->counts()), $known);
    }

    public function test_it_deletes_the_business_data_and_keeps_users_products_and_settings(): void
    {
        $this->fillEveryTable();
        $before = $this->counts();
        $users = DB::table('users')->orderBy('id')->get()->toArray();
        $this->fakeBackup();

        $this->runReset()->assertSuccessful();

        $after = $this->counts();
        foreach (BusinessDataResetter::BUSINESS as $table) {
            $this->assertGreaterThan(0, $before[$table], $table);
            $this->assertSame(0, $after[$table], $table);
        }
        foreach ([...self::SETTINGS, ...BusinessDataResetter::PRODUCTS] as $table) {
            $this->assertGreaterThan(0, $before[$table], $table);
            $this->assertSame($before[$table], $after[$table], $table);
        }
        $this->assertEquals($users, DB::table('users')->orderBy('id')->get()->toArray());
        $this->assertSame(0, (int) DB::table('products')->sum('stock_quantity'));
    }

    public function test_product_prices_stay_and_the_cost_goes_back_to_what_it_was_before_the_deleted_purchases(): void
    {
        $bought = $this->testProduct(['cost_price_usd' => null]);
        $edited = $this->testProduct(['cost_price_usd' => 1]);
        $untouched = $this->testProduct(['cost_price_usd' => 2]);
        $this->purchase($bought);
        $this->purchase($bought);
        $this->purchase($edited);
        $edited->fresh()->update(['cost_price_usd' => 4]); // حدا كتبها بالإيد بعد الشراء
        $this->fakeBackup();

        $this->runReset()->assertSuccessful();

        $this->assertNull($bought->fresh()->cost_price_usd);
        $this->assertSame('4.0000', $edited->fresh()->cost_price_usd);
        $this->assertSame('2.0000', $untouched->fresh()->cost_price_usd);
        $this->assertSame('10.0000', $bought->fresh()->first_price_usd);
    }

    public function test_with_products_deletes_them_too_and_keeps_users_and_settings(): void
    {
        $this->fillEveryTable();
        $before = $this->counts();
        $this->fakeBackup();

        $this->runReset(['--with-products' => true])->assertSuccessful();

        $after = $this->counts();
        foreach ([...BusinessDataResetter::BUSINESS, ...BusinessDataResetter::PRODUCTS] as $table) {
            $this->assertSame(0, $after[$table], $table);
        }
        foreach (self::SETTINGS as $table) {
            $this->assertSame($before[$table], $after[$table], $table);
        }
    }

    public function test_a_wrong_answer_or_a_dry_run_takes_no_backup_and_changes_nothing(): void
    {
        $this->mock(DatabaseBackupService::class)->shouldNotReceive('create');
        $before = $this->counts();

        $this->runReset(answer: 'yes')->assertFailed();
        $this->artisan('business:reset', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame($before, $this->counts());
    }

    public function test_a_failed_backup_stops_the_reset(): void
    {
        $this->mock(DatabaseBackupService::class)->shouldReceive('create')->andThrow(new RuntimeException('no disk'));
        $before = $this->counts();

        $this->runReset()->expectsOutputToContain('no disk')->assertFailed();

        $this->assertSame($before, $this->counts());
    }

    public function test_a_sale_made_after_the_backup_rolls_everything_back(): void
    {
        $this->fakeBackup(fn () => Customer::create(['name' => 'زبون وصل بعد النسخة', 'price_tier' => 'first']));
        $invoices = Invoice::withTrashed()->count();
        $stock = (int) Product::sum('stock_quantity');

        $this->runReset()->expectsOutputToContain('customers')->assertFailed();

        $this->assertSame($invoices, Invoice::withTrashed()->count());
        $this->assertSame($stock, (int) Product::sum('stock_quantity'));
        $this->assertSame(1, Customer::where('name', 'زبون وصل بعد النسخة')->count());
    }

    public function test_selling_works_after_the_reset(): void
    {
        $product = $this->testProduct();
        $this->fakeBackup();
        $this->runReset()->assertSuccessful();

        $this->purchase($product);
        $this->debtInvoice([['product_id' => $product->id, 'quantity' => 2]]);

        $this->assertSame(5, $product->fresh()->stock_quantity);
        $this->assertGreaterThan(0, User::count());
    }
}

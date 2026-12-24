<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\DemoDataCleaner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Laravel\Sanctum\Sanctum;
use Tests\Seeders\TestDatabaseSeeder;
use Tests\TestCase;
use ZipArchive;

/** استيراد منتجات الأمين (products:import) ومسح بيانات السيدر القديم (demo:clear) */
class RealProductsTest extends TestCase
{
    private const HEADER = [
        'product_code', 'name', 'barcode', 'main_category_key', 'subcategory', 'price_currency',
        'first_price_usd', 'second_price_usd', 'first_price_syp', 'second_price_syp', 'unit',
    ];

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        // قاعدة فاضية: باقي الاختبارات بتشتغل على البيانات التجريبية
        $this->artisan('migrate:fresh');
        RefreshDatabaseState::$migrated = false;
    }

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
        parent::tearDown();
    }

    public function test_the_project_seeder_adds_no_products_customers_or_invoices(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame([0, 0, 0], [Product::count(), Customer::count(), Invoice::count()]);
    }

    public function test_import_adds_the_products_exactly_as_in_the_file(): void
    {
        $this->seed(DatabaseSeeder::class);
        ExchangeRate::create(['usd_to_syp' => 160]);
        $file = $this->xlsx([
            ['10001', 'اكسيد زنك', null, 'dental', 'أسنان عام', 'USD', 1.04, 2, null, null, null],
            ['10006', 'اوتاد فايبر بوست', '10006', 'dental', 'أسنان عام', 'USD', 0.04, 0.12, null, null, 'قطعة'],
            ['20096', 'سيروم ليتر', null, 'human', 'بشري عام', 'SYP', null, null, 170, 200, null],
            ['10234', 'مطاط bms قاسي', null, 'dental', 'أسنان عام', 'USD', null, 14.5, null, null, null],
        ]);

        $this->artisan('products:import', ['file' => $file])->assertSuccessful();

        $this->assertSame(4, Product::count());
        $post = Product::where('product_code', '10006')->with('category.parent')->firstOrFail();
        $this->assertSame(['اوتاد فايبر بوست', '10006', '0.0400', '0.1200', 'الوحدة: قطعة', 0, true], [
            $post->name, $post->barcode, $post->first_price_usd, $post->second_price_usd,
            $post->description, $post->stock_quantity, $post->is_active,
        ]);
        $this->assertSame(['أسنان عام', 'dental'], [$post->category->name, $post->mainCategoryKey()]);
        $this->assertSame(1, Category::where('name', 'أسنان عام')->count());
        $this->assertStringContainsString('فايبر', $post->search_text);

        $serum = Product::where('product_code', '20096')->firstOrFail();
        $this->assertSame(['1.0625', '1.2500'], [$serum->first_price_usd, $serum->second_price_usd]);

        // سعره الأول مو بالملف: موقوف حتى ما ينباع بصفر
        $this->assertFalse(Product::where('product_code', '10234')->firstOrFail()->is_active);
    }

    public function test_importing_again_updates_prices_and_keeps_dashboard_changes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $row = ['10001', 'اكسيد زنك', null, 'dental', 'أسنان عام', 'USD', 1.04, 2, null, null, null];
        $unpriced = ['10234', 'مطاط', null, 'dental', 'أسنان عام', 'USD', null, 14.5, null, null, null];
        $deleted = ['10002', 'الجينات', null, 'dental', 'أسنان عام', 'USD', 4, 5, null, null, null];
        $this->artisan('products:import', ['file' => $this->xlsx([$row, $unpriced, $deleted])])->assertSuccessful();

        $labs = Category::where('key', 'labs')->value('id');
        Product::where('product_code', '10001')->firstOrFail()
            ->update(['barcode' => '5901234123457', 'category_id' => $labs, 'description' => 'وصف', 'stock_quantity' => 7]);
        Product::where('product_code', '10002')->firstOrFail()->delete();

        $row[6] = 1.5;
        $unpriced[6] = 12;
        $this->artisan('products:import', ['file' => $this->xlsx([$row, $unpriced, $deleted])])->assertSuccessful();

        $product = Product::where('product_code', '10001')->firstOrFail();
        $this->assertSame(['1.5000', '5901234123457', $labs, 'وصف', 7], [
            $product->first_price_usd, $product->barcode, $product->category_id, $product->description, $product->stock_quantity,
        ]);
        $this->assertTrue(Product::where('product_code', '10234')->firstOrFail()->is_active);
        $this->assertSoftDeleted('products', ['product_code' => '10002']);
    }

    public function test_a_bad_file_or_a_dry_run_saves_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $good = ['10001', 'اكسيد زنك', null, 'dental', 'أسنان عام', 'USD', 1.04, 2, null, null, null];

        $this->artisan('products:import', ['file' => $this->xlsx([$good]), '--dry-run' => true])->assertSuccessful();
        $this->artisan('products:import', ['file' => $this->xlsx([$good, $good])])->assertFailed(); // رمز مكرر
        $this->artisan('products:import', ['file' => $this->xlsx([$good, array_replace($good, [0 => '2', 3 => 'x'])])])->assertFailed();
        $this->artisan('products:import', ['file' => $this->xlsx([array_replace($good, [6 => 'abc'])])])->assertFailed();
        $this->artisan('products:import', ['file' => 'missing.xlsx'])->assertFailed();

        $this->assertSame(0, Product::count());
        $this->assertSame(0, Category::whereNotNull('parent_id')->count());
    }

    public function test_clearing_demo_data_leaves_nothing_of_it(): void
    {
        $this->seed(TestDatabaseSeeder::class);

        $this->artisan('demo:clear')->expectsConfirmation('المسح نهائي. أكمل؟', 'no')->assertFailed();
        $this->assertSame(30, Product::count());

        $this->artisan('demo:clear', ['--force' => true])->assertSuccessful();

        foreach (['products', 'customers', 'invoices', 'invoice_items', 'payments', 'payment_allocations',
            'invoice_returns', 'invoice_return_items', 'stock_movements', 'product_images'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('users', 4);
        $this->assertDatabaseCount('categories', 6);
    }

    public function test_clearing_demo_data_keeps_invoices_made_by_users(): void
    {
        $this->seed(TestDatabaseSeeder::class);
        $product = Product::where('product_code', 'MED-001')->firstOrFail();
        $customer = Customer::where('phone', '0500000000')->firstOrFail();
        $mine = Product::create(['name' => 'منتجي', 'product_code' => 'REAL-1', 'first_price_usd' => 2, 'second_price_usd' => 1, 'stock_quantity' => 5]);
        Sanctum::actingAs(User::where('email', 'superadmin@example.com')->firstOrFail());
        $id = $this->postJson('/api/v1/invoices', [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1], ['product_id' => $mine->id, 'quantity' => 1]],
            'payment_mode' => 'full',
        ])->assertCreated()->json('data.id');

        $result = app(DemoDataCleaner::class)->clean();

        $this->assertSame([$product->name], $result['products_archived']);
        $this->assertSame([$customer->name], $result['customers_kept']);
        $this->assertSame([$id], Invoice::withTrashed()->pluck('id')->all());
        $this->assertSame(1, Payment::count());
        $this->assertSame([$mine->id], Product::pluck('id')->all());
        $this->getJson("/api/v1/invoices/{$id}")->assertOk()->assertJsonCount(2, 'data.items');
    }

    private function xlsx(array $rows): string
    {
        $data = '';
        foreach ([self::HEADER, ...$rows] as $r => $row) {
            $cells = '';
            foreach ($row as $c => $value) {
                $ref = chr(65 + $c).($r + 1);
                $cells .= match (true) {
                    $value === null => "<c r=\"{$ref}\" t=\"inlineStr\"></c>", // هيك بيجي بملف الأمين
                    is_string($value) => "<c r=\"{$ref}\" t=\"inlineStr\"><is><t>{$value}</t></is></c>",
                    default => "<c r=\"{$ref}\"><v>{$value}</v></c>",
                };
            }
            $data .= '<row r="'.($r + 1)."\">{$cells}</row>";
        }

        $this->files[] = $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', "<workbook xmlns=\"{$main}\" xmlns:r=\"{$rel}\"><sheets><sheet name=\"products\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', "<worksheet xmlns=\"{$main}\"><sheetData>{$data}</sheetData></worksheet>");
        $zip->close();

        return $path;
    }
}

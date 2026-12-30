<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Support\XlsxReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesXlsx;

/** recognition_texts: النصوص المكتوبة على العلبة (رموز، REF، أسماء موديلات) للتعرّف على المنتج من الصورة */
class RecognitionTextsTest extends ApiTestCase
{
    use MakesXlsx;

    private const MIGRATION = 'migrations/2026_12_29_100000_add_recognition_texts_to_products_table.php';

    private function newProduct(array $body): TestResponse
    {
        return $this->postJson('/api/v1/products', $body + ['name' => 'حشوة ضوئية', 'cost_price' => 1, 'first_price' => 3, 'second_price' => 2]);
    }

    private function import(array $rows, bool $save = true): TestResponse
    {
        $file = new UploadedFile($this->makeXlsx($rows), 'texts.xlsx', null, null, true);

        return $this->post('/api/v1/products/import?type=stock', ['file' => $file, 'dry_run' => $save ? '0' : '1'], ['Accept' => 'application/json']);
    }

    public function test_admin_and_super_admin_save_cleaned_texts_and_the_name_stays(): void
    {
        foreach ([$this->admin(), $this->superAdmin()] as $user) {
            $r = $this->actingAsUser($user)->newProduct(['recognition_texts' => ['  Filtek   Z350 XT ', 'REF 7018-A2', 'filtek z350 xt', 'نانو™ +50%']]);

            $this->assertEnvelope($r, true, 201);
            $r->assertJsonPath('data.recognition_texts', ['Filtek Z350 XT', 'REF 7018-A2', 'نانو™ +50%'])->assertJsonPath('data.name', 'حشوة ضوئية');
        }
    }

    public function test_worker_cannot_write_them(): void
    {
        $product = $this->testProduct();

        $this->assertEnvelope($this->actingAsUser($this->worker())->patchJson("/api/v1/products/{$product->id}", ['recognition_texts' => ['AB']]), false, 403, 'forbidden');
        $this->assertNull($product->fresh()->recognition_texts);
    }

    public function test_limits(): void
    {
        $product = $this->testProduct();
        $url = "/api/v1/products/{$product->id}";
        $this->actingAsUser($this->admin());

        // الطول بالحروف مو بالبايت، والمكرر ما بينحسب من الخمسة
        $longest = str_repeat('ع', 100);
        $this->patchJson($url, ['recognition_texts' => ['A1', $longest, 'c3', 'd4', 'e5', ' a1 ']])
            ->assertOk()->assertJsonPath('data.recognition_texts', ['A1', $longest, 'c3', 'd4', 'e5']);

        foreach ([
            'recognition_texts' => ['a1', 'b2', 'c3', 'd4', 'e5', 'f6'],
            'recognition_texts.0' => ['A'],
            'recognition_texts.1' => ['ok', $longest.'ع'],
            'recognition_texts.2' => ['ok', 'ok2', '   '],
            'recognition_texts.3' => ['ok', 'OK', 'ok2', 'x | y'], // الفاصل تبع الإكسل، ورقم الخانة متل ما انبعتت
        ] as $field => $texts) {
            $r = $this->patchJson($url, ['recognition_texts' => $texts]);
            $this->assertEnvelope($r, false, 422, 'validation_failed');
            $this->assertSame([$field], array_keys($r->json('data.errors')));
        }
        foreach (['text', [12345], [['x']], ["a\u{0007}b"], ['end |']] as $bad) {
            $this->assertEnvelope($this->patchJson($url, ['recognition_texts' => $bad]), false, 422, 'validation_failed');
        }
        $this->assertCount(5, $product->fresh()->recognition_texts);
    }

    public function test_leaving_the_field_out_keeps_the_texts_and_empty_clears_them(): void
    {
        $product = $this->testProduct(['recognition_texts' => ['Z350']]);
        $url = "/api/v1/products/{$product->id}";
        $this->actingAsUser($this->admin());

        $this->patchJson($url, ['name' => 'اسم جديد'])->assertOk()->assertJsonPath('data.recognition_texts', ['Z350']);
        // لوحة قديمة بتبعت PUT بلا الحقل
        $this->putJson($url, ['name' => 'اسم', 'first_price' => 1, 'second_price' => 1, 'min_stock_alert' => 1, 'is_active' => true])
            ->assertOk()->assertJsonPath('data.recognition_texts', ['Z350']);

        foreach ([[], null] as $empty) {
            $product->fresh()->update(['recognition_texts' => ['Z350']]);
            $this->patchJson($url, ['recognition_texts' => $empty])->assertOk()->assertJsonPath('data.recognition_texts', []);
        }
        $this->assertStringNotContainsString('z350', $product->fresh()->search_text);
    }

    public function test_returned_everywhere_and_matched_in_search(): void
    {
        $product = $this->testProduct(['name' => 'حشوة', 'barcode' => '5550001112223', 'recognition_texts' => ['Filtek Z350', 'REF 7018-A2']]);
        $plain = $this->testProduct(['name' => 'حشوة عادية']);
        $this->actingAsUser($this->worker());

        $this->getJson("/api/v1/products/{$product->id}")->assertJsonPath('data.recognition_texts', ['Filtek Z350', 'REF 7018-A2']);
        $this->getJson("/api/v1/products/{$plain->id}")->assertJsonPath('data.recognition_texts', []);
        $this->getJson('/api/v1/products/barcode/5550001112223')->assertJsonPath('data.recognition_texts.0', 'Filtek Z350');

        foreach (['filtek', 'z350 filt', '7018-a2', 'حشوة 7018'] as $q) {
            $this->assertSame([$product->id], array_column($this->getJson('/api/v1/products/search?q='.urlencode($q))->json('data'), 'id'), $q);
            $this->assertSame([$product->id], array_column($this->getJson('/api/v1/products?search='.urlencode($q))->json('data.items'), 'id'), $q);
        }
        $this->getJson('/api/v1/products/search?q=filtek')->assertJsonPath('data.0.recognition_texts.1', 'REF 7018-A2');
        $this->getJson('/api/v1/products?search=filtek')->assertJsonPath('data.items.0.recognition_texts.1', 'REF 7018-A2');
    }

    public function test_patch_warns_about_texts_of_other_active_products_but_saves(): void
    {
        $a2 = $this->testProduct(['name' => 'حشوة A2', 'recognition_texts' => ['Filtek Z350', 'A2 shade']]);
        $this->testProduct(['recognition_texts' => ['filtek z350'], 'is_active' => false]);
        $this->testProduct(['recognition_texts' => ['filtek z350']])->delete();
        $this->testProduct(['recognition_texts' => ['Filtek Z350 XT']]); // بيشبه بس مو نفسه
        $a3 = $this->testProduct();
        $url = "/api/v1/products/{$a3->id}";

        $r = $this->actingAsUser($this->admin())->patchJson($url, ['recognition_texts' => ['A3 shade', 'FILTEK Z350']]);

        $this->assertEnvelope($r, true, 200);
        $r->assertJsonPath('data.recognition_texts', ['A3 shade', 'FILTEK Z350'])->assertJsonCount(1, 'data.warnings');
        $warning = $r->json('data.warnings.0');
        $this->assertSame(['recognition_text_shared', 'recognition_texts', 'FILTEK Z350', 1], [$warning['code'], $warning['field'], $warning['text'], $warning['products_count']]);
        $this->assertSame([['id' => $a2->id, 'name' => 'حشوة A2', 'product_code' => $a2->product_code]], $warning['products']);
        $this->assertStringContainsString('حشوة A2', $warning['message']);

        // نفس نصوص المنتج حاله ما بتنبّه، والتعديل بلا الحقل ما بينبّه
        $this->patchJson($url, ['recognition_texts' => ['A3 shade']])->assertJsonPath('data.warnings', []);
        $a3->fresh()->update(['recognition_texts' => ['Filtek Z350']]);
        $this->patchJson($url, ['min_stock_alert' => 3])->assertJsonPath('data.warnings', []);
    }

    public function test_never_shown_on_an_invoice(): void
    {
        $invoice = $this->debtInvoice([['product_id' => $this->testProduct(['recognition_texts' => ['SECRET-REF']])->id, 'quantity' => 1]]);

        $this->assertStringNotContainsString('SECRET-REF', $this->getJson("/api/v1/invoices/{$invoice->id}")->assertOk()->getContent());
    }

    public function test_export_has_one_column_that_imports_back(): void
    {
        $product = $this->testProduct(['name' => 'حشوة <A&B>', 'recognition_texts' => ['Z350 <XT> & "A2"', '00123', '=1+1']]);
        $plain = $this->testProduct(['stock_quantity' => 7]);
        $deleted = $this->testProduct();
        $deleted->delete();

        $this->assertEnvelope($this->actingAsUser($this->worker())->getJson('/api/v1/products/export'), false, 403, 'forbidden');
        $r = $this->actingAsUser($this->admin())->get('/api/v1/products/export')->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $r->headers->get('Content-Type'));

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->xlsxFiles[] = $path;
        file_put_contents($path, $r->getContent());
        $rows = array_column(XlsxReader::rows($path), null, 'product_code');

        $this->assertCount(Product::count(), $rows);
        $this->assertArrayNotHasKey($deleted->product_code, $rows);
        $this->assertSame(['product_code', 'name', 'manufacturer', 'barcode', 'recognition_texts'], array_keys($rows[$plain->product_code]));
        $this->assertNull($rows[$plain->product_code]['recognition_texts']);
        $this->assertSame(['حشوة <A&B>', 'Z350 <XT> & "A2" | 00123 | =1+1'], [$rows[$product->product_code]['name'], $rows[$product->product_code]['recognition_texts']]);

        // نفس الملف راجع: ولا تغيير
        $file = new UploadedFile($path, 'products.xlsx', null, null, true);
        $this->actingAsUser($this->superAdmin())->post('/api/v1/products/import?type=stock', ['file' => $file, 'dry_run' => '0'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.summary.unchanged', count($rows))->assertJsonPath('data.summary.errors_count', 0);
    }

    public function test_import_column_sets_the_texts_and_leaves_stock_and_cost(): void
    {
        [$a, $b] = [$this->testProduct(['stock_quantity' => 5]), $this->testProduct(['recognition_texts' => ['keep me']])];
        $rows = [['product_code', 'recognition_texts'], [$a->product_code, '| Filtek  Z350 | | REF 7018 | filtek z350 | '], [$b->product_code, null]];
        $this->actingAsUser($this->superAdmin());

        $this->import($rows, save: false)->assertOk()
            ->assertJsonPath('data.summary.recognition_texts_changed', 1)
            ->assertJsonPath('data.changes.0.recognition_texts_before', [])
            ->assertJsonPath('data.changes.0.recognition_texts_after', ['Filtek Z350', 'REF 7018']);
        $this->assertNull($a->fresh()->recognition_texts);

        $this->import($rows)->assertOk()->assertJsonPath('data.summary.unchanged', 1);
        $this->assertSame([['Filtek Z350', 'REF 7018'], 5, '0.1000'], [$a->fresh()->recognition_texts, $a->fresh()->stock_quantity, $a->fresh()->cost_price_usd]);
        $this->assertSame(['keep me'], $b->fresh()->recognition_texts); // خانة فاضية = بلا تغيير
        $this->assertStringContainsString('7018', $a->fresh()->search_text);

        // مع الكمية والتكلفة بنفس الملف
        $this->import([['product_code', 'quantity', 'cost', 'recognition_texts'], [$a->product_code, 9, 2, 'New']])->assertOk();
        $this->assertSame([['New'], 9, '2.0000'], [$a->fresh()->recognition_texts, $a->fresh()->stock_quantity, $a->fresh()->cost_price_usd]);
    }

    public function test_import_with_wrong_texts_saves_nothing(): void
    {
        [$a, $b] = [$this->testProduct(), $this->testProduct()];
        $header = ['product_code', 'recognition_texts'];
        $this->actingAsUser($this->superAdmin());

        $r = $this->import([$header, [$a->product_code, 'good'], [$b->product_code, 'a1 | b2 | c3 | d4 | e5 | f6']]);
        $this->assertEnvelope($r, false, 422, 'import_has_errors');
        $this->assertSame(['rows.3.recognition_texts'], array_keys($r->json('data.errors')));
        $this->assertEnvelope($this->import([$header, [$a->product_code, 'good | x']]), false, 422, 'import_has_errors');
        $this->assertNull($a->fresh()->recognition_texts);
        // بلا عمود النصوص، الكمية والتكلفة لسا مطلوبين
        $this->assertEnvelope($this->import([['product_code', 'quantity'], [$a->product_code, 1]]), false, 422, 'import_file_invalid');
    }

    public function test_migration_rolls_back_and_forward(): void
    {
        $product = $this->testProduct(['name' => 'حشوة', 'manufacturer' => 'Solventum', 'recognition_texts' => ['Z350']]);
        $this->assertStringContainsString('z350', $product->search_text);
        $migration = require database_path(self::MIGRATION);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('products', 'recognition_texts'));
        $searchText = DB::table('products')->where('id', $product->id)->value('search_text');
        $this->assertStringNotContainsString('z350', $searchText);
        $this->assertStringContainsString('solventum', $searchText);

        $migration->up();
        $this->assertTrue(Schema::hasColumn('products', 'recognition_texts'));
        $this->assertSame('حشوة', $product->fresh()->name);
    }
}

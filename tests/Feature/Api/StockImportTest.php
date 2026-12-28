<?php

namespace Tests\Feature\Api;

use App\Models\StockMovement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesXlsx;

/** POST products/import?type=stock */
class StockImportTest extends ApiTestCase
{
    use MakesXlsx;

    private function import(array $rows, array $body = [], array $header = ['product_code', 'quantity', 'cost']): TestResponse
    {
        $file = new UploadedFile($this->makeXlsx([$header, ...$rows]), 'stock.xlsx', null, null, true);

        return $this->post('/api/v1/products/import?type=stock', ['file' => $file] + $body, ['Accept' => 'application/json']);
    }

    public function test_preview_shows_the_changes_and_saves_nothing(): void
    {
        $a = $this->testProduct(['stock_quantity' => 5, 'cost_price_usd' => null]);
        $r = $this->actingAsUser($this->superAdmin())->import([[$a->product_code, 12, 1.25], ['NOPE', 1, 1]])
            ->assertOk()
            ->assertJsonPath('data.dry_run', true)
            ->assertJsonPath('data.summary.quantity_changed', 1)
            ->assertJsonPath('data.summary.cost_changed', 1)
            ->assertJsonPath('data.summary.errors_count', 1)
            ->assertJsonPath('data.errors.0.row', 3)
            ->assertJsonPath('data.errors.0.product_code', 'NOPE');
        $this->assertEquals([
            'row' => 2, 'product_id' => $a->id, 'product_code' => $a->product_code, 'name' => $a->name,
            'quantity_before' => 5, 'quantity_after' => 12, 'cost_before' => null, 'cost_after' => 1.25,
        ], $r->json('data.changes.0'));
        $this->assertSame([5, null], [$a->fresh()->stock_quantity, $a->fresh()->cost_price_usd]);
    }

    /** المعاينة: ولا سطر بأي جدول بيتغير (منقارن القاعدة كلها قبل وبعد) */
    public function test_preview_leaves_the_whole_database_as_it_was(): void
    {
        $products = [$this->testProduct(), $this->testProduct(['cost_price_usd' => null])];
        $this->actingAsUser($this->superAdmin());
        $snapshot = fn () => collect(Schema::getTableListing(schemaQualified: false))
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->get()->toJson()])->all();
        $before = $snapshot();

        $this->import([[$products[0]->product_code, 1, 9], [$products[1]->product_code, 0, 3]])
            ->assertOk()->assertJsonPath('data.summary.quantity_changed', 2);

        $this->assertSame($before, $snapshot());
    }

    public function test_import_sets_the_quantity_through_stock_movements(): void
    {
        [$up, $down, $same] = [$this->testProduct(['stock_quantity' => 5]), $this->testProduct(['stock_quantity' => 9]), $this->testProduct(['stock_quantity' => 7])];
        $before = StockMovement::count();

        $this->actingAsUser($this->superAdmin())->import([
            [$up->product_code, 12, 1.25], [$down->product_code, 4, null], [$same->product_code, 7, 0],
        ], ['dry_run' => '0'])->assertOk()->assertJsonPath('data.dry_run', false)->assertJsonPath('data.summary.unchanged', 1);

        $this->assertSame([12, 4, 7], [$up->fresh()->stock_quantity, $down->fresh()->stock_quantity, $same->fresh()->stock_quantity]);
        $this->assertSame(['1.2500', '0.1000', '0.1000'], [$up->fresh()->cost_price_usd, $down->fresh()->cost_price_usd, $same->fresh()->cost_price_usd]);
        $this->assertSame($before + 2, StockMovement::count());
        $moves = $this->getJson('/api/v1/stock-movements?type=import')->assertOk()->json('data.items');
        $this->assertSame([-5, 7], array_column($moves, 'quantity'));
        $this->assertSame($this->superAdmin()->id, StockMovement::latest('id')->value('user_id'));

        // نفس الملف مرة تانية ما بيغيّر شي
        $this->import([[$up->product_code, 12, 1.25]], ['dry_run' => '0'])->assertJsonPath('data.summary.unchanged', 1);
        $this->assertSame($before + 2, StockMovement::count());
    }

    public function test_any_row_error_saves_nothing(): void
    {
        $p = $this->testProduct(['stock_quantity' => 5]);
        $this->actingAsUser($this->superAdmin());

        foreach ([
            'rows.3.product_code' => ['NOPE', 1, 1], 'rows.3.quantity' => [$this->testProduct()->product_code, -1, 1],
            'rows.3.cost' => [$this->testProduct()->product_code, 1, 'abc'],
        ] as $key => $bad) {
            $r = $this->import([[$p->product_code, 50, 1], $bad], ['dry_run' => '0']);
            $this->assertEnvelope($r, false, 422, 'import_has_errors');
            $this->assertSame([$key], array_keys($r->json('data.errors')));
        }
        $r = $this->import([[$p->product_code, 50, 1], [$p->product_code, 60, 1]], ['dry_run' => '0']);
        $this->assertArrayHasKey('rows.3.product_code', $r->json('data.errors'));
        $this->import([[$p->product_code, 1.5, 1]], ['dry_run' => '0'])->assertStatus(422);
        $this->assertSame(5, $p->fresh()->stock_quantity);
    }

    public function test_cost_can_be_in_syp(): void
    {
        $p = $this->testProduct();
        $this->actingAsUser($this->superAdmin())
            ->import([[$p->product_code, 1, 300, 'SYP']], ['dry_run' => '0'], ['product_code', 'quantity', 'cost', 'cost_currency'])->assertOk();
        $this->assertSame('2.0000', $p->fresh()->cost_price_usd);
    }

    public function test_bad_requests_and_roles(): void
    {
        $p = $this->testProduct();
        $this->assertEnvelope($this->actingAsUser($this->admin())->import([[$p->product_code, 1, 1]]), false, 403, 'forbidden');

        $this->actingAsUser($this->superAdmin());
        $this->assertEnvelope($this->postJson('/api/v1/products/import?type=prices'), false, 422, 'validation_failed');
        $this->assertEnvelope($this->import([[1, 2]], [], ['code', 'qty']), false, 422, 'import_file_invalid');
        $r = $this->post('/api/v1/products/import?type=stock', ['file' => UploadedFile::fake()->createWithContent('a.xlsx', 'x')], ['Accept' => 'application/json']);
        $this->assertEnvelope($r, false, 422, 'import_file_invalid');
    }
}

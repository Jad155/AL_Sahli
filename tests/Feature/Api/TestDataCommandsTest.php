<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\MakesXlsx;

/** server:check (قراءة بس) و testdata:clear (بالأرقام يلي بيختارها المستخدم) */
class TestDataCommandsTest extends ApiTestCase
{
    use MakesXlsx;

    public function test_server_check_reads_and_changes_nothing(): void
    {
        $extra = $this->testProduct(['name' => 'منتج تجربة', 'first_price_usd' => null]);
        $file = $this->makeXlsx([['product_code'], ['MED-001']]);
        $counts = fn () => [Product::count(), Invoice::withTrashed()->count(), Customer::count(), StockMovement::count()];
        $before = $counts();

        $this->assertSame(0, Artisan::call('server:check', ['file' => $file]));
        $output = Artisan::output();

        foreach (['150', 'الليرة الجديدة', 'بشري', $extra->product_code, Invoice::first()->invoice_number, Customer::first()->name] as $text) {
            $this->assertStringContainsString($text, $output);
        }
        $this->assertStringNotContainsString('MED-001', $output); // موجود بملف الأمين
        $this->assertSame($before, $counts());
    }

    public function test_testdata_list_suggests_only_test_rows_and_changes_nothing(): void
    {
        $test = $this->testProduct(['name' => 'منتج Test']);
        $real = $this->testProduct(['name' => 'قفازات أصلية']);
        $keep = $this->debtInvoice([['product_id' => $real->id, 'quantity' => 1]]);
        $gone = $this->debtInvoice([['product_id' => $real->id, 'quantity' => 1]]);
        Customer::whereKey($keep->customer_id)->update(['name' => 'صيدلية الشفاء']);
        Customer::whereKey($gone->customer_id)->update(['name' => 'زبون تجريبي']);
        $counts = fn () => [Product::count(), Invoice::withTrashed()->count(), Customer::count(), StockMovement::count()];
        $before = $counts();

        $this->assertSame(0, Artisan::call('testdata:list'));
        $output = Artisan::output();
        $command = substr($output, strpos($output, 'php artisan testdata:clear'));

        $this->assertMatchesRegularExpression("/--customers={$gone->customer_id}(\\s|$)/", $command);
        $this->assertMatchesRegularExpression("/--invoices=(\\d+,)*{$gone->id}(\\s|$)/", $command);
        $this->assertDoesNotMatchRegularExpression("/--invoices=\\S*\\b{$keep->id}\\b/", $command);
        $this->assertMatchesRegularExpression("/--products={$test->id}(\\s|$)/", $command);
        $this->assertStringContainsString($keep->invoice_number, $output); // معروضة للمراجعة بس
        $this->assertSame($before, $counts());

        // مع ملف الأمين: كل منتج مو منه بينعرض
        Artisan::call('testdata:list', ['file' => $this->makeXlsx([['product_code'], [$test->product_code]])]);
        $this->assertStringContainsString($real->product_code, Artisan::output());
    }

    public function test_clear_deletes_only_the_chosen_rows_and_returns_the_stock(): void
    {
        $real = $this->testProduct();
        $test = $this->testProduct();
        $keep = $this->debtInvoice([['product_id' => $real->id, 'quantity' => 1]]);
        $gone = $this->debtInvoice([['product_id' => $real->id, 'quantity' => 5], ['product_id' => $test->id, 'quantity' => 1]]);
        $this->postJson("/api/v1/invoices/{$gone->id}/payments", ['amount' => 10])->assertCreated();
        $payments = Payment::count();
        $this->assertSame(94, $real->fresh()->stock_quantity);
        $ids = ['--invoices' => (string) $gone->id, '--customers' => "{$gone->customer_id},{$keep->customer_id}", '--products' => (string) $test->id];

        $this->artisan('testdata:clear', $ids)->expectsConfirmation('المسح نهائي. أكمل؟', 'no')->assertFailed();
        $this->assertNotNull(Invoice::find($gone->id));

        $this->artisan('testdata:clear', $ids)->expectsConfirmation('المسح نهائي. أكمل؟', 'yes')->assertSuccessful();

        $this->assertNull(Invoice::withTrashed()->find($gone->id));
        $this->assertNotNull(Invoice::find($keep->id));
        $this->assertSame(99, $real->fresh()->stock_quantity);
        $this->assertSame($payments - 1, Payment::count());
        $this->assertNull(Customer::withTrashed()->find($gone->customer_id));
        $this->assertNotNull(Customer::find($keep->customer_id)); // إلو فاتورة باقية
        $this->assertNull(Product::withTrashed()->find($test->id));
    }

    public function test_clear_does_not_change_a_quantity_counted_after_the_test_sale(): void
    {
        $product = $this->testProduct();
        $invoice = $this->debtInvoice([['product_id' => $product->id, 'quantity' => 5]]);
        StockMovement::create(['product_id' => $product->id, 'quantity' => 5, 'type' => 'import', 'source' => 'manual']);
        $product->fresh()->update(['stock_quantity' => 100]); // انعدّ بالإيد بعد بيعة التجربة

        $this->artisan('testdata:clear', ['--invoices' => (string) $invoice->id])->expectsConfirmation('المسح نهائي. أكمل؟', 'yes')->assertSuccessful();

        $this->assertSame(100, $product->fresh()->stock_quantity);
    }

    public function test_clear_refuses_unknown_ids_and_empty_input(): void
    {
        $this->artisan('testdata:clear')->assertFailed();
        $this->artisan('testdata:clear', ['--invoices' => '999999'])->assertFailed();
        $this->artisan('testdata:clear', ['--invoices' => 'abc'])->assertFailed();
    }
}

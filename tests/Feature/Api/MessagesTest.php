<?php

namespace Tests\Feature\Api;

use App\Enums\PriceTier;
use App\Models\Category;
use App\Support\MoneyText;
use App\Support\PriceName;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** الرسائل يلي بتطلع بالتطبيق واللوحة: فصحى، أسماء الأسعار حسب الفئة، والمبالغ منسّقة */
class MessagesTest extends ApiTestCase
{
    /** كلمات عامية كاملة (مو جزء من كلمة) */
    private const COLLOQUIAL = 'مو|بس|هي|يلي|ما في|لازم|كمان|شي|هلق|لسا|بدو|بدك|فيك|خلي|كلو|إلو|إلك|إلهم|تاني|تانية|عالأقل|عالمخزون|فاضي|فاضية|ضيف|اختار|ابعت|تبعت|سوا|شو|وين|ليش|إيمتى'
        .'|هال\p{Arabic}{3,}|بهال\p{Arabic}+|عال\p{Arabic}+|بي\p{Arabic}{3,}|بت\p{Arabic}{3,}|انلغ\p{Arabic}+|انحفظ|انعمل|انضاف|انحذف|قدرنا|سوبر أدمن|للسوبر أدمن|السوبر أدمن|وركر|ريسبشن';

    public function test_no_message_in_the_code_is_colloquial_or_uses_the_generic_price_names(): void
    {
        $found = [];
        $files = [...glob(lang_path('ar/*.php'))];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path())) as $file) {
            // أوامر الكونسول إلنا، ما بتوصل للتطبيق
            if ($file->getExtension() === 'php' && ! str_contains($file->getPathname(), app_path('Console'))) {
                $files[] = $file->getPathname();
            }
        }

        foreach ($files as $file) {
            foreach (token_get_all(file_get_contents($file)) as $token) {
                $isText = is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true);
                if ($isText && preg_match('/(?<!\p{Arabic})(?:'.self::COLLOQUIAL.')(?!\p{Arabic})|السعر (?:الأول|الثاني)/u', $token[1], $m)) {
                    $found[] = str_replace(base_path().'/', '', $file).":{$token[2]} «{$m[0]}» {$token[1]}";
                }
            }
        }

        // الاستثناءات: كلمات فصحى بتشبه العامية، اسم الدور باللوحة، والأسماء العامة يلي منتجاهلها
        $found = array_filter($found, fn (string $line) => ! preg_match('/«(?:بيانات|بترميز|بتاريخ)،?»|UserRole\.php.*سوبر أدمن|PriceName\.php.*السعر/u', $line));
        $this->assertSame([], array_values($found));
    }

    public function test_price_names_come_from_the_main_category(): void
    {
        $dental = Category::where('key', 'dental')->firstOrFail();
        $sub = Category::create(['name' => 'حشوات', 'parent_id' => $dental->id]);
        $custom = fn (string $first, string $second) => new Category(['name' => 'x', 'first_price_label' => $first, 'second_price_label' => $second]);

        $this->assertSame(['سعر الطبيب', 'سعر الطالب'], array_map(fn (PriceTier $t) => PriceName::ofCategory($sub->load('parent'), $t), PriceTier::cases()));
        $this->assertSame('سعر «نقابة الأطباء»', PriceName::ofCategory($custom('نقابة الأطباء', 'ب'), PriceTier::First));
        $this->assertSame('سعر الجملة', PriceName::ofCategory($custom('الجملة', 'ب'), PriceTier::First));
        $this->assertSame('سعر خاص', PriceName::ofCategory($custom('سعر خاص', 'ب'), PriceTier::First));
        $this->assertSame('سعر 1', PriceName::ofCategory($custom('السعر الأول', 'السعر الثاني'), PriceTier::First));
        $this->assertSame('سعر 2', PriceName::ofCategory(null, PriceTier::Second));
    }

    public function test_price_messages_use_the_category_labels_and_formatted_amounts(): void
    {
        $product = $this->testProduct([
            'name' => 'مثقب', 'category_id' => Category::where('key', 'dental')->value('id'),
            'first_price_usd' => 3900, 'second_price_usd' => null, 'first_max_discount_percent' => 10,
        ]);
        $this->actingAsUser($this->worker());
        $id = $this->postJson('/api/v1/invoices/draft', [])->json('data.id');
        $add = fn (array $body) => $this->postJson("/api/v1/invoices/{$id}/items", ['product_id' => $product->id] + $body);

        $add(['price_tier' => 'second'])->assertJsonPath('data.error_code', 'price_missing')
            ->assertJsonPath('message', 'المنتج «مثقب» ليس له سعر الطالب. اختر السعر الآخر إن وُجد، أو اطلب من المدير العام تحديد هذا السعر.');
        $add(['adjusted_unit_price' => 1])->assertJsonPath('data.error_code', 'below_min_price')
            ->assertJsonPath('message', 'أقل سعر مسموح لبيع «مثقب» بسعر الطبيب هو $3,510.00 (526,500 ل.س).');

        $this->actingAsUser($this->superAdmin())->putJson("/api/v1/products/{$product->id}", ['name' => 'مثقب', 'min_stock_alert' => 1, 'is_active' => true])
            ->assertJsonPath('data.errors.first_price.0', 'سعر الطبيب مطلوب.')
            ->assertJsonPath('data.errors.second_price.0', 'سعر الطالب مطلوب.');
        $message = $this->patchJson("/api/v1/products/{$product->id}", ['second_price' => 'abc'])->json('message');
        $this->assertStringContainsString('سعر الطالب', $message);
    }

    public function test_amounts_are_formatted(): void
    {
        $this->assertSame('$40.50', MoneyText::usd(40.5));
        $this->assertSame('$1,040.00', MoneyText::usd('1040'));
        $this->assertSame('-$3.10', MoneyText::usd(-3.1));
        $this->assertSame('526,500 ل.س', MoneyText::syp(526500));
        $this->assertSame('8.4 ل.س', MoneyText::syp(8.4));
        $this->assertSame('0 ل.س', MoneyText::syp(0));

        $invoice = $this->debtInvoice([['product_id' => $this->testProduct(['stock_quantity' => 500])->id, 'quantity' => 200]]);
        $this->postJson("/api/v1/invoices/{$invoice->id}/payments", ['amount' => 5000])->assertJsonPath('data.error_code', 'amount_exceeds_due')
            ->assertJsonPath('message', 'المبلغ أكبر من المتبقي على الفاتورة: $2,000.00 (300,000 ل.س).');
        $this->postJson("/api/v1/invoices/{$invoice->id}/payments", ['amount' => 500])->assertCreated();
        $summary = 'المدفوع $500.00 من أصل $2,000.00 (75,000 ل.س من أصل 300,000 ل.س)';
        $this->getJson("/api/v1/invoices/{$invoice->id}")->assertJsonPath('data.payment.summary', $summary);
        $this->assertStringContainsString($summary, json_encode($this->getJson('/api/v1/reports/debts')->json(), JSON_UNESCAPED_UNICODE));
    }
}

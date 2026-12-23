<?php

namespace Database\Seeders;

use App\DTOs\CreateInvoiceData;
use App\DTOs\InvoiceItemData;
use App\DTOs\PaymentData;
use App\DTOs\PaymentPlanData;
use App\DTOs\ReissueInvoiceData;
use App\DTOs\SettleInvoiceData;
use App\DTOs\StartInvoiceData;
use App\DTOs\AddInvoiceItemData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\PaymentMode;
use App\Enums\ReturnSettlement;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Services\InvoiceReissueService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use Illuminate\Database\Seeder;

/**
 * فواتير تجريبية: مدفوعة بالدولار والليرة، دفعة جزئية، دين، دين متأخر،
 * فاتورة تسديد دين (بديلة)، فاتورة بعد مرتجع (بديلة)، ومسودة.
 * بتنزل مرة وحدة بس (إذا لقت فواتير تجريبية ما بتعيد).
 */
class DemoInvoiceSeeder extends Seeder
{
    private const MARK = '[تجريبي]';

    public function run(InvoiceService $invoices, InvoiceReissueService $reissue, PaymentService $payments): void
    {
        if (Invoice::withTrashed()->where('notes', 'like', '%'.self::MARK.'%')->exists()) {
            return;
        }

        $user = fn (string $email) => (int) User::where('email', $email)->value('id');
        $customer = fn (string $phone) => (int) Customer::where('phone', $phone)->value('id');
        $product = fn (string $code) => (int) Product::where('product_code', $code)->value('id');

        $admin = $user('admin@example.com');
        $worker1 = $user('field@example.com');
        $worker2 = $user('worker2@example.com');

        $sell = function (int $seller, ?int $customerId, array $items, PaymentPlanData $plan, int $daysAgo, Currency $currency = Currency::Usd) use ($invoices, $product) {
            $invoice = $invoices->create(new CreateInvoiceData(
                customerId: $customerId,
                sellerId: $seller,
                priceTier: null, // السعر الأول
                currency: $currency,
                notes: self::MARK,
                items: array_map(fn ($i) => new InvoiceItemData($product($i[0]), $i[1], $i[2] ?? null), $items),
                payment: $plan,
            ));

            $at = now()->subDays($daysAgo)->setTime(10 + $daysAgo % 8, 15);
            Invoice::whereKey($invoice->id)->update(['finalized_at' => $at, 'created_at' => $at]);

            return $invoice->refresh();
        };

        $full = fn (Currency $c = Currency::Usd) => new PaymentPlanData(PaymentMode::Full, $c, PaymentMethod::Cash, null, null);
        // دفعة جزئية = بيع دين وبعدين دفعة على الفاتورة
        $payLater = fn (Invoice $invoice, float $amount, Currency $c) => $payments->payInvoice(
            $invoice, new PaymentData($amount, $c, PaymentMethod::Cash, null, $admin)
        );
        $debt = fn (?string $due) => new PaymentPlanData(PaymentMode::Debt, Currency::Usd, PaymentMethod::Cash, $due, null);

        // 1) صيدلية النور - مدفوعة كاملة بالدولار (وركر 1)
        $sell($worker1, $customer('0500000000'), [['MED-001', 20], ['MED-004', 10], ['MED-012', 30]], $full(), 12);

        // 2) طالب - مدفوعة كاملة بالليرة (وركر 1)
        $sell($worker1, $customer('0966555111'), [['MED-001', 2], ['SUP-001', 1], ['DEV-004', 1]], $full(Currency::Syp), 9);

        // 3) طبيبة - دفعة جزئية 20$ (وركر 2)
        $payLater($sell($worker2, $customer('0500000001'), [['DEV-001', 1], ['MED-006', 2]], $debt(now()->addDays(20)->toDateString()), 7), 20, Currency::Usd);

        // 4) صيدلية الشام - دين كامل ومتأخر (أدمن)
        $sell($admin, $customer('0944333444'), [['MED-002', 30], ['MED-011', 20], ['SUP-005', 5]], $debt(now()->subDays(3)->toDateString()), 25);

        // 5) زبون عموم - مدفوعة (وركر 2)
        $sell($worker2, $customer('0988777666'), [['CARE-003', 2], ['CARE-004', 1], ['MED-009', 1]], $full(), 4);

        // 6) صيدلية الياسمين - دفعة جزئية بالليرة (أدمن)
        $payLater($sell($admin, $customer('0944111222'), [['SUP-003', 4], ['SUP-004', 50], ['SUP-002', 10]], $debt(now()->addDays(10)->toDateString()), 3, Currency::Syp), 3000, Currency::Syp);

        // 7) طالبة - دين (وركر 1)
        $sell($worker1, $customer('0966555222'), [['MED-010', 1], ['MED-009', 2]], $debt(now()->addDays(30)->toDateString()), 2);

        // 8) عيادة الأسنان - دين وبعدين سدّدت الباقي => فاتورة جديدة (تسديد دين)
        $debtInvoice = $sell($worker2, $customer('0955123123'), [['SUP-001', 3], ['SUP-002', 4], ['CARE-003', 5]], $debt(now()->addDays(15)->toDateString()), 15);
        $reissue->settle($debtInvoice, new SettleInvoiceData(null, Currency::Syp, PaymentMethod::Cash, 'تسديد كامل الدين', $admin));

        // 9) محل سعاد - مدفوعة، رجّعت عنصر => انلغت وطلعت فاتورة جديدة (الفرق رصيد إلها)
        $returned = $sell($worker1, $customer('0988777555'), [['DEV-002', 1], ['DEV-003', 2], ['MED-003', 3]], $full(), 6);
        $item = $returned->items()->where('product_id', $product('DEV-003'))->first();
        $reissue->reissueAfterReturn($returned, new ReissueInvoiceData(
            settlement: ReturnSettlement::StoreCredit,
            refundCurrency: Currency::Usd,
            refundMethod: PaymentMethod::Cash,
            reason: 'علبة شرائح زيادة',
            actorId: $admin,
            items: [new \App\DTOs\ReturnItemData($item->id, 1, true)],
        ));

        // 10) مسودة لسا ما خلصت (وركر 2)
        $draft = $invoices->startDraft(new StartInvoiceData($customer('0500000002'), $worker2, null, self::MARK.' مسودة'));
        $invoices->addItem($draft, new AddInvoiceItemData(
            productId: $product('MED-007'), barcode: null, quantity: 3, adjustedUnitPrice: null, currency: Currency::Usd, actorId: $worker2,
        ));
    }
}

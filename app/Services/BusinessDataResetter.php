<?php

namespace App\Services;

use App\Enums\PurchaseInvoiceStatus;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/**
 * تصفير بيانات الشغل كلها (business:reset): بيضلوا المستخدمين وتسجيل دخولهم والفئات والوحدات وسعر الصرف.
 * المنتجات بتضل بأسعارها وصورها، وكميتها بتصير صفر لأن حركاتها انمسحت، إلا إذا انطلب مسحها كمان.
 */
class BusinessDataResetter
{
    /** بترتيب المسح: الجدول قبل الجدول يلي بيأشّر عليه */
    public const BUSINESS = [
        'invoice_audits', 'ai_scans', 'stock_movements', 'payment_allocations', 'invoice_return_items', 'invoice_returns',
        'payments', 'invoice_items', 'invoices', 'purchase_invoice_items', 'purchase_invoices', 'customers',
    ];

    public const PRODUCTS = ['product_images', 'product_units', 'products'];

    public function __construct(private readonly ConnectionInterface $db) {}

    /** @return list<string> */
    public function tables(bool $withProducts): array
    {
        return $withProducts ? [...self::BUSINESS, ...self::PRODUCTS] : self::BUSINESS;
    }

    /**
     * كل شي أو ولا شي. كل سطر بينمسح لازم يكون بالنسخة الاحتياطية:
     * إذا انضاف شي بعد النسخة (بيعة مثلاً) ما بيتطابق العدد وبيرجع كل شي متل ما كان.
     *
     * @param  array<string, int>  $backedUp  عدد السطور بكل جدول بالنسخة
     */
    public function reset(bool $withProducts, array $backedUp): void
    {
        $this->db->transaction(function () use ($withProducts, $backedUp) {
            if (! $withProducts) {
                $this->undoPurchaseCosts();
            }
            // الفاتورة بتأشّر على بديلتها بنفس الجدول
            $this->db->table('invoices')->update(['replaces_invoice_id' => null, 'replaced_by_invoice_id' => null]);

            foreach ($this->tables($withProducts) as $table) {
                $deleted = $this->db->table($table)->delete();
                if ($deleted !== ($backedUp[$table] ?? null)) {
                    throw new RuntimeException("تغيّر جدول {$table} بعد النسخة الاحتياطية، لأن أحداً يستخدم النظام الآن. أعد المحاولة.");
                }
            }

            if (! $withProducts) {
                $this->db->table('products')->where('stock_quantity', '!=', 0)->update(['stock_quantity' => 0, 'updated_at' => now()]);
            }
        });
    }

    /** أرقام الفواتير من الـ id، فبترجع تبلّش من 1. ALTER بتعمل commit بـ MySQL، فلازم تكون بعد reset مو جوّاتها */
    public function restartNumbering(bool $withProducts): void
    {
        if (! in_array($this->db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach ($this->tables($withProducts) as $table) {
            $this->db->statement("ALTER TABLE `{$table}` AUTO_INCREMENT = 1");
        }
    }

    /** متل إلغاء فاتورة الشراء: التكلفة بترجع لقبلها، إلا إذا حدا غيّرها بعدها */
    private function undoPurchaseCosts(): void
    {
        $lines = $this->db->table('purchase_invoice_items AS i')
            ->join('purchase_invoices AS p', 'p.id', '=', 'i.purchase_invoice_id')
            ->where('p.status', '!=', PurchaseInvoiceStatus::Cancelled->value)
            ->whereNotNull('i.unit_cost_usd')
            ->orderByDesc('i.id')
            ->get(['i.product_id', 'i.unit_cost_usd', 'i.unit_factor', 'i.previous_cost_price_usd']);

        foreach ($lines as $line) {
            $cost = round((float) $line->unit_cost_usd / $line->unit_factor, 4);
            $this->db->table('products')->where('id', $line->product_id)
                ->whereBetween('cost_price_usd', [$cost - 0.00005, $cost + 0.00005])
                ->update(['cost_price_usd' => (float) $line->previous_cost_price_usd > 0 ? $line->previous_cost_price_usd : null]);
        }
    }
}

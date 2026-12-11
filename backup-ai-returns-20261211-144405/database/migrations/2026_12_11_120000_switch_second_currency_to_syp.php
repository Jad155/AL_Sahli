<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * العملة الثانية صارت الليرة السورية بدل الدرهم.
 * - إعادة تسمية usd_to_aed إلى usd_to_syp
 * - إضافة سعر صرف بالليرة (DEFAULT_USD_TO_SYP) كسعر حالي
 * - البيانات القديمة كانت بأسعار الدرهم، فتتحول لسعر الليرة الجديد،
 *   والدفعات/المرتجعات المسجلة بالدرهم تتحول لقيمتها بالدولار (المخزنة أصلاً).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('exchange_rates', 'usd_to_aed')) {
            Schema::table('exchange_rates', function (Blueprint $table) {
                $table->renameColumn('usd_to_aed', 'usd_to_syp');
            });
        }

        // بدون سقف عملي لسعر الصرف (مثلاً 15000 لليرة القديمة أو 150.12 للجديدة)
        foreach (['exchange_rates' => 'usd_to_syp', 'invoices' => 'exchange_rate', 'payments' => 'exchange_rate', 'invoice_returns' => 'exchange_rate'] as $tableName => $column) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, fn (Blueprint $table) => $table->decimal($column, 20, 6)->change());
            }
        }

        // المبالغ بالليرة أكبر بكثير من الدرهم
        Schema::table('payments', fn (Blueprint $table) => $table->decimal('amount', 20, 4)->change());

        if (Schema::hasTable('invoice_returns')) {
            Schema::table('invoice_returns', fn (Blueprint $table) => $table->decimal('refund_amount', 20, 4)->nullable()->change());
        }

        $hadData = DB::table('exchange_rates')->exists();

        if (! $hadData) {
            return; // تنصيب جديد: الـ seeder يضيف السعر
        }

        $rate = (float) config('pricing.default_usd_to_syp', 150);

        DB::transaction(function () use ($rate) {
            DB::table('exchange_rates')->insert([
                'usd_to_syp' => $rate,
                'set_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('invoices')->update(['exchange_rate' => $rate]);

            DB::table('payments')->where('currency', 'aed')->update([
                'currency' => 'usd',
                'amount' => DB::raw('amount_usd'),
            ]);
            DB::table('payments')->update(['exchange_rate' => $rate]);

            if (Schema::hasTable('invoice_returns')) {
                DB::table('invoice_returns')->where('refund_currency', 'aed')->update([
                    'refund_currency' => 'usd',
                    'refund_amount' => DB::raw('refund_usd'),
                ]);
                DB::table('invoice_returns')->update(['exchange_rate' => $rate]);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('exchange_rates', 'usd_to_syp')) {
            Schema::table('exchange_rates', function (Blueprint $table) {
                $table->renameColumn('usd_to_syp', 'usd_to_aed');
            });
        }
    }
};

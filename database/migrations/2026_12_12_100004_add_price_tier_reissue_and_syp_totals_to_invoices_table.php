<?php

use App\Support\SypRounding;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * الفواتير:
 * - price_tier بدل sale_type (فئة السعر = دور الزبون وقت البيع)
 *   retail => public و wholesale => pharmacist
 * - status صار نص عادي (لنضيف replaced)
 * - replaces_invoice_id / replaced_by_invoice_id / reissue_reason للفاتورة البديلة
 *   (بعد المرتجع أو تسديد الدين)
 * - real_total_syp / adjusted_total_syp = مجموع أسعار الليرة المقرّبة
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('status', 20)->default('draft')->change();
            $table->string('price_tier', 20)->default('public')->after('seller_id');
            $table->decimal('real_total_syp', 20, 2)->default(0)->after('adjusted_total_usd');
            $table->decimal('adjusted_total_syp', 20, 2)->default(0)->after('real_total_syp');
            $table->foreignId('replaces_invoice_id')->nullable()->after('notes')->constrained('invoices')->nullOnDelete();
            $table->foreignId('replaced_by_invoice_id')->nullable()->after('replaces_invoice_id')->constrained('invoices')->nullOnDelete();
            $table->string('reissue_reason', 20)->nullable()->after('replaced_by_invoice_id');
        });

        if (Schema::hasColumn('invoices', 'sale_type')) {
            DB::table('invoices')->where('sale_type', 'wholesale')->update(['price_tier' => 'pharmacist']);
            DB::table('invoices')->where('sale_type', 'retail')->update(['price_tier' => 'public']);

            Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('sale_type'));
        }

        // مجاميع الليرة المقرّبة للفواتير الموجودة
        DB::table('invoices')->orderBy('id')->select(['id', 'exchange_rate'])->each(function ($invoice) {
            $rate = (float) $invoice->exchange_rate;
            $real = 0.0;
            $adjusted = 0.0;

            foreach (DB::table('invoice_items')->where('invoice_id', $invoice->id)->get() as $item) {
                $real += $item->quantity * SypRounding::unitPrice($item->real_unit_price_usd, $rate);
                $adjusted += $item->quantity * SypRounding::unitPrice($item->adjusted_unit_price_usd, $rate);
            }

            DB::table('invoices')->where('id', $invoice->id)->update([
                'real_total_syp' => round($real, 2),
                'adjusted_total_syp' => round($adjusted, 2),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->enum('sale_type', ['retail', 'wholesale'])->default('retail')->after('seller_id');
        });

        DB::table('invoices')->where('price_tier', 'pharmacist')->update(['sale_type' => 'wholesale']);

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replaces_invoice_id');
            $table->dropConstrainedForeignId('replaced_by_invoice_id');
            $table->dropColumn(['price_tier', 'real_total_syp', 'adjusted_total_syp', 'reissue_reason']);
        });
    }
};

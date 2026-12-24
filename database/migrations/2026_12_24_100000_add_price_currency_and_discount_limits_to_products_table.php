<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - price_currency: المنتج مسعّر بالدولار أو بالليرة. المسعّر بالليرة سعره محفوظ بـ first/second_price_syp متل ما انكتب.
 * - السعر أو التكلفة الناقصة صارت null بدل صفر (وعلى سطور الفواتير القديمة كمان).
 * - أقصى خصم لكل سعر (null = بلا حد).
 */
return new class extends Migration
{
    private const PRICES = ['cost_price_usd', 'first_price_usd', 'second_price_usd'];

    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            foreach (self::PRICES as $column) {
                $table->decimal($column, 12, 4)->nullable()->default(null)->change();
            }

            $table->string('price_currency', 3)->default('usd')->after('second_price_usd');
            $table->decimal('first_price_syp', 14, 2)->nullable()->after('price_currency');
            $table->decimal('second_price_syp', 14, 2)->nullable()->after('first_price_syp');
            $table->decimal('first_max_discount_percent', 5, 2)->nullable()->after('second_price_syp');
            $table->decimal('second_max_discount_percent', 5, 2)->nullable()->after('first_max_discount_percent');
        });

        foreach (['invoice_items', 'invoice_return_items'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->decimal('cost_price_usd', 12, 4)->nullable()->change());
            DB::table($table)->where('cost_price_usd', 0)->update(['cost_price_usd' => null]);
        }

        foreach (self::PRICES as $column) {
            DB::table('products')->where($column, 0)->update([$column => null]);
        }
    }

    public function down(): void
    {
        // المسعّر بالليرة بيرجع بالدولار على آخر سعر صرف
        $rate = (float) (DB::table('exchange_rates')->orderByDesc('id')->value('usd_to_syp') ?? config('pricing.default_usd_to_syp'));
        foreach (['first', 'second'] as $tier) {
            DB::table('products')->where('price_currency', 'syp')->whereNotNull("{$tier}_price_syp")
                ->update(["{$tier}_price_usd" => DB::raw("ROUND({$tier}_price_syp / {$rate}, 4)")]);
        }

        foreach (self::PRICES as $column) {
            DB::table('products')->whereNull($column)->update([$column => 0]);
        }

        foreach (['invoice_items', 'invoice_return_items'] as $table) {
            DB::table($table)->whereNull('cost_price_usd')->update(['cost_price_usd' => 0]);
            Schema::table($table, fn (Blueprint $t) => $t->decimal('cost_price_usd', 12, 4)->nullable(false)->change());
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['price_currency', 'first_price_syp', 'second_price_syp', 'first_max_discount_percent', 'second_max_discount_percent']);

            foreach (self::PRICES as $column) {
                $table->decimal($column, 12, 4)->nullable(false)->default(0)->change();
            }
        });
    }
};

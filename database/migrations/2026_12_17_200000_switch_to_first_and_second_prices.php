<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * الأسعار صارت 3 بس لكل منتج: سعر أول + سعر ثاني + سعر التكلفة (للسوبر أدمن بس).
 * - المنتجات: public_price_usd => first_price_usd و pharmacist_price_usd => second_price_usd
 *   وسعر الطالب والطبيب بينحذفوا.
 * - الزبائن: role (طالب/طبيب/صيدلي/عموم) => price_tier (first/second): الصيدلي => second والباقي => first
 * - الفواتير: price_tier نفس التحويل (الفواتير القديمة بتحافظ على أسعار بنودها، ما بيتغيّر شي فيها)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('first_price_usd', 12, 4)->default(0)->after('cost_price_usd');
            $table->decimal('second_price_usd', 12, 4)->default(0)->after('first_price_usd');
        });

        DB::table('products')->update([
            'first_price_usd' => DB::raw('public_price_usd'),
            'second_price_usd' => DB::raw('pharmacist_price_usd'),
        ]);

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['student_price_usd', 'doctor_price_usd', 'pharmacist_price_usd', 'public_price_usd']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('price_tier', 20)->default('first')->index()->after('shop_name');
        });

        DB::table('customers')->update([
            'price_tier' => DB::raw("CASE WHEN role = 'pharmacist' THEN 'second' ELSE 'first' END"),
        ]);

        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn('role');
        });

        DB::table('invoices')->update([
            'price_tier' => DB::raw("CASE WHEN price_tier IN ('pharmacist', 'second') THEN 'second' ELSE 'first' END"),
        ]);

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('price_tier', 20)->default('first')->change();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('student_price_usd', 12, 4)->default(0)->after('cost_price_usd');
            $table->decimal('doctor_price_usd', 12, 4)->default(0)->after('student_price_usd');
            $table->decimal('pharmacist_price_usd', 12, 4)->default(0)->after('doctor_price_usd');
            $table->decimal('public_price_usd', 12, 4)->default(0)->after('pharmacist_price_usd');
        });

        DB::table('products')->update([
            'student_price_usd' => DB::raw('first_price_usd'),
            'doctor_price_usd' => DB::raw('first_price_usd'),
            'public_price_usd' => DB::raw('first_price_usd'),
            'pharmacist_price_usd' => DB::raw('second_price_usd'),
        ]);

        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['first_price_usd', 'second_price_usd']));

        Schema::table('customers', function (Blueprint $table) {
            $table->string('role', 20)->default('public')->index()->after('shop_name');
        });

        DB::table('customers')->update([
            'role' => DB::raw("CASE WHEN price_tier = 'second' THEN 'pharmacist' ELSE 'public' END"),
        ]);

        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['price_tier']);
            $table->dropColumn('price_tier');
        });

        DB::table('invoices')->update([
            'price_tier' => DB::raw("CASE WHEN price_tier = 'second' THEN 'pharmacist' ELSE 'public' END"),
        ]);

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('price_tier', 20)->default('public')->change();
        });
    }
};

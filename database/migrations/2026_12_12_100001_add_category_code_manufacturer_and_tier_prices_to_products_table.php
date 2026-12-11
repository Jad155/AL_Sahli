<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * المنتجات:
 * - category_id (الفئة/التصنيف) + product_code (رمز المنتج) + manufacturer (الشركة المصنعة)
 * - أسعار حسب دور الزبون: cost (سعر الشراء يلي جايبو فيه) + طالب + طبيب + صيدلي + عموم
 *   retail_price_usd => public_price_usd و wholesale_price_usd => pharmacist_price_usd
 *   وسعر الطالب والطبيب بيبدأ مثل سعر العموم (عدّلهم من الـ API)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('id')->constrained('categories')->nullOnDelete();
            $table->string('product_code', 50)->nullable()->unique()->after('name');
            $table->string('manufacturer')->nullable()->index()->after('product_code');
        });

        if (Schema::hasColumn('products', 'retail_price_usd')) {
            Schema::table('products', fn (Blueprint $table) => $table->renameColumn('retail_price_usd', 'public_price_usd'));
        }

        if (Schema::hasColumn('products', 'wholesale_price_usd')) {
            Schema::table('products', fn (Blueprint $table) => $table->renameColumn('wholesale_price_usd', 'pharmacist_price_usd'));
        }

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('student_price_usd', 12, 4)->default(0)->after('cost_price_usd');
            $table->decimal('doctor_price_usd', 12, 4)->default(0)->after('student_price_usd');
        });

        DB::table('products')->update([
            'student_price_usd' => DB::raw('public_price_usd'),
            'doctor_price_usd' => DB::raw('public_price_usd'),
        ]);

        // رمز للمنتجات القديمة
        DB::table('products')->whereNull('product_code')->orderBy('id')->select('id')
            ->each(fn ($p) => DB::table('products')->where('id', $p->id)
                ->update(['product_code' => sprintf('P-%05d', $p->id)]));
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
            $table->dropUnique(['product_code']);
            $table->dropIndex(['manufacturer']);
            $table->dropColumn(['product_code', 'manufacturer', 'student_price_usd', 'doctor_price_usd']);
        });

        Schema::table('products', fn (Blueprint $table) => $table->renameColumn('public_price_usd', 'retail_price_usd'));
        Schema::table('products', fn (Blueprint $table) => $table->renameColumn('pharmacist_price_usd', 'wholesale_price_usd'));
    }
};

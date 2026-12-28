<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * وحدات القياس والتعبئة (اختيارية لكل منتج):
 * - units: القائمة العامة. الوحدات التمانية بتنضاف هون لأن السيرفر ما بيشغّل السيدر مع كل رفع.
 * - product_units: وحدات المنتج. الوحدة الأساسية سعرها وباركودها وحد خصمها من جدول products، فأعمدتها هون null.
 * - كل سطر بيع أو مرتجع أو شراء بيحفظ اسم وحدته ومعاملها وقتها. السطور القديمة معاملها 1.
 */
return new class extends Migration
{
    private const NAMES = ['قطعة', 'علبة', 'كيس', 'عبوة', 'زوج', 'لفة', 'صندوق', 'كرتونة'];

    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::table('units')->insert(array_map(
            fn (string $name) => ['name' => $name, 'created_at' => now(), 'updated_at' => now()],
            self::NAMES,
        ));

        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('factor'); // كم وحدة أساسية فيها
            $table->boolean('is_base')->default(false);
            // السعر بعملة المنتج (price_currency) متل جدول products
            $table->decimal('first_price_usd', 12, 4)->nullable();
            $table->decimal('second_price_usd', 12, 4)->nullable();
            $table->decimal('first_price_syp', 14, 2)->nullable();
            $table->decimal('second_price_syp', 14, 2)->nullable();
            $table->string('barcode')->nullable()->unique();
            // null = نفس نسبة المنتج
            $table->decimal('first_max_discount_percent', 5, 2)->nullable();
            $table->decimal('second_max_discount_percent', 5, 2)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes(); // الوحدة المشالة من المنتج بتضل لسطور المسودات القديمة
        });

        foreach (['invoice_items', 'purchase_invoice_items'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('product_unit_id')->nullable()->after('product_name')->constrained('product_units')->nullOnDelete();
            });
        }

        foreach (['invoice_items', 'invoice_return_items', 'purchase_invoice_items'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('unit_name', 50)->nullable()->after('product_name');
                $table->integer('unit_factor')->default(1)->after('unit_name'); // بلا unsigned: التقارير بتضربه بكمية المرتجع السالبة
            });
        }
    }

    public function down(): void
    {
        foreach (['invoice_items', 'purchase_invoice_items'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('product_unit_id'));
        }

        foreach (['invoice_items', 'invoice_return_items', 'purchase_invoice_items'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['unit_name', 'unit_factor']));
        }

        Schema::dropIfExists('product_units');
        Schema::dropIfExists('units');
    }
};

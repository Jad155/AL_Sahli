<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name')->index();
            $table->string('barcode')->nullable()->unique();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();

            // كل الأسعار بالدولار (العملة الأساسية)، والدرهم يُحسب بسعر الصرف
            $table->decimal('cost_price_usd', 12, 4)->default(0);       // سعر الشراء
            $table->decimal('wholesale_price_usd', 12, 4)->default(0);  // سعر الجملة
            $table->decimal('retail_price_usd', 12, 4)->default(0);     // سعر المفرق

            $table->integer('stock_quantity')->default(0);
            $table->integer('min_stock_alert')->default(0);
            $table->boolean('is_active')->default(true);

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
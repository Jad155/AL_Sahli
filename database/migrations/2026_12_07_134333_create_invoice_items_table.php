<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();

            $table->string('product_name');          // نسخة من الاسم وقت البيع
            $table->integer('quantity');

            $table->decimal('cost_price_usd', 12, 4);          // لحساب الربح لاحقاً
            $table->decimal('real_unit_price_usd', 12, 4);     // السعر الحقيقي
            $table->decimal('adjusted_unit_price_usd', 12, 4); // السعر المعدّل (للزبون)

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
    }
};
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_number')->unique();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->decimal('exchange_rate', 12, 6);
            $table->decimal('total_usd', 14, 4);
            $table->decimal('credit_applied_usd', 14, 4)->default(0); // خُصم من دين الفاتورة
            $table->decimal('store_credit_usd', 14, 4)->default(0);    // أُضيف رصيداً للزبون
            $table->decimal('refund_usd', 14, 4)->default(0);          // دُفع للزبون

            $table->string('refund_currency', 3)->nullable();
            $table->decimal('refund_amount', 14, 4)->nullable();
            $table->string('refund_method', 20)->nullable();

            $table->foreignId('credit_payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('store_credit_payment_id')->nullable()->constrained('payments')->nullOnDelete();

            $table->string('reason')->nullable();
            $table->boolean('window_overridden')->default(false);
            $table->timestamp('returned_at')->useCurrent();
            $table->timestamps();

            $table->index('returned_at');
        });

        Schema::create('invoice_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_return_id')->constrained('invoice_returns')->cascadeOnDelete();
            $table->foreignId('invoice_item_id')->constrained('invoice_items')->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();

            $table->string('product_name');
            $table->integer('quantity');
            $table->boolean('restocked')->default(true);

            // نسخة من الأسعار وقت الإرجاع (لا تتأثر بأي تعديل لاحق)
            $table->decimal('real_unit_price_usd', 12, 4);
            $table->decimal('adjusted_unit_price_usd', 12, 4);
            $table->decimal('cost_price_usd', 12, 4);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_return_items');
        Schema::dropIfExists('invoice_returns');
    }
};
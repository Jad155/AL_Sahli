<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();

            $table->enum('sale_type', ['retail', 'wholesale'])->default('retail');
            $table->decimal('exchange_rate', 12, 6);

            $table->decimal('real_total_usd', 14, 4)->default(0);
            $table->decimal('adjusted_total_usd', 14, 4)->default(0);

            $table->enum('status', ['draft', 'final', 'cancelled'])->default('draft');
            $table->text('notes')->nullable();
            $table->timestamp('finalized_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'finalized_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
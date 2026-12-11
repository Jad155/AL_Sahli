<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('paid_usd', 14, 4)->default(0)->after('adjusted_total_usd');
            $table->string('payment_status')->default('unpaid')->after('paid_usd');
            $table->date('due_date')->nullable()->after('payment_status');

            $table->index(['customer_id', 'payment_status']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['customer_id', 'payment_status']);
            $table->dropColumn(['paid_usd', 'payment_status', 'due_date']);
        });
    }
};
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('returned_usd', 14, 4)->default(0)->after('paid_usd');
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->integer('returned_quantity')->default(0)->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn('returned_quantity');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('returned_usd');
        });
    }
};
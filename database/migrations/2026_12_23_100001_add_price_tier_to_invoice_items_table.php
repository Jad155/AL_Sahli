<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** فئة السعر (أول/ثاني) صارت على كل سطر. السطور القديمة بتاخد فئة فاتورتها. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->string('price_tier', 20)->default('first')->after('quantity');
        });

        DB::table('invoice_items')->update([
            'price_tier' => DB::raw("COALESCE((SELECT invoices.price_tier FROM invoices WHERE invoices.id = invoice_items.invoice_id), 'first')"),
        ]);
    }

    public function down(): void
    {
        Schema::table('invoice_items', fn (Blueprint $table) => $table->dropColumn('price_tier'));
    }
};

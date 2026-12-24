<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** type كان enum ثابت، صار نص حتى يقبل import (استيراد الكميات من إكسل). القيم المسموحة بـ StockMovementType. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', fn (Blueprint $table) => $table->string('type', 20)->change());
    }

    public function down(): void
    {
        DB::table('stock_movements')->where('type', 'import')->update(['type' => 'adjustment']);
        Schema::table('stock_movements', fn (Blueprint $table) => $table->enum('type', ['purchase', 'sale', 'adjustment', 'return'])->change());
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * الزبائن: اسم المحل (اختياري) + الدور (طالب/طبيب/صيدلي/عموم)
 * الدور هو يلي بيحدد أي سعر بينحسب بالفاتورة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('shop_name')->nullable()->after('name');
            $table->string('role', 20)->default('public')->index()->after('shop_name');
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['name']);
            $table->dropIndex(['role']);
            $table->dropColumn(['shop_name', 'role']);
        });
    }
};

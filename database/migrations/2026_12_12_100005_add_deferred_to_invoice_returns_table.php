<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مرتجع "مؤجل التسوية": الزبون كبس على العنصر ورجع عالمخزون،
 * والحساب المالي بيصير لما تطلع الفاتورة الجديدة (reissue).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_returns', function (Blueprint $table) {
            $table->boolean('deferred')->default(false)->after('window_overridden');
            $table->foreignId('reissued_invoice_id')->nullable()->after('deferred')->constrained('invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reissued_invoice_id');
            $table->dropColumn('deferred');
        });
    }
};

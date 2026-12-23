<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** سجل الفاتورة: كل إلغاء وتعديل فاتورة نهائية وإبطال دفعة، مع السبب ومين عملها وإيمتى */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // null = النظام (انتهاء مدة المسودة)
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);
            $table->string('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->string('cancel_reason')->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_invoices', fn (Blueprint $table) => $table->dropColumn('cancel_reason'));
        Schema::dropIfExists('invoice_audits');
    }
};

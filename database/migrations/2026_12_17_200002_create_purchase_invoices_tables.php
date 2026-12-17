<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * فواتير الشراء: بضاعة جديدة داخلة عالمستودع (بتزيد المخزون).
 * للسوبر أدمن والأدمن. الأسعار (التكلفة) بيشوفها السوبر أدمن بس.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('purchase_number')->unique();              // PUR-202612-00001
            $table->string('supplier_name')->nullable();              // المورّد
            $table->string('supplier_invoice_number')->nullable();    // رقم فاتورة المورّد
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // مين دخّلها
            $table->decimal('exchange_rate', 14, 6);                  // سعر الصرف وقت الشراء
            $table->string('currency', 3)->default('usd');            // العملة يلي انكتبت فيها الأسعار
            $table->decimal('total_usd', 14, 4)->default(0);
            $table->decimal('total_syp', 18, 2)->default(0);
            $table->unsignedInteger('items_count')->default(0);
            $table->unsignedInteger('total_quantity')->default(0);
            $table->string('status', 20)->default('final');           // final | cancelled
            $table->date('purchased_at');
            $table->text('notes')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'purchased_at']);
            $table->index('supplier_name');
        });

        Schema::create('purchase_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('product_name');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost_usd', 12, 4)->nullable();      // null = ما انكتب سعر
            $table->decimal('line_total_usd', 14, 4)->default(0);
            // سعر التكلفة القديم بالمنتج (لنرجعو إذا انلغت فاتورة الشراء)
            $table->decimal('previous_cost_price_usd', 12, 4)->nullable();
            $table->timestamps();

            $table->index(['product_id', 'purchase_invoice_id']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('purchase_invoice_id')->nullable()->after('invoice_id')
                ->constrained('purchase_invoices')->nullOnDelete();
            // 'purchase' = من فاتورة شراء
            $table->string('source', 20)->default('manual')->change();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('purchase_invoice_id');
        });

        Schema::dropIfExists('purchase_invoice_items');
        Schema::dropIfExists('purchase_invoices');
    }
};

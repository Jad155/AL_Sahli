<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** مدة المسودة. المسودات المفتوحة هلق بتاخد مدة كاملة من وقت الـ migrate (ما بتنلغى فجأة). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('finalized_at');
            $table->index(['status', 'expires_at']);
        });

        $ttl = (int) config('invoices.draft_ttl_minutes', 120);

        if ($ttl > 0) {
            DB::table('invoices')->where('status', 'draft')->update(['expires_at' => now()->addMinutes($ttl)]);
        }
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['status', 'expires_at']);
            $table->dropColumn('expires_at');
        });
    }
};

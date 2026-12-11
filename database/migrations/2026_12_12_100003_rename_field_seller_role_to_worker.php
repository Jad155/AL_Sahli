<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** الدور الثالث صار اسمو worker بدل field_seller */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('role', 'field_seller')->update(['role' => 'worker']);

        Schema::table('users', fn (Blueprint $table) => $table->string('role')->default('worker')->change());
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'worker')->update(['role' => 'field_seller']);

        Schema::table('users', fn (Blueprint $table) => $table->string('role')->default('field_seller')->change());
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** لحد 6 صور للمنتج. الأساسية هي نفسها products.image_path (العمود القديم بيضل) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['product_id', 'sort_order']);
        });

        DB::table('product_images')->insertUsing(
            ['product_id', 'path', 'sort_order', 'created_at', 'updated_at'],
            DB::table('products')->whereNotNull('image_path')->select('id', 'image_path', DB::raw('0'), 'created_at', 'updated_at'),
        );
    }

    public function down(): void
    {
        // الصورة الأساسية محفوظة أصلاً بـ products.image_path
        Schema::dropIfExists('product_images');
    }
};

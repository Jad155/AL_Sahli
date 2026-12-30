<?php

use App\Support\SearchNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** recognition_texts: لحد 5 نصوص مكتوبة على المنتج (رموز، REF، موديلات) للتعرّف عليه من الصورة. null = ما في */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->json('recognition_texts')->nullable()->after('description'));
    }

    public function down(): void
    {
        // نص البحث بيرجع متل قبل، بلا هالنصوص (نفس Product::searchText القديمة)
        DB::table('products')->whereNotNull('recognition_texts')
            ->select(['id', 'name', 'product_code', 'barcode', 'manufacturer'])
            ->chunkById(500, function ($products) {
                $barcodes = DB::table('product_units')->whereIn('product_id', $products->pluck('id'))
                    ->whereNull('deleted_at')->whereNotNull('barcode')->get(['product_id', 'barcode'])->groupBy('product_id');

                foreach ($products as $p) {
                    DB::table('products')->where('id', $p->id)->update(['search_text' => SearchNormalizer::forIndex(
                        $p->name, $p->product_code, $p->barcode, $p->manufacturer, ...($barcodes->get($p->id)?->pluck('barcode')->all() ?? [])
                    )]);
                }
            });

        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('recognition_texts'));
    }
};

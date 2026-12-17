<?php

use App\Support\ProductSearchQuery;
use App\Support\SearchNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سرعة البحث مع كثرة المنتجات:
 * - search_text: الاسم + الرمز + الباركود + الشركة بشكل موحّد (عربي/إنكليزي) + فهرس FULLTEXT (MySQL/MariaDB)
 * - فهارس مركّبة لقائمة المنتجات: (is_active, deleted_at, name) و (category_id, is_active, deleted_at, name) - الحذف الناعم جزء من كل استعلام
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->text('search_text')->nullable()->after('description');
            $table->index(['is_active', 'deleted_at', 'name'], 'products_active_name_index');
            $table->index(['category_id', 'is_active', 'deleted_at', 'name'], 'products_category_active_name_index');
        });

        DB::table('products')->orderBy('id')
            ->select(['id', 'name', 'product_code', 'barcode', 'manufacturer'])
            ->chunkById(1000, function ($rows) {
                // تحديث كل 1000 منتج بأمر واحد (أسرع بكتير من أمر لكل منتج)
                $cases = [];
                $bindings = [];

                foreach ($rows as $p) {
                    $cases[] = 'WHEN ? THEN ?';
                    array_push($bindings, $p->id, SearchNormalizer::forIndex($p->name, $p->product_code, $p->barcode, $p->manufacturer));
                }

                $ids = $rows->pluck('id')->all();

                DB::update(
                    'UPDATE products SET search_text = CASE id '.implode(' ', $cases).' END WHERE id IN ('
                    .implode(',', array_fill(0, count($ids), '?')).')',
                    [...$bindings, ...$ids],
                );
            });

        if ($this->supportsFullText()) {
            Schema::table('products', fn (Blueprint $table) => $table->fullText('search_text', 'products_search_text_fulltext'));
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if ($this->supportsFullText()) {
                $table->dropFullText('products_search_text_fulltext');
            }

            $table->dropIndex('products_active_name_index');
        });

        // MySQL بيستخدم الفهرس المركّب للـ foreign key تبع category_id، فلازم فهرس بديل قبل الحذف
        if (! Schema::hasIndex('products', ['category_id'])) {
            Schema::table('products', fn (Blueprint $table) => $table->index('category_id', 'products_category_id_index'));
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_category_active_name_index');
            $table->dropColumn('search_text');
        });
    }

    private function supportsFullText(): bool
    {
        // PRODUCT_SEARCH_DRIVER=like => بدون FULLTEXT (مثلاً TiDB)
        return ProductSearchQuery::usesFullText();
    }
};

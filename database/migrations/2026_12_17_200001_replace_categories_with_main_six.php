<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * الفئات الجديدة: بشري - مخابر - أسنان - صيادلة - مشدات - أجهزة طبية (كلهن فئات رئيسية).
 * - المنتجات يلي كانت بالفئات القديمة المعروفة بتنتقل للفئة الجديدة المناسبة (MAP تحت).
 * - أي منتج بفئة قديمة مو معروفة بيضل بدون فئة (category_id = null) لتحطلو فئة من التطبيق.
 * - الفئات القديمة بتنحذف حذف ناعم (soft delete)، يعني بترجع إذا لزم.
 */
return new class extends Migration
{
    private const MAIN = [
        'بشري' => 'مستلزمات وأدوية الطب البشري',
        'مخابر' => 'مستلزمات المخابر والتحاليل',
        'أسنان' => 'مستلزمات طب الأسنان',
        'صيادلة' => 'منتجات الصيدليات',
        'مشدات' => 'مشدات ودعامات طبية',
        'أجهزة طبية' => 'أجهزة قياس وأجهزة طبية',
    ];

    /** اسم الفئة القديمة => الفئة الجديدة */
    private const MAP = [
        'أدوية' => 'بشري',
        'مسكنات وخافضات حرارة' => 'بشري',
        'مضادات حيوية' => 'بشري',
        'أدوية الضغط والقلب' => 'بشري',
        'أدوية الجهاز الهضمي' => 'بشري',
        'مستلزمات طبية' => 'بشري',
        'قفازات وكمامات' => 'بشري',
        'حقن ومستلزمات تمريض' => 'بشري',
        'ضمادات وشاش' => 'بشري',
        'فيتامينات ومكملات' => 'صيادلة',
        'عناية شخصية' => 'صيادلة',
        'عناية بالبشرة' => 'صيادلة',
        'عناية بالفم والأسنان' => 'أسنان',
        'أجهزة ضغط' => 'أجهزة طبية',
        'أجهزة سكري' => 'أجهزة طبية',
        'موازين حرارة' => 'أجهزة طبية',
    ];

    public function up(): void
    {
        $now = now();
        $newIds = [];
        $order = 0;

        foreach (self::MAIN as $name => $description) {
            $existing = DB::table('categories')->whereNull('parent_id')->where('name', $name)->first();

            if ($existing !== null) {
                DB::table('categories')->where('id', $existing->id)->update([
                    'description' => $description, 'sort_order' => ++$order, 'is_active' => true,
                    'deleted_at' => null, 'updated_at' => $now,
                ]);
                $newIds[$name] = $existing->id;
            } else {
                $newIds[$name] = DB::table('categories')->insertGetId([
                    'parent_id' => null, 'name' => $name, 'description' => $description,
                    'sort_order' => ++$order, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        $old = DB::table('categories')->whereNotIn('id', array_values($newIds))->get(['id', 'name']);

        foreach ($old as $category) {
            $target = isset(self::MAP[$category->name]) ? $newIds[self::MAP[$category->name]] : null;
            DB::table('products')->where('category_id', $category->id)->update(['category_id' => $target]);
        }

        // حذف ناعم لكل الفئات القديمة
        DB::table('categories')->whereIn('id', $old->pluck('id'))->whereNull('deleted_at')
            ->update(['deleted_at' => $now, 'is_active' => false]);
    }

    public function down(): void
    {
        // ما في رجوع تلقائي لربط المنتجات بالفئات القديمة. الفئات القديمة بترجع بإلغاء الحذف الناعم.
        DB::table('categories')->whereNotIn('name', array_keys(self::MAIN))->whereNotNull('deleted_at')
            ->update(['deleted_at' => null, 'is_active' => true]);
    }
};

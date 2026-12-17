<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

/**
 * الفئات الرئيسية للمستودع (بالترتيب).
 * لسا فيك تضيف تصنيفات فرعية تحت أي فئة من الـ API (parent_id).
 */
class CategorySeeder extends Seeder
{
    public const MAIN = [
        'بشري' => 'مستلزمات وأدوية الطب البشري',
        'مخابر' => 'مستلزمات المخابر والتحاليل',
        'أسنان' => 'مستلزمات طب الأسنان',
        'صيادلة' => 'منتجات الصيدليات',
        'مشدات' => 'مشدات ودعامات طبية',
        'أجهزة طبية' => 'أجهزة قياس وأجهزة طبية',
    ];

    public function run(): void
    {
        $order = 0;

        foreach (self::MAIN as $name => $description) {
            $category = Category::withTrashed()->firstOrNew(['name' => $name, 'parent_id' => null]);
            $category->fill(['description' => $description, 'sort_order' => ++$order, 'is_active' => true]);
            $category->deleted_at = null;
            $category->save();
        }
    }
}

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
    /** key => [الاسم, الوصف, اسم السعر الأول, اسم السعر الثاني]. key ثابت (تطبيق Flutter بيعتمد عليه) */
    public const MAIN = [
        'human' => ['بشري', 'مستلزمات وأدوية الطب البشري', 'طبيب', 'عموم'],
        'labs' => ['مخابر', 'مستلزمات المخابر والتحاليل', 'طبيب', 'عموم'],
        'dental' => ['أسنان', 'مستلزمات طب الأسنان', 'طبيب', 'طالب'],
        'pharmacists' => ['صيادلة', 'منتجات الصيدليات', 'صيدلي', 'عموم'],
        'braces' => ['مشدات', 'مشدات ودعامات طبية', 'صيدلي', 'عموم'],
        'medical_devices' => ['أجهزة طبية', 'أجهزة قياس وأجهزة طبية', 'صيدلي', 'عموم'],
    ];

    public function run(): void
    {
        $order = 0;

        foreach (self::MAIN as $key => [$name, $description, $first, $second]) {
            $category = Category::withTrashed()->where('key', $key)->first()
                ?? Category::withTrashed()->firstOrNew(['name' => $name, 'parent_id' => null]);
            $category->fill(['key' => $key, 'name' => $name, 'parent_id' => null, 'description' => $description, 'sort_order' => ++$order, 'is_active' => true]);
            // إذا المدير غيّر الأسماء من اللوحة ما منرجّعها
            $category->first_price_label ??= $first;
            $category->second_price_label ??= $second;
            $category->deleted_at = null;
            $category->save();
        }
    }
}

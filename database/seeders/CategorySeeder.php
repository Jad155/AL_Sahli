<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

/** الفئات الرئيسية وتصنيفاتها */
class CategorySeeder extends Seeder
{
    public const TREE = [
        'أدوية' => [
            'description' => 'أدوية بوصفة وبدون وصفة',
            'children' => ['مسكنات وخافضات حرارة', 'مضادات حيوية', 'أدوية الضغط والقلب', 'فيتامينات ومكملات', 'أدوية الجهاز الهضمي'],
        ],
        'مستلزمات طبية' => [
            'description' => 'مستهلكات العيادات والمشافي',
            'children' => ['قفازات وكمامات', 'حقن ومستلزمات تمريض', 'ضمادات وشاش'],
        ],
        'أجهزة طبية' => [
            'description' => 'أجهزة قياس منزلية',
            'children' => ['أجهزة ضغط', 'أجهزة سكري', 'موازين حرارة'],
        ],
        'عناية شخصية' => [
            'description' => 'عناية بالبشرة والفم',
            'children' => ['عناية بالبشرة', 'عناية بالفم والأسنان'],
        ],
    ];

    public function run(): void
    {
        $order = 0;

        foreach (self::TREE as $name => $data) {
            $parent = Category::updateOrCreate(
                ['name' => $name, 'parent_id' => null],
                ['description' => $data['description'], 'sort_order' => ++$order, 'is_active' => true]
            );

            foreach ($data['children'] as $i => $child) {
                Category::updateOrCreate(
                    ['name' => $child, 'parent_id' => $parent->id],
                    ['sort_order' => $i + 1, 'is_active' => true]
                );
            }
        }
    }
}

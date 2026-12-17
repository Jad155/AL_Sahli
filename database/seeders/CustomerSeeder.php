<?php

namespace Database\Seeders;

use App\Enums\PriceTier;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $ownerId = User::where('email', 'superadmin@example.com')->value('id');
        $workerId = User::where('email', 'field@example.com')->value('id');

        $customers = [
            // الزباين القدام (نفس أرقام الهاتف، بيتحدّثوا)
            ['name' => 'د. خالد العلي',    'shop_name' => 'صيدلية النور',        'price_tier' => PriceTier::Second, 'phone' => '0500000000', 'address' => 'دمشق - المزة'],
            ['name' => 'د. منى حداد',      'shop_name' => 'مستوصف الأمل',        'price_tier' => PriceTier::First,     'phone' => '0500000001', 'address' => 'دمشق - ركن الدين'],
            ['name' => 'د. سامي يوسف',     'shop_name' => 'عيادة الشفاء',        'price_tier' => PriceTier::First,     'phone' => '0500000002', 'address' => 'حمص - الوعر'],
            // زباين جداد
            ['name' => 'د. رنا الخطيب',    'shop_name' => 'صيدلية الياسمين',     'price_tier' => PriceTier::Second, 'phone' => '0944111222', 'address' => 'دمشق - الشعلان'],
            ['name' => 'د. عمر الحلبي',    'shop_name' => 'صيدلية الشام',        'price_tier' => PriceTier::Second, 'phone' => '0944333444', 'address' => 'حلب - الفرقان'],
            ['name' => 'د. هبة النجار',    'shop_name' => 'عيادة الأسنان الحديثة', 'price_tier' => PriceTier::First,   'phone' => '0955123123', 'address' => 'اللاذقية - الزراعة'],
            ['name' => 'أحمد السيد',       'shop_name' => null,                  'price_tier' => PriceTier::First,    'phone' => '0966555111', 'address' => 'جامعة دمشق - كلية الطب'],
            ['name' => 'ليلى عثمان',       'shop_name' => null,                  'price_tier' => PriceTier::First,    'phone' => '0966555222', 'address' => 'جامعة دمشق - كلية الصيدلة'],
            ['name' => 'محمود درويش',      'shop_name' => null,                  'price_tier' => PriceTier::First,     'phone' => '0988777666', 'address' => 'دمشق - باب توما'],
            ['name' => 'سعاد قاسم',        'shop_name' => 'محل سعاد للمستلزمات',  'price_tier' => PriceTier::First,     'phone' => '0988777555', 'address' => 'ريف دمشق - جرمانا'],
        ];

        foreach ($customers as $i => $data) {
            Customer::updateOrCreate(
                ['phone' => $data['phone']],
                $data + ['created_by' => $i % 3 === 2 ? $workerId : $ownerId]
            );
        }
    }
}

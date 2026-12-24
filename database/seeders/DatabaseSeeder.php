<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * أساسيات قاعدة جديدة بس: المستخدمين، سعر الصرف، الفئات الرئيسية.
 * المنتجات الحقيقية بتنضاف من ملف الأمين: php artisan products:import "مسار الملف.xlsx"
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            ExchangeRateSeeder::class,
            CategorySeeder::class,
        ]);
    }
}

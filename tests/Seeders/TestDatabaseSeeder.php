<?php

namespace Tests\Seeders;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Seeder;

/** بيانات الاختبارات بس (php artisan test). ما بتوصل للسيرفر: مجلد tests مستثنى من الـ Docker image. */
class TestDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            DatabaseSeeder::class,
            CustomerSeeder::class,
            ProductSeeder::class,
            DemoInvoiceSeeder::class,
        ]);
    }
}

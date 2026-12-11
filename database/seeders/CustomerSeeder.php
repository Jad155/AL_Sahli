<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $ownerId = User::where('email', 'superadmin@example.com')->value('id');

        $customers = [
            ['name' => 'صيدلية النور',   'phone' => '0500000000'],
            ['name' => 'مستوصف الأمل',   'phone' => '0500000001'],
            ['name' => 'عيادة الشفاء',   'phone' => '0500000002'],
        ];

        foreach ($customers as $data) {
            Customer::updateOrCreate(
                ['phone' => $data['phone']],
                $data + ['created_by' => $ownerId]
            );
        }
    }
}
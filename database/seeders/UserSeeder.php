<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['name' => 'Super Admin',    'email' => 'superadmin@example.com', 'phone' => '0933000001', 'role' => UserRole::SuperAdmin],
            ['name' => 'ريم (الريسبشن)', 'email' => 'admin@example.com',      'phone' => '0933000002', 'role' => UserRole::Admin],
            ['name' => 'سامر (وركر)',    'email' => 'field@example.com',      'phone' => '0933000003', 'role' => UserRole::Worker],
            ['name' => 'لين (وركر)',     'email' => 'worker2@example.com',    'phone' => '0933000004', 'role' => UserRole::Worker],
        ];

        foreach ($users as $data) {
            User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                    'password' => 'password',
                    'role' => $data['role'],
                    'is_active' => true,
                ]
            );
        }
    }
}

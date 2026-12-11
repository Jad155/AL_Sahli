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
            ['name' => 'Super Admin',     'email' => 'superadmin@example.com', 'role' => UserRole::SuperAdmin],
            ['name' => 'الريسبشن',        'email' => 'admin@example.com',      'role' => UserRole::Admin],
            ['name' => 'البائع الجوال',   'email' => 'field@example.com',      'role' => UserRole::FieldSeller],
        ];

        foreach ($users as $data) {
            User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => 'password',
                    'role' => $data['role'],
                    'is_active' => true,
                ]
            );
        }
    }
}
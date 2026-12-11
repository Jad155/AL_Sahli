<?php

namespace Database\Seeders;

use App\Models\ExchangeRate;
use App\Models\User;
use Illuminate\Database\Seeder;

class ExchangeRateSeeder extends Seeder
{
    public function run(): void
    {
        if (ExchangeRate::exists()) {
            return;
        }

        ExchangeRate::create([
            'usd_to_aed' => 3.6725,
            'set_by' => User::where('email', 'superadmin@example.com')->value('id'),
        ]);
    }
}
<?php

namespace Database\Seeders;

use App\Enums\UserRole;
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
            'usd_to_syp' => (float) config('pricing.default_usd_to_syp'),
            'set_by' => User::where('role', UserRole::SuperAdmin)->orderBy('id')->value('id'),
        ]);
    }
}
<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * حسابات الفريق (على جهازك وعلى السيرفر): كلمة سر كل واحد = اسمه يلي قبل النقطة أو @ بالإيميل + TEAM_PASSWORD_SUFFIX.
 * الكود عام، فاللاحقة بتنكتب بملف .env بس. إذا فاضية ما بينعمل حسابات الفريق.
 * حساب موجود (نفس الإيميل) ما بيتغير فيه شي، ولا كلمة سره.
 * حسابات التجربة (@example.com) للاختبارات بس.
 */
class UserSeeder extends Seeder
{
    /** accounts:remove-old بيخلّي هالحسابات بس */
    public const TEAM = [
        ['name' => 'سليمان',               'email' => 'sulaiman@sahli.test',   'phone' => '0933000011', 'role' => UserRole::Worker],
        ['name' => 'هادي',                 'email' => 'hadi@sahli.test',       'phone' => '0933000012', 'role' => UserRole::Worker],
        ['name' => 'عبد',                  'email' => 'abd@sahli.test',        'phone' => '0933000013', 'role' => UserRole::Worker],
        ['name' => 'حمد',                  'email' => 'hamad@sahli.test',      'phone' => '0933000014', 'role' => UserRole::Worker],
        ['name' => 'مجد',                  'email' => 'majd@sahli.test',       'phone' => '0933000015', 'role' => UserRole::Worker],
        ['name' => 'فهد ساحلي (أدمن)',      'email' => 'fahd.admin@sahli.test', 'phone' => '0982629908', 'role' => UserRole::Admin],
        ['name' => 'فهد ساحلي (سوبر أدمن)', 'email' => 'fahd.super@sahli.test', 'phone' => '0982629908', 'role' => UserRole::SuperAdmin],
    ];

    public function run(): void
    {
        if (app()->environment('testing')) {
            $this->demoAccounts();

            return;
        }

        $this->teamAccounts();
        $this->firstAdmin();
    }

    private function teamAccounts(): void
    {
        $suffix = (string) config('app.team_password_suffix');

        if (blank($suffix)) {
            $this->command?->warn('ما انعملت حسابات الفريق: حط TEAM_PASSWORD_SUFFIX بملف .env وشغّل السيدر مرة تانية.');

            return;
        }

        foreach (self::TEAM as $data) {
            $firstName = preg_split('/[.@]/', $data['email'])[0];

            $user = User::firstOrCreate(
                ['email' => $data['email']],
                $data + ['password' => $firstName.$suffix, 'is_active' => true],
            );

            $this->command?->line(($user->wasRecentlyCreated ? 'انعمل: ' : 'موجود من قبل، ما تغيّر: ').$data['email']);
        }
    }

    private function demoAccounts(): void
    {
        $users = [
            ['name' => 'Super Admin',    'email' => 'superadmin@example.com', 'phone' => '0933000001', 'role' => UserRole::SuperAdmin],
            ['name' => 'ريم (الريسبشن)', 'email' => 'admin@example.com',      'phone' => '0933000002', 'role' => UserRole::Admin],
            ['name' => 'سامر (وركر)',    'email' => 'field@example.com',      'phone' => '0933000003', 'role' => UserRole::Worker],
            ['name' => 'لين (وركر)',     'email' => 'worker2@example.com',    'phone' => '0933000004', 'role' => UserRole::Worker],
        ];

        foreach ($users as $data) {
            User::firstOrCreate(['email' => $data['email']], $data + ['password' => User::DEFAULT_PASSWORD, 'is_active' => true]);
        }
    }

    /** سيرفر جديد بلا ولا مستخدم وبلا حسابات الفريق */
    private function firstAdmin(): void
    {
        ['email' => $email, 'password' => $password] = config('app.first_admin');

        if (User::query()->exists()) {
            return;
        }

        if (blank($email) || strlen((string) $password) < 8 || $password === User::DEFAULT_PASSWORD) {
            $this->command?->warn('ما انعمل ولا مستخدم: حط ADMIN_EMAIL و ADMIN_PASSWORD (8 أحرف عالأقل) وشغّل db:seed مرة تانية.');

            return;
        }

        User::create([
            'name' => 'المدير العام', 'email' => $email, 'password' => $password,
            'role' => UserRole::SuperAdmin, 'is_active' => true,
        ]);
    }
}

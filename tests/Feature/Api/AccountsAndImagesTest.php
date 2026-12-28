<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\DB;

/** حسابات التجربة ما بتفوت على السيرفر، وفحص تخزين الصور */
class AccountsAndImagesTest extends ApiTestCase
{
    private const CHANGE = 'تغيير الإيميل وكلمة السر';

    private function login(string $email, string $password): int
    {
        return $this->postJson('/api/v1/auth/login', compact('email', 'password') + ['device_name' => 't'])->status();
    }

    private function onServer(): void
    {
        $this->app['env'] = 'production';
    }

    public function test_the_default_password_does_not_work_on_the_server(): void
    {
        $this->assertSame(200, $this->login('superadmin@example.com', 'password'));

        $this->onServer();
        $this->postJson('/api/v1/auth/login', ['email' => 'superadmin@example.com', 'password' => 'password', 'device_name' => 't'])
            ->assertForbidden()->assertJsonPath('data.error_code', 'account_disabled');
    }

    public function test_accounts_secure_changes_or_disables_and_keeps_a_super_admin(): void
    {
        $token = User::where('email', 'field@example.com')->first()->createToken('phone')->accessToken;
        $this->artisan('accounts:secure', ['--list' => true])->assertFailed();

        $question = fn (string $email) => User::where('email', $email)->value('name')." <{$email}>";
        $this->artisan('accounts:secure')
            // آخر سوبر أدمن ما بيتوقف
            ->expectsQuestion($question('superadmin@example.com'), 'إيقاف الحساب')
            ->expectsQuestion($question('admin@example.com'), self::CHANGE)
            ->expectsQuestion('الإيميل الجديد', 'other@example.com')
            ->expectsQuestion('الإيميل الجديد', 'reem@sahli.test')
            ->expectsQuestion('كلمة السر الجديدة (8 أحرف عالأقل، ما بتبين وإنت عم تكتب)', 'password')
            ->expectsQuestion('كلمة السر الجديدة (8 أحرف عالأقل، ما بتبين وإنت عم تكتب)', 'N3w-secret')
            ->expectsQuestion('اكتبها مرة تانية', 'N3w-secret')
            ->expectsQuestion($question('field@example.com'), 'إيقاف الحساب')
            ->expectsQuestion($question('worker2@example.com'), 'إيقاف الحساب')
            ->assertFailed();

        $this->assertTrue(User::where('email', 'superadmin@example.com')->first()->is_active);
        $this->assertSame(200, $this->login('reem@sahli.test', 'N3w-secret'));
        $this->assertFalse(User::where('email', 'field@example.com')->first()->is_active);
        $this->assertTrue($token->fresh()->expires_at->isPast());

        $this->artisan('accounts:secure')
            ->expectsQuestion($question('superadmin@example.com'), self::CHANGE)
            ->expectsQuestion('الإيميل الجديد', 'boss@sahli.test')
            ->expectsQuestion('كلمة السر الجديدة (8 أحرف عالأقل، ما بتبين وإنت عم تكتب)', 'B0ss-secret')
            ->expectsQuestion('اكتبها مرة تانية', 'B0ss-secret')
            ->assertSuccessful();
        $this->assertSame(200, $this->login('boss@sahli.test', 'B0ss-secret'));
        $this->assertSame(4, User::count());
    }

    public function test_the_seeder_creates_no_demo_account_on_the_server_and_never_resets_a_password(): void
    {
        $this->onServer();
        User::where('email', 'admin@example.com')->update(['email' => 'reem@sahli.test']);
        (new UserSeeder)->run();
        $this->assertFalse(User::where('email', 'admin@example.com')->exists());

        // قاعدة جديدة بلا مستخدمين
        DB::statement(DB::getDriverName() === 'sqlite' ? 'PRAGMA defer_foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS = 0');
        User::query()->delete();
        DB::getDriverName() === 'sqlite' || DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        (new UserSeeder)->run();
        $this->assertSame(0, User::count());

        config(['app.first_admin' => ['email' => 'boss@sahli.test', 'password' => 'B0ss-secret']]);
        (new UserSeeder)->run();
        config(['app.first_admin' => ['email' => 'boss@sahli.test', 'password' => 'another-one']]);
        (new UserSeeder)->run();
        $this->assertSame(1, User::count());
        $this->assertSame(200, $this->login('boss@sahli.test', 'B0ss-secret'));
    }

    public function test_the_seeder_adds_the_team_next_to_existing_users_and_never_resets_a_password(): void
    {
        $this->onServer();
        $before = User::count();
        config(['app.team_password_suffix' => '-s3cret']);
        (new UserSeeder)->run();

        $this->assertSame($before + 7, User::count());
        $this->assertSame(200, $this->login('hadi@sahli.test', 'hadi-s3cret'));
        $this->assertSame(200, $this->login('fahd.admin@sahli.test', 'fahd-s3cret'));
        $this->assertSame('admin', User::where('email', 'fahd.admin@sahli.test')->first()->role->value);
        $this->assertTrue(User::where('email', 'fahd.super@sahli.test')->first()->isSuperAdmin());

        config(['app.team_password_suffix' => '-another']);
        (new UserSeeder)->run();
        $this->assertSame($before + 7, User::count());
        $this->assertSame(200, $this->login('hadi@sahli.test', 'hadi-s3cret'));
    }

    public function test_the_default_password_cannot_be_chosen_for_a_user(): void
    {
        $this->actingAs(User::where('email', 'superadmin@example.com')->first(), 'sanctum');
        $id = User::where('email', 'field@example.com')->value('id');

        $this->putJson("/api/v1/users/{$id}/password", ['password' => 'password'])->assertUnprocessable();
        $this->postJson('/api/v1/users', ['name' => 'x', 'email' => 'x@sahli.test', 'password' => 'password', 'role' => 'worker'])
            ->assertUnprocessable()->assertJsonPath('data.errors.password.0', 'كلمة المرور هذه غير آمنة، اختر كلمة أخرى.');
    }

    public function test_images_check_warns_when_photos_are_on_the_container_disk(): void
    {
        config(['filesystems.images_disk' => 'public']);
        $this->artisan('images:check', ['--files' => true])->assertSuccessful(); // جهاز عادي

        try {
            putenv('RAILWAY_ENVIRONMENT=production');
            $this->artisan('images:check')->assertFailed();
            putenv('RAILWAY_VOLUME_MOUNT_PATH=/data');
            $this->artisan('images:check')->assertFailed();
            putenv('RAILWAY_VOLUME_MOUNT_PATH='.storage_path('app/public'));
            $this->artisan('images:check')->assertSuccessful();
        } finally {
            putenv('RAILWAY_ENVIRONMENT');
            putenv('RAILWAY_VOLUME_MOUNT_PATH');
        }
    }
}

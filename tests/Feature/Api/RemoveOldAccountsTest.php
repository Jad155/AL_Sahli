<?php

namespace Tests\Feature\Api;

use App\Enums\UserRole;
use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Services\DatabaseBackupService;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** accounts:remove-old. النسخة الاحتياطية بدّها MySQL، فهون بديل عنها. */
class RemoveOldAccountsTest extends ApiTestCase
{
    private const DEMO = ['superadmin@example.com', 'admin@example.com', 'field@example.com', 'worker2@example.com'];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (UserSeeder::TEAM as $data) {
            User::create($data + ['password' => 'secret-for-tests', 'is_active' => true]);
        }
    }

    private function withoutInvoices(): void
    {
        DB::table('invoice_return_items')->delete();
        DB::table('invoice_returns')->delete();
        DB::table('payment_allocations')->delete();
        DB::table('invoices')->update(['replaces_invoice_id' => null, 'replaced_by_invoice_id' => null]);
        DB::table('invoices')->delete();
    }

    private function fakeBackup(int $missingUsers = 0): void
    {
        $this->mock(DatabaseBackupService::class)->shouldReceive('create')->once()->andReturn([
            'path' => 'database/backup-test.sql.gz', 'bytes' => 1, 'rows' => 1, 'tables' => ['users' => User::count() - $missingUsers],
        ]);
    }

    private function noBackup(): void
    {
        $this->mock(DatabaseBackupService::class)->shouldNotReceive('create');
    }

    private function runCommand(array $options = [], ?string $answer = null)
    {
        $name = DB::connection()->getDatabaseName();

        return $this->artisan('accounts:remove-old', $options)
            ->expectsQuestion("الحذف نهائي. للموافقة اكتب اسم القاعدة ({$name})", $answer ?? $name);
    }

    /** @return list<string> */
    private function emails(): array
    {
        return User::orderBy('id')->pluck('email')->all();
    }

    private function team(): array
    {
        return array_column(UserSeeder::TEAM, 'email');
    }

    public function test_it_deletes_the_demo_accounts_and_their_tokens_only(): void
    {
        $this->withoutInvoices();
        $other = User::create(['name' => 'من اللوحة', 'email' => 'someone@shop.sy', 'password' => 'secret-for-tests', 'role' => UserRole::Worker]);
        $this->superAdmin()->createToken('old');
        $other->createToken('stays');
        $products = Product::count();
        $rate = ExchangeRate::latest('id')->value('usd_to_syp');
        $this->fakeBackup();

        $this->runCommand()->expectsOutputToContain('someone@shop.sy')->assertSuccessful();

        $this->assertSame([...$this->team(), 'someone@shop.sy'], $this->emails());
        $this->assertSame(['stays'], DB::table('personal_access_tokens')->pluck('name')->all());
        $this->assertSame($products, Product::count());
        $this->assertSame($rate, ExchangeRate::latest('id')->value('usd_to_syp'));
    }

    public function test_another_account_is_deleted_only_when_named(): void
    {
        $this->withoutInvoices();
        $other = User::create(['name' => 'من اللوحة', 'email' => 'someone@shop.sy', 'password' => 'secret-for-tests', 'role' => UserRole::Worker]);
        $this->fakeBackup();

        $this->runCommand(['--also' => (string) $other->id])->assertSuccessful();

        $this->assertSame($this->team(), $this->emails());
    }

    public function test_also_refuses_team_accounts_and_unknown_ids(): void
    {
        $this->withoutInvoices();
        $this->noBackup();
        $before = $this->emails();
        $member = User::where('email', 'hadi@sahli.test')->value('id');

        foreach ([(string) $member, '999999', 'abc'] as $also) {
            $this->artisan('accounts:remove-old', ['--also' => $also])->assertFailed();
        }

        $this->assertSame($before, $this->emails());
    }

    public function test_it_refuses_while_an_old_account_has_invoices(): void
    {
        $this->noBackup();
        $before = $this->emails();
        $this->assertTrue(Invoice::where('seller_id', $this->worker()->id)->exists());

        $this->artisan('accounts:remove-old')->expectsOutputToContain('business:reset')->assertFailed();

        $this->assertSame($before, $this->emails());
    }

    public function test_it_refuses_when_a_team_account_is_missing_or_the_super_admin_cannot_sign_in(): void
    {
        $this->withoutInvoices();
        $this->noBackup();
        $super = User::where('email', 'fahd.super@sahli.test')->firstOrFail();

        $super->update(['is_active' => false]);
        $this->artisan('accounts:remove-old')->expectsOutputToContain('fahd.super@sahli.test')->assertFailed();
        $super->update(['is_active' => true, 'role' => UserRole::Admin]);
        $this->artisan('accounts:remove-old')->expectsOutputToContain('fahd.super@sahli.test')->assertFailed();
        $super->update(['role' => UserRole::SuperAdmin]);
        User::where('email', 'majd@sahli.test')->delete();
        $this->artisan('accounts:remove-old')->expectsOutputToContain('majd@sahli.test')->assertFailed();

        $this->assertSame(4, User::whereIn('email', self::DEMO)->count());
    }

    public function test_a_dry_run_or_a_wrong_answer_changes_nothing(): void
    {
        $this->withoutInvoices();
        $this->noBackup();
        $before = $this->emails();

        $this->artisan('accounts:remove-old', ['--dry-run' => true])->assertSuccessful();
        $this->runCommand(answer: 'yes')->assertFailed();

        $this->assertSame($before, $this->emails());
    }

    public function test_a_failed_or_outdated_backup_changes_nothing(): void
    {
        $this->withoutInvoices();
        $before = $this->emails();

        $this->fakeBackup(missingUsers: 1);
        $this->runCommand()->assertFailed();
        $this->mock(DatabaseBackupService::class)->shouldReceive('create')->andThrow(new RuntimeException('no disk'));
        $this->runCommand()->expectsOutputToContain('no disk')->assertFailed();

        $this->assertSame($before, $this->emails());
    }
}

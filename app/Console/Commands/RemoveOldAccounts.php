<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Invoice;
use App\Models\User;
use App\Services\DatabaseBackupService;
use Database\Seeders\UserSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** بيحذف حسابات التجربة (@example.com) وبيخلّي حسابات الفريق. أي حساب تاني بيضل إلا إذا انكتب رقمه بـ --also */
class RemoveOldAccounts extends Command
{
    protected $signature = 'accounts:remove-old
        {--also= : أرقام (id) حسابات تانية بدك تحذفها، بينهم فاصلة}
        {--dry-run : اعرض شو رح ينحذف بس}';

    protected $description = 'حذف الحسابات القديمة (@example.com) وإبقاء حسابات الفريق (بياخد نسخة احتياطية قبل)';

    public function handle(DatabaseBackupService $backups): int
    {
        $database = DB::connection()->getDatabaseName();
        $this->line("القاعدة: {$database} على ".DB::connection()->getConfig('host').':'.DB::connection()->getConfig('port'));

        try {
            $users = User::query()->orderBy('id')->get();
            $old = $this->old($users);
            $this->table(['id', 'الاسم', 'الإيميل', 'الدور', 'فعّال', 'النوع', 'شو بيصير'], $users->map(fn (User $u) => [
                $u->id, $u->name, $u->email, $u->role->label(), $u->is_active ? 'نعم' : 'لا', $this->kind($u), $old->contains($u) ? 'بينحذف' : 'بيضل',
            ]));

            $this->ensureSafe($users, $old);
        } catch (RuntimeException $e) {
            $this->error('ما انحذف شي: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($old->isEmpty()) {
            $this->info('ما في حسابات قديمة.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->line('عرض بس، ما انحذف شي.');

            return self::SUCCESS;
        }

        if ($this->ask("الحذف نهائي. للموافقة اكتب اسم القاعدة ({$database})") !== $database) {
            $this->line('ما انحذف شي.');

            return self::FAILURE;
        }

        try {
            $this->line('عم باخد نسخة احتياطية...');
            $backup = $backups->create();
            $this->info("انحفظت النسخة: {$backup['path']} ({$backup['rows']} سطر، {$backup['bytes']} بايت)");
            $this->delete($old, $backup['tables']['users'] ?? null);
        } catch (Throwable $e) {
            $this->error('ما انحذف شي: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("انحذف {$old->count()} حساب. الحسابات الباقية: ".User::query()->orderBy('id')->pluck('email')->implode('، '));

        return self::SUCCESS;
    }

    /** كل شي أو ولا شي، وبنفحص مرة تانية لأن الوضع ممكن يتغيّر وقت النسخة */
    private function delete(Collection $old, ?int $backedUp): void
    {
        DB::transaction(function () use ($old, $backedUp) {
            $users = User::query()->lockForUpdate()->get();
            if ($users->count() !== $backedUp) {
                throw new RuntimeException('تغيّرت الحسابات بعد النسخة الاحتياطية. جرّب مرة تانية.');
            }
            $this->ensureSafe($users, $old);

            foreach ($old as $user) {
                $user->tokens()->delete();
                $user->delete();
            }
        });
    }

    /** @return Collection<int, User> */
    private function old(Collection $users): Collection
    {
        $also = array_filter(array_map('trim', explode(',', (string) $this->option('also'))), fn (string $id) => $id !== '');
        foreach ($also as $id) {
            $user = $users->firstWhere('id', $id) ?? throw new RuntimeException("ما في حساب رقمه «{$id}».");
            if ($this->isTeam($user)) {
                throw new RuntimeException("{$user->email} من حسابات الفريق، ما بينحذف.");
            }
        }

        return $users->filter(fn (User $u) => $this->isDemo($u) || in_array((string) $u->id, $also, true))->values();
    }

    private function ensureSafe(Collection $users, Collection $old): void
    {
        $missing = array_diff(array_column(UserSeeder::TEAM, 'email'), $users->pluck('email')->all());
        if ($missing !== []) {
            throw new RuntimeException('حسابات الفريق ناقصة ('.implode('، ', $missing).'). شغّل UserSeeder بالأول.');
        }

        foreach (UserSeeder::TEAM as $data) {
            $user = $users->firstWhere('email', $data['email']);
            if ($data['role'] === UserRole::SuperAdmin && ! ($user->is_active && $user->isSuperAdmin())) {
                throw new RuntimeException("{$user->email} لازم يكون سوبر أدمن وفعّال، حتى ما تنقفل برّا النظام.");
            }
        }

        $sellers = $old->whereIn('id', Invoice::withTrashed()->whereIn('seller_id', $old->pluck('id'))->distinct()->pluck('seller_id'));
        if ($sellers->isNotEmpty()) {
            throw new RuntimeException('في فواتير باسم '.$sellers->pluck('email')->implode('، ').'. شغّل بالأول: php artisan business:reset');
        }
    }

    private function kind(User $user): string
    {
        return match (true) {
            $this->isTeam($user) => 'فريق',
            $this->isDemo($user) => 'قديم',
            default => 'تاني',
        };
    }

    private function isTeam(User $user): bool
    {
        return in_array($user->email, array_column(UserSeeder::TEAM, 'email'), true);
    }

    private function isDemo(User $user): bool
    {
        return str_ends_with(strtolower($user->email), '@example.com');
    }
}

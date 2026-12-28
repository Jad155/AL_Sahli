<?php

namespace App\Console\Commands;

use App\Contracts\Repositories\UserRepositoryInterface;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** الحسابات يلي بيعرفها أي حدا فاتح الكود: إيميل @example.com أو كلمة السر الافتراضية */
class SecureAccounts extends Command
{
    private const CHANGE = 'تغيير الإيميل وكلمة السر';

    private const DISABLE = 'إيقاف الحساب';

    private const SKIP = 'تخطّي';

    protected $signature = 'accounts:secure {--list : اعرض الحسابات بس، بدون أي تغيير}';

    protected $description = 'تغيير أو إيقاف الحسابات التجريبية (@example.com وكلمة السر الافتراضية). الفواتير بتضل باسم الحساب';

    public function handle(UserRepositoryInterface $users): int
    {
        $this->line('القاعدة: '.DB::connection()->getDatabaseName().' على '.DB::connection()->getConfig('host'));

        $exposed = $this->exposed();
        $this->table(['id', 'الاسم', 'الإيميل', 'الدور', 'فعّال', 'كلمة السر الافتراضية'], $exposed->map(fn (User $u) => [
            $u->id, $u->name, $u->email, $u->role->label(), $u->is_active ? 'نعم' : 'لا', $u->hasDefaultPassword() ? 'نعم' : 'لا',
        ]));

        if ($this->option('list')) {
            return $this->report($exposed);
        }

        foreach ($exposed->filter($this->isOpen(...)) as $user) {
            match ($this->choice("{$user->name} <{$user->email}>", [self::CHANGE, self::DISABLE, self::SKIP], 0)) {
                self::CHANGE => $this->change($users, $user),
                self::DISABLE => $this->disable($users, $user),
                default => null,
            };
        }

        return $this->report($this->exposed());
    }

    /** @return Collection<int, User> */
    private function exposed(): Collection
    {
        return User::query()->orderBy('id')->get()
            ->filter(fn (User $u) => $this->hasDemoEmail($u) || $u->hasDefaultPassword())
            ->values();
    }

    /** لسا فيه حدا يدخل فيه */
    private function isOpen(User $user): bool
    {
        return $user->is_active || $user->hasDefaultPassword();
    }

    private function hasDemoEmail(User $user): bool
    {
        return str_ends_with(strtolower($user->email), '@example.com');
    }

    private function report(Collection $exposed): int
    {
        $open = $exposed->filter($this->isOpen(...));

        if ($open->isEmpty()) {
            $this->info('تمام: ولا حساب تجريبي مفتوح.');

            return self::SUCCESS;
        }

        $this->warn('حسابات لسا مفتوحة: '.$open->pluck('email')->implode('، '));

        return self::FAILURE;
    }

    private function change(UserRepositoryInterface $users, User $user): void
    {
        $email = $this->askValid('الإيميل الجديد', [
            'required', 'email', 'max:255', 'not_regex:/@example\.com$/i', Rule::unique('users', 'email')->ignore($user->id),
        ]);
        $password = $this->askValid('كلمة السر الجديدة (8 أحرف عالأقل، ما بتبين وإنت عم تكتب)', [
            'required', 'string', 'min:8', 'max:255', Rule::notIn([User::DEFAULT_PASSWORD]),
        ], secret: true);

        if ($this->secret('اكتبها مرة تانية') !== $password) {
            $this->error('الكلمتين مو متطابقتين، ما تغيّر شي بهالحساب. شغّل الأمر مرة تانية.');

            return;
        }

        $users->update($user, ['email' => $email, 'password' => $password]);
        $users->revokeAllTokens($user);
        $this->info("تغيّر الحساب، وطلع من كل الأجهزة: {$email}");
    }

    private function disable(UserRepositoryInterface $users, User $user): void
    {
        $otherAdmin = User::query()->where('role', UserRole::SuperAdmin)->where('is_active', true)->whereKeyNot($user->id)
            ->get()->contains(fn (User $u) => ! $u->hasDefaultPassword());

        if ($user->role === UserRole::SuperAdmin && ! $otherAdmin) {
            $this->error('ما فيك توقف آخر سوبر أدمن. غيّر إيميله وكلمة سره بدل ما توقفه.');

            return;
        }

        $users->update($user, ['is_active' => false, 'password' => Str::random(40)]);
        $users->expireAllTokens($user);
        $this->info("توقف الحساب: {$user->email}");
    }

    private function askValid(string $question, array $rules, bool $secret = false): string
    {
        while (true) {
            $value = (string) ($secret ? $this->secret($question) : $this->ask($question));
            $validator = Validator::make(['value' => $value], ['value' => $rules]);

            if ($validator->passes()) {
                return $value;
            }

            $this->error('القيمة ما بتزبط: لازم تكون صحيحة، جديدة، ومو من القيم التجريبية.');
        }
    }
}

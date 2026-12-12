<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AssertsApiEnvelope;
use Tests\TestCase;

abstract class ApiTestCase extends TestCase
{
    use AssertsApiEnvelope;
    use RefreshDatabase;

    /** بيانات تجريبية: المستخدمين، سعر الصرف، الفئات، الزباين، المنتجات، فواتير */
    protected bool $seed = true;

    protected function superAdmin(): User
    {
        return User::where('email', 'superadmin@example.com')->firstOrFail();
    }

    protected function admin(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    protected function worker(): User
    {
        return User::where('email', 'field@example.com')->firstOrFail();
    }

    protected function actingAsUser(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }
}

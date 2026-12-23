<?php

namespace Tests\Feature\Api;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;

/** بند 4: إلغاء المسودة وانتهاء مدتها وإرجاع المخزون */
class DraftLifecycleTest extends ApiTestCase
{
    private Product $item;

    private function draft(User $seller, int $quantity = 4): int
    {
        $this->item ??= $this->testProduct();
        $id = $this->actingAsUser($seller)->postJson('/api/v1/invoices/draft', [])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/invoices/{$id}/items", ['product_id' => $this->item->id, 'quantity' => $quantity])->assertCreated();

        return $id;
    }

    public function test_seller_cancels_own_draft_and_stock_is_released(): void
    {
        $id = $this->draft($this->worker());
        $this->assertSame(96, $this->item->fresh()->stock_quantity);

        $this->postJson("/api/v1/invoices/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(100, $this->item->fresh()->stock_quantity);

        // بعد الإلغاء ما فيه شي بينعمل عليها، والمخزون ما بيرجع مرتين
        foreach ([
            ['post', "/api/v1/invoices/{$id}/items", ['product_id' => $this->item->id]],
            ['post', "/api/v1/invoices/{$id}/finalize", ['payment_mode' => 'full']],
            ['post', "/api/v1/invoices/{$id}/cancel", []],
            ['patch', "/api/v1/invoices/{$id}", ['notes' => 'x']],
        ] as [$method, $uri, $body]) {
            $this->assertEnvelope($this->json($method, $uri, $body), false, 404, 'draft_not_found');
        }
        $this->assertSame(100, $this->item->fresh()->stock_quantity);
        $this->getJson("/api/v1/invoices/{$id}")->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_worker_cannot_cancel_another_sellers_draft(): void
    {
        $id = $this->draft($this->admin());
        $r = $this->actingAsUser($this->worker())->postJson("/api/v1/invoices/{$id}/cancel");
        $this->assertEnvelope($r, false, 403, 'forbidden');
        $this->assertSame(96, $this->item->fresh()->stock_quantity);
    }

    public function test_draft_response_has_expires_at_and_final_does_not(): void
    {
        config(['invoices.draft_ttl_minutes' => 45]);
        $this->travelTo(now()->startOfSecond());
        $id = $this->draft($this->worker());

        $this->getJson("/api/v1/invoices/{$id}")
            ->assertJsonPath('data.expires_at', now()->addMinutes(45)->toIso8601String());
        $this->postJson("/api/v1/invoices/{$id}/finalize", ['payment_mode' => 'full'])
            ->assertOk()->assertJsonPath('data.expires_at', null);
    }

    public function test_scheduled_command_cancels_expired_drafts_only_and_releases_stock(): void
    {
        $old = $this->draft($this->worker(), 4);
        $this->travel(100)->minutes();
        $new = $this->draft($this->worker(), 3);
        $this->assertSame(93, $this->item->fresh()->stock_quantity);

        $this->travel(21)->minutes();
        $this->artisan('invoices:expire-drafts')->assertSuccessful();

        $this->assertSame('cancelled', Invoice::find($old)->status->value);
        $this->assertSame('draft', Invoice::find($new)->status->value);
        $this->assertSame(97, $this->item->fresh()->stock_quantity);

        $this->artisan('invoices:expire-drafts')->assertSuccessful();
        $this->assertSame(97, $this->item->fresh()->stock_quantity);
        $this->artisan('schedule:list')->expectsOutputToContain('invoices:expire-drafts');
    }

    public function test_using_an_expired_draft_is_refused_even_before_the_job_runs(): void
    {
        $id = $this->draft($this->worker());
        $this->travel(121)->minutes();

        $r = $this->postJson("/api/v1/invoices/{$id}/finalize", ['payment_mode' => 'full']);
        $this->assertEnvelope($r, false, 404, 'draft_not_found');
        $r->assertJsonPath('message', 'انتهت مدة الفاتورة المسودة، افتح فاتورة جديدة.');
        $this->assertSame(100, $this->item->fresh()->stock_quantity);
        $this->assertSame('cancelled', Invoice::find($id)->status->value);
    }

    public function test_open_drafts_list_is_own_for_worker_and_all_for_admin(): void
    {
        Invoice::where('status', 'draft')->delete();
        $expired = $this->draft($this->worker(), 1);
        $this->travel(121)->minutes();
        $mine = $this->draft($this->worker(), 1);
        $admins = $this->draft($this->admin(), 1);

        $ids = fn () => collect($this->getJson('/api/v1/invoices?status=draft')->assertOk()->json('data.items'))->pluck('id')->sort()->values()->all();
        $this->assertSame([$mine, $admins], $ids());
        $this->actingAsUser($this->worker());
        $this->assertSame([$mine], $ids());
    }
}

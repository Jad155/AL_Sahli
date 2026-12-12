<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

/**
 * يتأكد إن الرد بالشكل الموحّد بالضبط:
 * { success: bool, code: int (= HTTP status), message: string, data: mixed }
 */
trait AssertsApiEnvelope
{
    protected function assertEnvelope(TestResponse $response, bool $success, int $status, ?string $errorCode = null): TestResponse
    {
        $response->assertStatus($status);
        $this->assertStringStartsWith('application/json', (string) $response->headers->get('Content-Type'));

        $json = $response->json();

        $this->assertIsArray($json, 'الرد مو JSON object.');
        $this->assertSame(['success', 'code', 'message', 'data'], array_keys($json), 'لازم يكون بالرد 4 مفاتيح بالضبط.');
        $this->assertSame($success, $json['success']);
        $this->assertSame($status, $json['code'], 'code لازم يساوي الـ HTTP status.');
        $this->assertIsString($json['message']);
        $this->assertNotSame('', $json['message']);

        if (! $success) {
            $this->assertTrue(
                $json['data'] === null || (is_array($json['data']) && isset($json['data']['error_code'])),
                'data بالخطأ لازم تكون null أو { error_code, errors? }.'
            );

            if (is_array($json['data'])) {
                $this->assertSame([], array_diff(array_keys($json['data']), ['error_code', 'errors']));
            }
        }

        if ($errorCode !== null) {
            $this->assertSame($errorCode, $json['data']['error_code'] ?? null);
        }

        return $response;
    }

    protected function assertPaginatedEnvelope(TestResponse $response): TestResponse
    {
        $this->assertEnvelope($response, true, 200);
        $this->assertSame(['items', 'pagination'], array_keys($response->json('data')));
        $this->assertIsArray($response->json('data.items'));
        $this->assertSame(
            ['current_page', 'last_page', 'per_page', 'total'],
            array_keys($response->json('data.pagination'))
        );

        return $response;
    }
}

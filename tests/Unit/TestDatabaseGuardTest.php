<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\TestCase as AppTestCase;

/** الاختبارات بتمسح القاعدة، فممنوع تشتغل على قاعدة حقيقية */
class TestDatabaseGuardTest extends TestCase
{
    public static function databases(): array
    {
        return [
            'default' => ['sqlite', null, ':memory:', true],
            'local test database' => ['mysql', '127.0.0.1', 'restore_test', true],
            'Railway' => ['mysql', 'x.proxy.rlwy.net', 'railway', false],
            'remote even if named test' => ['mysql', 'x.proxy.rlwy.net', 'test', false],
            'local real database' => ['mysql', '127.0.0.1', 'warehouse', false],
        ];
    }

    #[DataProvider('databases')]
    public function test_only_throwaway_databases_are_allowed(string $driver, ?string $host, string $database, bool $allowed): void
    {
        $this->assertSame($allowed, AppTestCase::isThrowawayDatabase($driver, $host, $database));
    }
}

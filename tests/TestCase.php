<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * الاختبارات بتمسح كل جداول القاعدة. إذا نافذة PowerShell فيها DB_URL تبع السيرفر، القيمة هي بتغلب phpunit.xml،
     * فمنوقف هون قبل ما ينلمس شي.
     */
    public function createApplication()
    {
        $app = parent::createApplication();
        $connection = $app['db']->connection(); // ما بيتصل فعلياً قبل أول استعلام
        [$driver, $host, $database] = [$connection->getDriverName(), $connection->getConfig('host'), $connection->getDatabaseName()];

        if (! self::isThrowawayDatabase($driver, $host, $database)) {
            throw new RuntimeException("الاختبارات بتمسح القاعدة، وهاي قاعدة حقيقية: {$database} على {$host}. افتح نافذة PowerShell جديدة وشغّلها من هونيك.");
        }

        return $app;
    }

    /** sqlite، أو قاعدة على هالجهاز اسمها فيه test */
    public static function isThrowawayDatabase(string $driver, ?string $host, string $database): bool
    {
        return $driver === 'sqlite'
            || (in_array($host, ['127.0.0.1', 'localhost'], true) && str_contains($database, 'test'));
    }
}

<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;

/**
 * نسخة كاملة عن قاعدة MySQL/MariaDB بملف .sql.gz واحد (كل تعليمة بسطر)، بدون mysqldump.
 * آخر سطر بالملف فيه عدد السطور بكل جدول، والاسترجاع بيتأكد منه.
 */
class DatabaseBackupService
{
    private const DIRECTORY = 'database';

    private const ROWS_PER_INSERT = 200;

    private const MANIFEST = '-- ROWS ';

    /** @return array{path: string, bytes: int, rows: int, tables: array<string, int>} tables = عدد السطور بكل جدول */
    public function create(): array
    {
        $connection = $this->mysql(DB::connection());
        $file = $this->temporaryFile();

        try {
            $rows = $this->dump($connection, $file);
            $path = self::DIRECTORY.'/backup-'.now()->format('Y-m-d_His').'.sql.gz';
            $this->upload($file, $path);

            return ['path' => $path, 'bytes' => (int) filesize($file), 'rows' => array_sum($rows), 'tables' => $rows];
        } finally {
            @unlink($file);
        }
    }

    /** @return list<string> من الأحدث للأقدم */
    public function all(): array
    {
        $files = preg_grep('/\.sql\.gz$/', $this->disk()->files(self::DIRECTORY));
        rsort($files);

        return $files;
    }

    /** بيمسح النسخ الأقدم من $days يوم، وآخر نسخة بتضل دايماً */
    public function prune(int $days): int
    {
        $limit = now()->subDays($days)->startOfDay();
        $old = array_filter(array_slice($this->all(), 1), fn (string $path) => $this->takenAt($path)?->lt($limit));
        $this->disk()->delete(array_values($old));

        return count($old);
    }

    /**
     * بيمسح كل جداول القاعدة الهدف وبيرجّع النسخة مكانها.
     *
     * @return array<string, int> عدد السطور بكل جدول بعد الاسترجاع
     */
    public function restore(string $path, ?string $connectionName = null): array
    {
        $connection = $this->mysql(DB::connection($connectionName));
        $file = $this->temporaryFile();

        try {
            $source = $this->disk()->readStream($path) ?? throw new RuntimeException("النسخة {$path} غير موجودة.");
            file_put_contents($file, $source);

            // منتأكد إنو الملف كامل قبل ما نمسح أي شي
            $expected = $this->manifest($file);

            $connection->getSchemaBuilder()->dropAllTables();
            $connection->statement('SET FOREIGN_KEY_CHECKS=0');
            foreach ($this->lines($file) as $line) {
                if (! str_starts_with($line, '--')) {
                    $connection->unprepared($line);
                }
            }
            $connection->statement('SET FOREIGN_KEY_CHECKS=1');

            $actual = [];
            foreach (array_keys($expected) as $table) {
                $actual[$table] = $connection->table($table)->count();
            }
            if ($actual !== $expected) {
                throw new RuntimeException('عدد السطور بعد الاسترجاع لا يطابق النسخة: '.json_encode(array_diff_assoc($actual, $expected)));
            }

            return $actual;
        } finally {
            @unlink($file);
        }
    }

    /** @return array<string, int> */
    private function dump(Connection $connection, string $file): array
    {
        $pdo = $connection->getPdo();
        $gz = gzopen($file, 'wb6') ?: throw new RuntimeException('تعذّر فتح ملف مؤقت للنسخة.');
        $rows = [];

        // لقطة وحدة لكل الجداول: البيع بيكمّل عادي والنسخة بتضل متناسقة
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);

        try {
            $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);

            foreach ($tables as $table) {
                $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetchAll(PDO::FETCH_NUM)[0][1];
                $this->write($gz, str_replace("\n", ' ', $create).";\n");
                $rows[$table] = in_array($table, config('backup.structure_only'), true) ? 0 : $this->dumpRows($pdo, $gz, $table);
            }

            $this->write($gz, self::MANIFEST.json_encode($rows)."\n");
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            $pdo->exec('COMMIT');
            gzclose($gz);
        }

        return $rows;
    }

    private function dumpRows(PDO $pdo, $gz, string $table): int
    {
        $statement = $pdo->query("SELECT * FROM `{$table}`");
        $count = 0;

        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            if ($count % self::ROWS_PER_INSERT === 0) {
                $columns = implode('`,`', array_keys($row));
                $this->write($gz, ($count ? ";\n" : '')."INSERT INTO `{$table}` (`{$columns}`) VALUES ");
            } else {
                $this->write($gz, ',');
            }

            // quote بتحوّل السطر الجديد لـ \n فبتضل كل تعليمة بسطر واحد
            $values = array_map(fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value), $row);
            $this->write($gz, '('.implode(',', $values).')');
            $count++;
        }

        if ($count > 0) {
            $this->write($gz, ";\n");
        }

        return $count;
    }

    private function write($gz, string $text): void
    {
        if (gzwrite($gz, $text) !== strlen($text)) {
            throw new RuntimeException('تعذّرت كتابة ملف النسخة، تحقق من المساحة المتاحة.');
        }
    }

    private function upload(string $file, string $path): void
    {
        $stream = fopen($file, 'rb');
        $saved = $this->disk()->writeStream($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        if (! $saved || $this->disk()->size($path) !== filesize($file)) {
            throw new RuntimeException('لم تُحفظ النسخة في مخزن النسخ الاحتياطي.');
        }
    }

    /** @return array<string, int> */
    private function manifest(string $file): array
    {
        $last = '';
        foreach ($this->lines($file) as $line) {
            $last = $line;
        }

        return str_starts_with($last, self::MANIFEST)
            ? json_decode(substr($last, strlen(self::MANIFEST)), true, flags: JSON_THROW_ON_ERROR)
            : throw new RuntimeException('ملف النسخة ناقص أو معطوب، لم يتغير شيء في القاعدة.');
    }

    private function lines(string $file): \Generator
    {
        $gz = gzopen($file, 'rb') ?: throw new RuntimeException('تعذّر فتح ملف النسخة.');

        try {
            while (($line = gzgets($gz)) !== false) {
                if (trim($line) !== '') {
                    yield trim($line);
                }
            }
        } finally {
            gzclose($gz);
        }
    }

    private function takenAt(string $path): ?Carbon
    {
        return preg_match('/backup-(\d{4}-\d{2}-\d{2}_\d{6})/', $path, $m) ? Carbon::createFromFormat('Y-m-d_His', $m[1]) : null;
    }

    private function temporaryFile(): string
    {
        return tempnam(sys_get_temp_dir(), 'backup') ?: throw new RuntimeException('تعذّر إنشاء ملف مؤقت.');
    }

    private function mysql(Connection $connection): Connection
    {
        return in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            ? $connection
            : throw new RuntimeException('النسخ الاحتياطي يعمل مع MySQL أو MariaDB فقط.');
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('backup.disk'));
    }
}

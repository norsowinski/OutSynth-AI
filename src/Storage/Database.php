<?php

declare(strict_types=1);

namespace OutSynth\Storage;

use PDO;
use OutSynth\Contracts\Storage;

final class Database implements Storage
{
    private PDO $pdo;
    public readonly bool $sqlite;
    private bool $returning = false;

    public function __construct(private array $settings)
    {
        $dsn = $settings['dsn'];
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,30}$/D', $settings['prefix'])) {
            throw new \InvalidArgumentException('Invalid table prefix');
        }
        $this->sqlite = str_starts_with($dsn, 'sqlite:');
        if ($this->sqlite && $dsn !== 'sqlite::memory:') {
            $path = substr($dsn, 7);
            if (str_starts_with($path, 'file:') || str_contains($path, "\0")) {
                throw new \InvalidArgumentException('Use a private SQLite file path');
            }
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0700, true);
            }
            $resolved = realpath($path) ?: realpath(dirname($path)) . DIRECTORY_SEPARATOR . basename($path);
            $roots = [dirname(__DIR__, 2) . '/public'];
            if (PHP_SAPI !== 'cli' && !empty($_SERVER['DOCUMENT_ROOT'])) {
                $roots[] = $_SERVER['DOCUMENT_ROOT'];
            }
            foreach ($roots as $root) {
                $root = realpath($root);
                if ($root && str_starts_with(strtolower($resolved), strtolower(rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR))) {
                    throw new \InvalidArgumentException('SQLite storage must be outside the web root');
                }
            }
        }
        $this->pdo = new PDO($dsn, $settings['user'], $settings['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
        if ($this->sqlite) {
            $this->pdo->exec('PRAGMA foreign_keys=ON');
            $this->pdo->exec('PRAGMA busy_timeout=5000');
            $this->returning = version_compare((string) $this->pdo->query('SELECT sqlite_version()')->fetchColumn(), '3.35.0', '>=');
            if ($dsn !== 'sqlite::memory:') {
                chmod(substr($dsn, 7), 0600);
            }
        }
    }

    public function configureRetention(array $settings): void
    {
        foreach (['days', 'audit_days', 'sample_days', 'logging'] as $key) {
            $this->settings[$key] = $settings[$key];
        }
    }

    private function statement(string $sql, array $args): \PDOStatement
    {
        $stmt = $this->pdo->prepare(str_replace('@', $this->settings['prefix'], $sql));
        $stmt->execute($args);

        return $stmt;
    }

    public function query(string $sql, array $args = []): array
    {
        return $this->statement($sql, $args)->fetchAll();
    }

    public function execute(string $sql, array $args = []): int
    {
        return $this->statement($sql, $args)->rowCount();
    }

    public function transaction(callable $work): mixed
    {
        $this->pdo->beginTransaction();

        try {
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    public function migrate(): void
    {
        $this->execute('CREATE TABLE IF NOT EXISTS @schema_version (version INT PRIMARY KEY)');
        $version = (int) ($this->query('SELECT MAX(version) AS v FROM @schema_version')[0]['v'] ?? 0);
        if ($version > 3) {
            throw new \RuntimeException('Unsupported schema');
        }
        if ($version === 3) {
            return;
        }
        $migrate = function () use ($version): void {
            if ($version === 0) {
                $this->installSchema();
            }
            if ($version < 2) {
                $this->addColumns(2, 'BIGINT NOT NULL DEFAULT 0');
            }
            $this->addColumns(3, 'CHAR(64)');
        };
        if ($this->sqlite) {
            $this->transaction($migrate);
        } else {
            $migrate();
        }
    }

    private function addColumns(int $version, string $type): void
    {
        foreach (require dirname(__DIR__, 2) . '/database/migrations/00' . $version . '.php' as $table => $field) {
            if (!$this->sqlite && $this->query('SELECT COLUMN_NAME FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$this->settings['prefix'] . $table, $field])) {
                continue;
            }
            $this->execute("ALTER TABLE @$table ADD COLUMN $field $type");
        }
        $this->execute('INSERT INTO @schema_version VALUES (?)', [$version]);
    }

    private function installSchema(): void
    {
        foreach (require dirname(__DIR__, 2) . '/database/migrations/001.php' as $sql) {
            $this->execute($sql . ($this->sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'));
        }
        foreach (['requests' => 'sid,at_time', 'sessions' => 'last_seen', 'audit' => 'at_time', 'samples' => 'dataset', 'limits' => 'expires', 'challenges' => 'expires'] as $table => $fields) {
            $index = $this->settings['prefix'] . 'idx_' . $table;
            if (!$this->sqlite && $this->query('SELECT INDEX_NAME FROM information_schema.statistics WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?', [$this->settings['prefix'] . $table, $index])) {
                continue;
            }
            $this->execute("CREATE INDEX $index ON @$table ($fields)");
        }
        if (!$this->query('SELECT id FROM @active_model WHERE id=1')) {
            $this->execute('INSERT INTO @active_model (id) VALUES (1)');
        }
        if (!$this->query('SELECT id FROM @settings WHERE id=1')) {
            $this->execute("INSERT INTO @settings (id,body) VALUES (1,'{}')");
        }
        $this->execute('INSERT INTO @schema_version VALUES (1)');
    }

    public function check(): void
    {
        if ((int) ($this->query('SELECT MAX(version) AS v FROM @schema_version')[0]['v'] ?? 0) !== 3) {
            throw new \RuntimeException('Run database:migrate');
        }
    }

    public function limit(string $key, int $window, int $now): int
    {
        $bucket = intdiv($now, $window) * $window;
        $sql = 'INSERT INTO @limits (id,bucket,expires,hits) VALUES (?,?,?,1) ' . ($this->sqlite ? 'ON CONFLICT(id,bucket) DO UPDATE SET hits=hits+1' : 'ON DUPLICATE KEY UPDATE hits=hits+1');
        $id = hash('sha256', $key . ':' . $window);
        if ($this->returning) {
            // Read the exact increment from the write statement, avoiding a second
            // round trip and a separate transaction on modern SQLite.
            return (int) $this->query($sql . ' RETURNING hits', [$id, $bucket, $bucket + $window])[0]['hits'];
        }

        return $this->transaction(function () use ($sql, $id, $bucket, $window) {
            $this->execute($sql, [$id, $bucket, $bucket + $window]);

            return (int) $this->query('SELECT hits FROM @limits WHERE id=? AND bucket=?', [$id, $bucket])[0]['hits'];
        });
    }

    public function limitCount(string $key, int $window, int $now): int
    {
        return (int) ($this->query('SELECT hits FROM @limits WHERE id=? AND bucket=?', [hash('sha256', $key . ':' . $window), intdiv($now, $window) * $window])[0]['hits'] ?? 0);
    }

    public function audit(string $event, string $subject = ''): void
    {
        if ($this->settings['logging']) {
            $this->execute('INSERT INTO @audit (at_time,event,subject) VALUES (?,?,?)', [time(), $event, $subject]);
        }
    }

    public function cleanup(int $now): int
    {
        $n = 0;
        foreach (['sessions' => 'last_seen', 'requests' => 'at_time', 'audit' => 'at_time', 'samples' => 'at_time', 'limits' => 'expires', 'challenges' => 'expires'] as $table => $field) {
            $days = match($table) {
                'audit' => $this->settings['audit_days'],'samples' => $this->settings['sample_days'],'limits','challenges' => 0,default => $this->settings['days']
            };
            $n += $this->execute("DELETE FROM @$table WHERE $field<?", [$now - $days * 86400]);
        }

        return $n;
    }
}

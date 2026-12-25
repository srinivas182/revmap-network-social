<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use Closure;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use PDO;
use PDOStatement;
use RuntimeException;

/** Talks to PostgreSQL's own backup tools. */
final class Database
{
    /** @var array<string, mixed> */
    private readonly array $config;

    public function __construct()
    {
        $this->config = config('database.connections.pgsql');
    }

    /**
     * Copies the database to a file and counts every table at the same moment,
     * so a restore can be compared row for row while people keep working.
     *
     * @return array<string, int>
     */
    public function dump(string $file): array
    {
        $pdo = $this->connect($this->config['database']);
        $pdo->exec('BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY');

        try {
            $snapshot = (string) $this->query($pdo, 'SELECT pg_export_snapshot()')->fetchColumn();
            $counts = $this->count($pdo);
            $this->run(['pg_dump', '--format=custom', '--no-owner', '--no-privileges', "--snapshot={$snapshot}", "--file={$file}", $this->config['database']]);

            return $counts;
        } finally {
            $pdo->exec('ROLLBACK');
        }
    }

    /**
     * Restores a file into a new, separate database, then removes it.
     *
     * @param  Closure(array<string, int>): void  $compare
     */
    public function restoreAside(string $file, Closure $compare): void
    {
        $name = 'sre_restore_test_'.bin2hex(random_bytes(6));
        $admin = $this->connect($this->config['database']);
        $admin->exec("CREATE DATABASE {$name}");

        try {
            $this->run(['pg_restore', '--no-owner', '--no-privileges', '--exit-on-error', "--dbname={$name}", $file]);
            $compare($this->count($this->connect($name)));
        } finally {
            $admin->exec("DROP DATABASE IF EXISTS {$name} WITH (FORCE)");
        }
    }

    public function isEmpty(): bool
    {
        return (int) $this->query($this->connect($this->config['database']), "SELECT count(*) FROM pg_tables WHERE schemaname = 'public'")->fetchColumn() === 0;
    }

    /**
     * Restores a file into this database, which must be empty.
     *
     * @return array<string, int> rows in each table
     */
    public function restoreHere(string $file): array
    {
        $this->isEmpty() || throw new RuntimeException('This database is not empty. A restore only goes into a new, empty one.');
        $this->run(['pg_restore', '--no-owner', '--no-privileges', '--exit-on-error', '--jobs=2', "--dbname={$this->config['database']}", $file]);
        // A restored database knows nothing about its own tables yet. Without this the first searches are slow.
        $this->connect($this->config['database'])->exec('VACUUM ANALYZE');

        return $this->count($this->connect($this->config['database']));
    }

    /** @return array<string, int> */
    private function count(PDO $pdo): array
    {
        $tables = $this->query($pdo, "SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename")->fetchAll(PDO::FETCH_COLUMN);
        $counts = [];

        foreach ($tables as $table) {
            $counts[$table] = (int) $this->query($pdo, 'SELECT count(*) FROM "'.str_replace('"', '""', $table).'"')->fetchColumn();
        }

        return $counts;
    }

    private function query(PDO $pdo, string $sql): PDOStatement
    {
        return $pdo->query($sql) ?: throw new RuntimeException('The database did not answer.');
    }

    private function connect(string $database): PDO
    {
        return new PDO(
            "pgsql:host={$this->config['host']};port={$this->config['port']};dbname={$database};sslmode={$this->config['sslmode']}",
            $this->config['username'], $this->config['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    /** @param list<string> $command */
    private function run(array $command): ProcessResult
    {
        // The password goes through the environment, never the command line.
        $result = Process::timeout(7200)->env([
            'PGHOST' => $this->config['host'],
            'PGPORT' => (string) $this->config['port'],
            'PGUSER' => $this->config['username'],
            'PGPASSWORD' => (string) $this->config['password'],
            'PGSSLMODE' => $this->config['sslmode'],
        ])->run($command);

        if (! $result->successful()) {
            throw new RuntimeException("{$command[0]} failed: ".mb_substr(trim($result->errorOutput()), 0, 200));
        }

        return $result;
    }
}

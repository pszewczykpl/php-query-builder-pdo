<?php

declare(strict_types=1);

namespace App\Database;

class MigrationRunner
{
    private Connection $connection;

    public function __construct(Connection $connection)
    {
        $this->connection = $connection;
    }

    /**
     * @param array<string, string> $migrations Map of migration version => SQL DDL
     * @return string[] Executed migration versions
     */
    public function migrate(array $migrations): array
    {
        $this->connection->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (version TEXT PRIMARY KEY, applied_at TEXT NOT NULL)'
        );

        $rows = $this->connection->fetchAll('SELECT version FROM schema_migrations');
        $applied = [];
        foreach ($rows as $row) {
            $applied[(string) $row['version']] = true;
        }

        $executed = [];
        foreach ($migrations as $version => $sql) {
            if (isset($applied[$version])) {
                continue;
            }
            $this->connection->transaction(static function (Connection $conn) use ($version, $sql): void {
                $conn->exec($sql);
                $conn->execute(
                    'INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)',
                    [$version, date('Y-m-d H:i:s')]
                );
            });
            $executed[] = $version;
        }

        return $executed;
    }
}

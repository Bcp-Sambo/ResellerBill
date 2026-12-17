<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Core;

/** Runs migrations/NNN_name.sql in order, once each. Files must be idempotent (IF NOT EXISTS). */
final class Migrator
{
    public function __construct(private Db $db, private string $dir) {}

    /** True if some migration file has not been applied yet. Cheap enough to check on every request. */
    public function hasPending(): bool
    {
        try {
            $done = array_column($this->db->all('SELECT name FROM migrations'), 'name');
        } catch (\PDOException) {
            return true; // migrations table missing
        }
        foreach (glob($this->dir . '/*.sql') ?: [] as $file) {
            if (!in_array(basename($file), $done, true)) {
                return true;
            }
        }
        return false;
    }

    /** @return string[] names of migrations applied by this call */
    public function run(): array
    {
        $this->db->run('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(190) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $done = array_column($this->db->all('SELECT name FROM migrations'), 'name');
        $files = glob($this->dir . '/*.sql') ?: [];
        sort($files);
        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }
            foreach (self::splitStatements((string) file_get_contents($file)) as $sql) {
                $this->db->run($sql);
            }
            $this->db->run('INSERT IGNORE INTO migrations (name) VALUES (?)', [$name]);
            $applied[] = $name;
        }
        return $applied;
    }

    /** @return string[] */
    public static function splitStatements(string $sql): array
    {
        $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);
        $parts = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
        return array_values(array_filter(array_map('trim', $parts), fn($s) => $s !== ''));
    }
}

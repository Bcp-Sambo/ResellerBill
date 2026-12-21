<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Models\Settings;

/**
 * Runs the periodic jobs. Built so it cannot silently fail:
 * - a lock row stops two runs at once (a lock older than 10 minutes is stale and taken over)
 * - each job is wrapped, so one failure does not stop the others
 * - failures go to storage/logs/cron.log and the audit log
 * - last_cron_at is saved so the dashboard can show when it last ran
 */
final class Scheduler
{
    public const LOCK_NAME = 'scheduler';
    public const STALE_SECONDS = 600;

    /** @param array<string, callable():mixed> $jobs name => job */
    public function __construct(private Db $db, private Settings $settings, private string $logDir, private array $jobs) {}

    /**
     * @param string $via who started this run: "cron" (the cPanel job), "visit" (page-visit fallback) or "manual" (Run now button)
     * @return array{ran:bool, results:array<string,string>}
     */
    public function run(string $via = 'manual'): array
    {
        if (!$this->acquireLock()) {
            return ['ran' => false, 'results' => []];
        }
        $results = [];
        try {
            foreach ($this->jobs as $name => $job) {
                try {
                    $out = $job();
                    $results[$name] = is_scalar($out) ? (string) $out : 'ok';
                } catch (\Throwable $e) {
                    $results[$name] = 'failed: ' . $e->getMessage();
                    $this->recordFailure($name, $e);
                }
            }
            $now = gmdate('Y-m-d H:i:s');
            $this->settings->set('last_cron_at', $now);
            if ($via === 'cron') {
                $this->settings->set('last_real_cron_at', $now); // only the cPanel job sets this, so the test can tell it apart
            }
        } finally {
            $this->db->run('DELETE FROM locks WHERE name = ?', [self::LOCK_NAME]);
        }
        return ['ran' => true, 'results' => $results];
    }

    private function acquireLock(): bool
    {
        // Take over a stale lock...
        $took = $this->db->run(
            'UPDATE locks SET locked_at = UTC_TIMESTAMP() WHERE name = ? AND locked_at < (UTC_TIMESTAMP() - INTERVAL ? SECOND)',
            [self::LOCK_NAME, self::STALE_SECONDS]
        )->rowCount();
        if ($took === 1) {
            return true;
        }
        // ...or create a fresh one. IGNORE: if another run holds a live lock, nothing is inserted.
        return $this->db->run('INSERT IGNORE INTO locks (name, locked_at) VALUES (?, UTC_TIMESTAMP())', [self::LOCK_NAME])->rowCount() === 1;
    }

    private function recordFailure(string $job, \Throwable $e): void
    {
        $line = gmdate('c') . " job=$job " . get_class($e) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() . "\n";
        @file_put_contents($this->logDir . '/cron.log', $line, FILE_APPEND | LOCK_EX);
        try {
            (new Audit($this->db))->log('system', null, 'scheduler.job_failed', $job, '', ['error' => mb_substr($e->getMessage(), 0, 300)]);
        } catch (\Throwable) {
            // the file log above is enough
        }
    }

    /**
     * Answers "is the cPanel cron job itself working?". Page-visit and Run-now runs do not count,
     * because they would hide a missing cron job.
     * @return array{ok:bool, message:string}
     */
    public static function cronCheck(Settings $settings, ?int $now = null): array
    {
        $now ??= time();
        $real = (string) $settings->get('last_real_cron_at', '');
        if ($real !== '') {
            $ago = max(0, $now - (int) strtotime($real . ' UTC'));
            $text = \ResellerBill\Core\Format::duration($ago);
            if ($ago <= 900) {
                return ['ok' => true, 'message' => "Cron is working. The cPanel job last ran $text ago."];
            }
            return ['ok' => false, 'message' => "The cPanel cron job last ran $text ago, so it has stopped. Check it in cPanel > Cron Jobs (it must run every 5 minutes)."];
        }
        $any = (string) $settings->get('last_cron_at', '');
        if ($any !== '') {
            return ['ok' => false, 'message' => 'The cPanel cron job has not run yet. Tasks are only running when someone visits the site. Add the cron job below, wait 5 minutes, then test again.'];
        }
        return ['ok' => false, 'message' => 'Nothing has run the scheduled tasks yet. Add the cron job below, wait 5 minutes, then test again.'];
    }

    /**
     * What the dashboard shows. Green when it ran in the last 15 minutes (cron runs every 5).
     * @return array{ok:bool, text:string}
     */
    public static function status(Settings $settings, ?int $now = null): array
    {
        $last = (string) $settings->get('last_cron_at', '');
        if ($last === '') {
            return ['ok' => false, 'text' => 'Scheduler has never run'];
        }
        $ago = max(0, ($now ?? time()) - (int) strtotime($last . ' UTC'));
        $text = \ResellerBill\Core\Format::duration($ago);
        return $ago <= 900
            ? ['ok' => true, 'text' => 'Scheduler ran ' . $text . ' ago']
            : ['ok' => false, 'text' => 'Scheduler has not run for ' . $text];
    }
}

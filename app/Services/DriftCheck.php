<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Models\Settings;
use ResellerBill\Whm\WhmClient;
use ResellerBill\Whm\WhmException;

/** Compares what WHM says (suspended or not, exists or not) with what the billing database says. Reports only; never fixes by itself. */
final class DriftCheck
{
    public const EVERY_HOURS = 20;

    /** @param callable():?WhmClient $whm */
    public function __construct(private Db $db, private Settings $settings, private $whm) {}

    /** Scheduler entry: runs about once a night. */
    public function runIfDue(?int $now = null): string
    {
        $last = (string) $this->settings->get('drift_checked_at', '');
        if ($last !== '' && (($now ?? time()) - (int) strtotime($last . ' UTC')) < self::EVERY_HOURS * 3600) {
            return 'not due yet';
        }
        return $this->run();
    }

    public function run(): string
    {
        $whm = ($this->whm)();
        if ($whm === null) {
            return 'skipped: WHM is not set up';
        }
        try {
            $accounts = $whm->listAccounts();
        } catch (WhmException $e) {
            return 'failed: ' . $e->getMessage();
        }
        $byUser = [];
        foreach ($accounts as $a) {
            $byUser[$a['user']] = $a['suspended'];
        }
        $items = [];
        foreach ($this->db->all("SELECT id, domain, cpanel_user, status FROM services WHERE status IN ('active', 'suspended') ORDER BY id") as $s) {
            $item = ['service_id' => (int) $s['id'], 'domain' => $s['domain'], 'user' => $s['cpanel_user']];
            if (!array_key_exists($s['cpanel_user'], $byUser)) {
                $items[] = $item + ['kind' => 'missing_on_whm', 'text' => 'This account is not on WHM any more.'];
            } elseif ($byUser[$s['cpanel_user']] && $s['status'] === 'active') {
                $items[] = $item + ['kind' => 'whm_suspended', 'text' => 'Suspended on WHM, but active here.'];
            } elseif (!$byUser[$s['cpanel_user']] && $s['status'] === 'suspended') {
                $items[] = $item + ['kind' => 'billing_suspended', 'text' => 'Suspended here, but active on WHM.'];
            }
        }
        $this->settings->set('drift_report', json_encode($items, JSON_THROW_ON_ERROR));
        $this->settings->set('drift_checked_at', gmdate('Y-m-d H:i:s'));
        return 'out of sync: ' . count($items);
    }

    /** @return array{checked_at:?string, items:array<int,array<string,mixed>>} */
    public function report(): array
    {
        $j = json_decode((string) $this->settings->get('drift_report', '[]'), true);
        $at = (string) $this->settings->get('drift_checked_at', '');
        return ['checked_at' => $at === '' ? null : $at, 'items' => is_array($j) ? $j : []];
    }
}

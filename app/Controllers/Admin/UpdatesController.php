<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\RateLimiter;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\UpdateException;

final class UpdatesController extends BaseController
{
    public function show(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $u = $this->app->updater();
        $available = $u->available();
        $checks = $u->preflight();
        return $this->page($r, 'admin/updates', [
            'current' => $u->currentVersion(),
            'available' => $available,
            'latest' => $u->cached(),
            'checkedAt' => (string) $this->app->settings()->get('update_checked_at', ''),
            'checks' => $checks,
            'ready' => !array_filter($checks, fn(array $c) => !$c['ok']),
        ], 'updates', 'Updates');
    }

    public function check(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        try {
            $info = $this->app->updater()->check();
            $newer = version_compare($info['version'], $this->app->updater()->currentVersion(), '>');
            Flash::set('ok', $newer ? 'Version ' . $info['version'] . ' is available.' : 'You are on the latest version.');
        } catch (UpdateException $e) {
            Flash::set('bad', $e->getMessage());
        }
        return Response::redirect($r->url('admin/updates'));
    }

    public function apply(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $admin = $this->admin();
        $back = Response::redirect($r->url('admin/updates'));

        // An update changes the code that runs the whole business, so the admin proves it is them first.
        $scope = 'admin:update:' . $admin['id'];
        $limiter = new RateLimiter($this->app->db());
        if ($limiter->tooMany($scope, 5, 900)) {
            Flash::set('bad', 'Too many wrong passwords. Please wait 15 minutes and try again.');
            return $back;
        }
        $hash = (string) $this->app->db()->value('SELECT password_hash FROM admins WHERE id = ?', [$admin['id']]);
        if (!password_verify((string) $r->input('password'), $hash)) {
            $limiter->hit($scope);
            $this->app->audit()->log('admin', (int) $admin['id'], 'update.bad_password', null, $r->ip());
            Flash::set('bad', 'That password is not right, so nothing was installed.');
            return $back;
        }
        $limiter->clear($scope);

        // Everything this request needs after the files change is loaded now, so it never reads half-new code.
        $audit = $this->app->audit();
        $updater = $this->app->updater();
        class_exists(Flash::class);
        class_exists(Response::class);
        $adminId = (int) $admin['id'];
        $ip = $r->ip();
        try {
            $res = $updater->apply();
        } catch (UpdateException $e) {
            $audit->log('admin', $adminId, 'update.failed', null, $ip, ['reason' => mb_substr($e->getMessage(), 0, 300)]);
            Flash::set('bad', $e->getMessage());
            return $back;
        }
        $audit->log('admin', $adminId, 'update.installed', $res['to'], $ip, ['from' => $res['from'], 'backup' => $res['backup']]);
        $msg = 'Updated from ' . $res['from'] . ' to ' . $res['to'] . '. Your data and settings were not touched.';
        if ($res['kept']) {
            $msg .= ' Your existing ' . implode(', ', $res['kept']) . ' was kept as it is; see the release notes if it needs a change.';
        }
        Flash::set('ok', $msg);
        return $back;
    }
}

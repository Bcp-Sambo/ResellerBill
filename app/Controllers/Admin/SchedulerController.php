<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;

final class SchedulerController extends BaseController
{
    public function runNow(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $res = $this->app->scheduler()->run();
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'scheduler.run_now', null, $r->ip());
        if (!$res['ran']) {
            Flash::set('warn', 'The scheduler is already running. Try again in a minute.');
        } else {
            $failed = array_filter($res['results'], fn($o) => str_starts_with($o, 'failed'));
            Flash::set($failed ? 'bad' : 'ok', $failed ? 'The scheduler ran, but a job failed: ' . implode('; ', $failed) : 'Scheduler ran. ' . implode('; ', $res['results']));
        }
        return Response::redirect($r->url('admin'));
    }
}

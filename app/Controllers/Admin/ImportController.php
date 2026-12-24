<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Format;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\Importer;

final class ImportController extends BaseController
{
    public function show(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $step = $r->input('step') === 'accounts' ? 'accounts' : 'packages';
        $whm = $this->app->whm();
        $data = ['step' => $step, 'problem' => '', 'host' => (string) $this->app->settings()->get('whm_host', ''), 'preview' => null];
        if ($whm === null) {
            $data['problem'] = 'WHM is not connected yet. Add your WHM host, username and token in Settings first.';
        } else {
            try {
                $data['preview'] = (new Importer($this->app->db(), $whm))->preview(Format::today((string) $this->app->settings()->get('timezone', 'Africa/Lagos')));
            } catch (\Throwable $e) {
                $data['problem'] = \ResellerBill\Services\Installer::explainWhmError($e->getMessage());
            }
        }
        $data['scripts'] = ['import.js', 'domains.js'];
        return $this->page($r, 'admin/import', $data, 'import', 'Import from WHM');
    }

    public function savePackages(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $importer = $this->importer($r);
        if ($importer === null) {
            return Response::redirect($r->url('admin/import'));
        }
        $res = $importer->savePackages(
            $this->list($r->post['selected'] ?? []),
            $this->map($r->post['monthly'] ?? []),
            $this->map($r->post['yearly'] ?? []),
            $this->list($r->post['orderable'] ?? []),
        );
        if ($res['errors']) {
            Flash::set('bad', implode(' ', $res['errors']) . ' Nothing was saved.');
            return Response::redirect($r->url('admin/import?step=packages'));
        }
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'import.packages', null, $r->ip(), ['count' => $res['saved']]);
        Flash::set('ok', $res['saved'] . ' package' . ($res['saved'] === 1 ? '' : 's') . ' saved.');
        return Response::redirect($r->url('admin/import?step=accounts'));
    }

    public function importAccounts(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $importer = $this->importer($r);
        if ($importer === null) {
            return Response::redirect($r->url('admin/import'));
        }
        try {
            $res = $importer->importAccounts(
                $this->list($r->post['selected'] ?? []),
                $this->map($r->post['cycle'] ?? []),
                $this->map($r->post['due'] ?? []),
                $this->map($r->post['email'] ?? []),
            );
        } catch (\InvalidArgumentException $e) {
            Flash::set('bad', $e->getMessage());
            return Response::redirect($r->url('admin/import?step=accounts'));
        } catch (\Throwable $e) {
            Flash::set('bad', \ResellerBill\Services\Installer::explainWhmError($e->getMessage()));
            return Response::redirect($r->url('admin/import?step=accounts'));
        }
        try {
            $this->app->domains()->syncServices();
        } catch (\Throwable) {
            // the scheduled task adds them later
        }
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'import.accounts', null, $r->ip(), $res);
        $msg = $res['imported'] . ' account' . ($res['imported'] === 1 ? '' : 's') . ' imported.';
        if ($res['missing_email'] > 0) {
            $msg .= ' ' . $res['missing_email'] . ' skipped because no email was available.';
        }
        if ($res['already'] > 0) {
            $msg .= ' ' . $res['already'] . ' were already imported.';
        }
        Flash::set($res['imported'] > 0 ? 'ok' : 'warn', $msg);
        return Response::redirect($r->url('admin/import?step=accounts'));
    }

    private function importer(Request $r): ?Importer
    {
        $whm = $this->app->whm();
        if ($whm === null) {
            Flash::set('bad', 'WHM is not connected yet. Add it in Settings first.');
            return null;
        }
        return new Importer($this->app->db(), $whm);
    }

    /** @return string[] */
    private function list(mixed $v): array
    {
        return is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
    }

    /** @return array<string,string> */
    private function map(mixed $v): array
    {
        return is_array($v) ? array_filter($v, 'is_string') : [];
    }
}

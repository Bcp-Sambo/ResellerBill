<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Domains\DomainName;
use ResellerBill\Domains\Domains;

final class DomainsController extends BaseController
{
    private const FILTERS = ['all', 'soon', 'expired', 'unlinked', 'mine', 'client', 'failed'];
    /** Seconds one lookup request may run before handing the rest back to the browser. */
    private const BUDGET = 15;

    private function today(): string
    {
        return Format::today((string) $this->app->settings()->get('timezone', 'Africa/Lagos'));
    }

    public function index(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $this->app->domains()->syncServices();
        $today = $this->today();
        $filter = in_array($r->input('filter'), self::FILTERS, true) ? $r->input('filter') : 'all';
        $where = [
            'all' => '1 = 1',
            'soon' => 'd.expires_at >= ? AND d.expires_at <= DATE_ADD(?, INTERVAL ' . Domains::SOON_DAYS . ' DAY)',
            'expired' => 'd.expires_at < ?',
            'unlinked' => 'd.service_id IS NULL',
            'mine' => "d.managed_by = 'reseller'",
            'client' => "d.managed_by = 'client'",
            'failed' => 'd.check_fail_count >= ' . Domains::FAIL_LIMIT,
        ];
        $args = ['soon' => [$today, $today], 'expired' => [$today]];
        $counts = [];
        foreach ($where as $k => $w) {
            $counts[$k] = (int) $db->value("SELECT COUNT(*) FROM domains d WHERE $w", $args[$k] ?? []);
        }
        $rows = $db->all(
            "SELECT d.*, c.name AS client_name, p.name AS package_name, s.status AS service_status, s.price_kobo AS hosting_kobo, s.next_due_date, i.number AS invoice_number, i.status AS invoice_status
             FROM domains d LEFT JOIN clients c ON c.id = d.client_id LEFT JOIN services s ON s.id = d.service_id
             LEFT JOIN packages p ON p.id = s.package_id LEFT JOIN invoices i ON i.id = d.renewal_invoice_id
             WHERE {$where[$filter]} ORDER BY d.expires_at IS NULL, d.expires_at, d.domain LIMIT 500",
            $args[$filter] ?? []
        );
        $prices = Domains::priceList($db);
        foreach ($rows as &$row) {
            $row['d'] = Domains::describe($row, $today);
            $row['price'] = Domains::priceFor($row, $prices);
            $row['soon'] = $row['expires_at'] !== null && Format::daysBetween($today, $row['expires_at']) <= Domains::SOON_DAYS;
        }
        unset($row);
        $using = [];
        foreach ($db->all("SELECT domain FROM domains WHERE managed_by = 'reseller' AND renewal_price_kobo IS NULL") as $d) {
            foreach (DomainName::extensions($d['domain']) as $ext) {
                if (isset($prices[$ext])) {
                    $using[$ext] = ($using[$ext] ?? 0) + 1;
                    break;
                }
            }
        }
        $last = (string) $db->value('SELECT MAX(last_checked_at) FROM domains');
        return $this->page($r, 'admin/domains', [
            'rows' => $rows, 'counts' => $counts, 'filter' => $filter, 'prices' => $prices, 'using' => $using,
            'lastChecked' => $last === '' ? '' : Format::duration(max(0, time() - (int) strtotime($last . ' UTC'))),
            'whoisBlocked' => $this->app->settings()->get('whois_blocked') === '1',
            'services' => $db->all('SELECT s.id, s.domain, c.name FROM services s JOIN clients c ON c.id = s.client_id ORDER BY s.domain LIMIT 1000'),
            'clients' => $db->all("SELECT id, name, email FROM clients WHERE status = 'active' ORDER BY name"),
            'scripts' => ['domains.js'],
        ], 'domains', 'Domains');
    }

    /** JSON: checks as many of the pasted names as fit in one request and returns the rest. */
    public function lookup(Request $r): Response
    {
        if ($this->guard($r) !== null || !$this->csrf()->verify($r->input('_csrf'))) {
            return Response::json(['error' => 'Your session expired. Reload the page.'], 403);
        }
        $parts = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $r->input('domains')) ?: []), fn($s) => $s !== '')));
        if (count($parts) > Domains::MAX_BULK) {
            return Response::json(['error' => 'Check up to ' . Domains::MAX_BULK . ' domains at a time. You entered ' . count($parts) . '.'], 422);
        }
        session_write_close(); // other pages stay usable while the registries answer
        set_time_limit(90);
        $domains = $this->app->domains();
        $db = $this->app->db();
        $today = $this->today();
        $stop = microtime(true) + self::BUDGET;
        $results = [];
        while ($parts !== [] && ($results === [] || microtime(true) < $stop)) {
            $input = (string) array_shift($parts);
            $name = DomainName::normalise($input);
            if ($name === null) {
                $results[] = ['input' => $input, 'domain' => mb_substr($input, 0, 100), 'valid' => false, 'registrar' => '', 'expires' => '', 'left' => '', 'label' => 'Not a domain name', 'tone' => 'bad', 'tracked' => false, 'free' => false];
                continue;
            }
            $res = $domains->lookup($name);
            [$label, $tone, $left] = match (true) {
                $res->status === 'unregistered' => ['Not registered', 'info', ''],
                $res->expiresAt === null => ['Could not check', 'neutral', ''],
                default => (function () use ($res, $today): array {
                    $days = Format::daysBetween($today, $res->expiresAt);
                    $n = abs($days) . ' day' . (abs($days) === 1 ? '' : 's');
                    return $days < 0 ? ['Expired', 'bad', "Expired $n ago"] : ($days === 0 ? ['Expires today', 'bad', 'Today'] : ($days <= Domains::SOON_DAYS ? ['Expiring soon', 'warn', $n] : ['Registered', 'ok', $n]));
                })(),
            };
            $results[] = [
                'input' => $input, 'domain' => $name, 'valid' => true, 'registrar' => (string) $res->registrar,
                'expires' => Format::date($res->expiresAt), 'left' => $left, 'label' => $label, 'tone' => $tone, 'error' => (string) $res->error,
                'tracked' => $db->value('SELECT id FROM domains WHERE domain = ?', [$name]) !== null,
                'free' => $res->status === 'unregistered',
            ];
        }
        return Response::json(['results' => $results, 'rest' => $parts]);
    }

    public function track(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $names = is_array($r->post['domain'] ?? null) ? array_slice(array_values(array_filter($r->post['domain'], 'is_string')), 0, Domains::MAX_BULK) : [];
        [$serviceId, $clientId] = $this->linkInput($r->input('link'));
        $domains = $this->app->domains();
        $added = 0;
        $problems = [];
        foreach ($names as $name) {
            $why = $domains->track($name, $serviceId, $clientId);
            if ($why === '') {
                $added++;
            } else {
                $problems[] = $why;
            }
        }
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'domain.track', null, $r->ip(), ['count' => $added]);
        Flash::set($problems ? 'warn' : 'ok', $added . ' domain' . ($added === 1 ? '' : 's') . ' tracked.' . ($problems ? ' ' . implode(' ', array_slice($problems, 0, 3)) : ''));
        return Response::redirect($r->url('admin/domains'));
    }

    public function update(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $db = $this->app->db();
        $d = $db->one('SELECT * FROM domains WHERE id = ?', [$id]);
        if ($d === null) {
            return Response::html('Page not found', 404);
        }
        $price = null;
        $raw = $r->input('price');
        if ($raw !== '') {
            $price = Money::parseNaira($raw);
            if ($price === null || $price < 100 || $price % 100 !== 0) {
                Flash::set('bad', 'Enter the renewal price as a whole number of naira, for example 8,500.');
                return Response::redirect($r->url('admin/domains'));
            }
        }
        // The price box shows the extension price when there is no special one; leaving it unchanged keeps it that way.
        if ($d['renewal_price_kobo'] === null && $price === Domains::priceFor($d, Domains::priceList($db))) {
            $price = null;
        }
        $managed = $r->input('managed_by') === 'client' ? 'client' : 'reseller';
        $domains = $this->app->domains();
        if (isset($r->post['price'])) {
            $domains->setDomainPrice($id, $price, (int) $this->admin()['id']);
        }
        $db->run('UPDATE domains SET managed_by = ? WHERE id = ?', [$managed, $id]);
        if (isset($r->post['link'])) {
            [$serviceId, $clientId] = $domains->link(...$this->linkInput($r->input('link')));
            $registrar = mb_substr($r->input('registrar'), 0, 120);
            $db->run('UPDATE domains SET service_id = ?, client_id = ?, registrar = ? WHERE id = ?', [$serviceId, $clientId, $registrar === '' ? null : $registrar, $id]);
        }
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'domain.update', $d['domain'], $r->ip(), ['managed_by' => $managed]);
        Flash::set('ok', $d['domain'] . ' saved.');
        return Response::redirect($r->url('admin/domains'));
    }

    public function refresh(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $res = $this->app->domains()->refresh((int) ($params['id'] ?? 0));
        if ($res === null) {
            return Response::html('Page not found', 404);
        }
        Flash::set($res->status === 'unknown' ? 'warn' : 'ok', $res->status === 'unknown' ? 'Could not check ' . $res->domain . '. ' . $res->error : $res->domain . ' checked.');
        return Response::redirect($r->url('admin/domains'));
    }

    public function renewed(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $res = $this->app->domains()->markRenewed((int) ($params['id'] ?? 0));
        Flash::set($res['moved'] ? 'ok' : 'warn', $res['message']);
        return Response::redirect($r->url('admin/domains'));
    }

    public function refreshAll(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $domains = $this->app->domains();
        $domains->queueAll();
        set_time_limit(90);
        $done = $domains->refreshDue(40, 20);
        Flash::set('ok', ucfirst($done) . '. Any others are checked by the scheduled task over the next few runs.');
        return Response::redirect($r->url('admin/domains'));
    }

    public function savePrices(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $in = is_array($r->post['ext'] ?? null) ? $r->post['ext'] : [];
        $newExt = strtolower(trim($r->input('new_ext'), " .\t"));
        if ($newExt !== '') {
            $in[$newExt] = $r->input('new_price');
        }
        $rows = [];
        foreach ($in as $ext => $raw) {
            $ext = strtolower(trim((string) $ext, ' .'));
            $raw = is_string($raw) ? trim($raw) : '';
            if ($raw === '') {
                continue;
            }
            $kobo = Money::parseNaira($raw);
            if (!preg_match('/^[a-z0-9-]{2,30}(\.[a-z0-9-]{2,30}){0,2}$/D', $ext) || $kobo === null || $kobo < 100 || $kobo % 100 !== 0) {
                Flash::set('bad', 'Enter extensions like com.ng and prices as whole naira. Nothing was saved.');
                return Response::redirect($r->url('admin/domains'));
            }
            $rows[$ext] = $kobo;
        }
        $domains = $this->app->domains();
        foreach ($rows as $ext => $kobo) {
            $domains->setExtensionPrice($ext, $kobo, $r->input('clear') === '1', (int) $this->admin()['id']);
        }
        Flash::set('ok', 'Domain prices saved. Invoices already created keep their amounts.');
        return Response::redirect($r->url('admin/domains'));
    }

    /** "Create renewal invoice" opens the usual invoice form, filled in. */
    public function invoice(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $d = $this->app->db()->one('SELECT * FROM domains WHERE id = ?', [(int) ($params['id'] ?? 0)]);
        if ($d === null) {
            return Response::html('Page not found', 404);
        }
        if ($d['client_id'] === null || $d['managed_by'] !== 'reseller') {
            Flash::set('warn', $d['client_id'] === null ? 'Link this domain to a client first.' : 'The client manages this domain, so it is not billed.');
            return Response::redirect($r->url('admin/domains'));
        }
        // With hosting to bill, raise the same combined renewal the scheduler would, so the hosting date moves when it is paid.
        $billing = new \ResellerBill\Domains\DomainBilling($this->app->db());
        $price = Domains::priceFor($d, Domains::priceList($this->app->db()));
        if ($price !== null && $d['expires_at'] !== null && ($id = $billing->withHosting($d, $this->app->invoicing())) !== null) {
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'invoice.create', (string) $id, $r->ip());
            Flash::set('ok', 'Invoice created with the hosting and domain together. Press Send reminder to email it.');
            return Response::redirect($r->url('admin/invoices/' . $id));
        }
        return Response::redirect($r->url('admin/invoices?new=1&domain=' . (int) $d['id']));
    }

    public function export(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $rows = $this->app->db()->all(
            'SELECT d.domain, c.name, d.managed_by, d.registrar, d.expires_at, d.status, d.renewal_price_kobo FROM domains d LEFT JOIN clients c ON c.id = d.client_id ORDER BY d.domain'
        );
        $prices = Domains::priceList($this->app->db());
        $out = fopen('php://temp', 'w+');
        fputcsv($out, ['domain', 'client', 'managed_by', 'registrar', 'expires', 'status', 'renewal_price_naira']);
        foreach ($rows as $d) {
            $price = Domains::priceFor($d, $prices);
            fputcsv($out, array_map(fn($v) => Domains::csvCell((string) $v), [$d['domain'], $d['name'], $d['managed_by'], $d['registrar'], $d['expires_at'], $d['status'], $price === null ? '' : Money::plain($price)]));
        }
        rewind($out);
        return new Response(200, (string) stream_get_contents($out), ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="domains.csv"']);
    }

    /** "s12" = hosting service 12, "c7" = client 7, "" = not linked. @return array{0:?int,1:?int} */
    private function linkInput(string $v): array
    {
        if (preg_match('/^([sc])(\d+)$/', $v, $m)) {
            return $m[1] === 's' ? [(int) $m[2], null] : [null, (int) $m[2]];
        }
        return [null, null];
    }
}

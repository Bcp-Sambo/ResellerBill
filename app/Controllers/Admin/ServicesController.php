<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Format;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\Invoicing;

final class ServicesController extends BaseController
{
    public function index(Request $r): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $filter = in_array($r->input('filter'), ['active', 'suspended'], true) ? $r->input('filter') : 'all';
        $q = mb_substr($r->input('q'), 0, 100);
        $like = '%' . addcslashes($q, '\\%_') . '%';
        $where = [];
        $args = [];
        if ($filter !== 'all') {
            $where[] = 's.status = ?';
            $args[] = $filter;
        }
        if ($q !== '') {
            $where[] = '(s.domain LIKE ? OR s.cpanel_user LIKE ? OR c.name LIKE ? OR c.email LIKE ?)';
            array_push($args, $like, $like, $like, $like);
        }
        $rows = $this->app->db()->all(
            'SELECT s.*, c.name AS client_name, p.name AS package_name FROM services s JOIN clients c ON c.id = s.client_id JOIN packages p ON p.id = s.package_id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY s.domain LIMIT 500',
            $args
        );
        return $this->page($r, 'admin/services', ['rows' => $rows, 'filter' => $filter, 'q' => $q], 'services', 'Services');
    }

    public function create(Request $r, array $old = [], array $errors = [], int $status = 200): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        if (!$old) {
            $old = ['client_id' => $r->input('client_id'), 'cycle' => 'monthly'];
        }
        return $this->page($r, 'admin/service_new', [
            'v' => $old, 'errors' => $errors,
            'clients' => $db->all("SELECT id, name, email FROM clients WHERE status = 'active' ORDER BY name"),
            'packages' => $db->all('SELECT id, name, price_monthly_kobo, price_yearly_kobo FROM packages ORDER BY sort, id'),
            'scripts' => ['combo.js', 'service-new.js'],
        ], 'services', 'Add a service', $status);
    }

    public function store(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $pkg = ctype_digit($r->input('package_id')) ? $db->one('SELECT * FROM packages WHERE id = ?', [(int) $r->input('package_id')]) : null;
        $client = ctype_digit($r->input('client_id')) ? $db->one("SELECT id FROM clients WHERE id = ? AND status = 'active'", [(int) $r->input('client_id')]) : null;
        $res = \ResellerBill\Services\ServiceEntry::validate($r->post, $pkg);
        $errors = $res['errors'];
        $v = $res['values'];
        if ($client === null) {
            $errors['client_id'] = 'Choose a client.';
        }
        if (!isset($errors['cpanel_user'])) {
            if ($db->value('SELECT COUNT(*) FROM services WHERE cpanel_user = ?', [$v['cpanel_user']]) > 0) {
                $errors['cpanel_user'] = 'This cPanel username is already recorded.';
            } elseif (($whm = $this->app->whm()) !== null) {
                try {
                    if ($whm->accountSummary($v['cpanel_user']) === null) {
                        $errors['cpanel_user'] = 'WHM has no account with this username. Check the spelling, or create the account in WHM first.';
                    }
                } catch (\Throwable) {
                    // WHM unreachable: record it anyway, the daily check will show any difference.
                }
            }
        }
        if ($errors) {
            return $this->create($r, $r->post + ['cycle' => $v['cycle']], $errors, 422);
        }
        $id = $db->insert(
            'INSERT INTO services (client_id, package_id, domain, cpanel_user, cycle, price_kobo, status, next_due_date, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [(int) $client['id'], (int) $pkg['id'], $v['domain'], $v['cpanel_user'], $v['cycle'], $v['price_kobo'], 'active', $v['due'], 'manual']
        );
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'service.create', (string) $id, $r->ip());
        Flash::set('ok', 'Service added. Its renewal invoice is created automatically before the due date.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    public function show(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $s = $db->one('SELECT s.*, c.name AS client_name, c.email AS client_email, p.name AS package_name FROM services s JOIN clients c ON c.id = s.client_id JOIN packages p ON p.id = s.package_id WHERE s.id = ?', [(int) ($params['id'] ?? 0)]);
        if ($s === null) {
            return Response::html('Page not found', 404);
        }
        $today = Format::today((string) $this->app->settings()->get('timezone', 'Africa/Lagos'));
        $invoices = $db->all('SELECT * FROM invoices WHERE service_id = ? ORDER BY id DESC LIMIT 20', [$s['id']]);
        foreach ($invoices as &$i) {
            $i['d'] = Invoicing::describe($i, $today);
        }
        unset($i);
        $prices = \ResellerBill\Domains\Domains::priceList($db);
        $domains = $db->all('SELECT * FROM domains WHERE service_id = ? ORDER BY domain', [$s['id']]);
        foreach ($domains as &$dom) {
            $dom['price'] = \ResellerBill\Domains\Domains::priceFor($dom, $prices);
        }
        unset($dom);
        return $this->page($r, 'admin/service', [
            'domains' => $domains,
            's' => $s, 'invoices' => $invoices,
            'addons' => $db->all('SELECT * FROM service_addons WHERE service_id = ? ORDER BY id', [$s['id']]),
            'catalog' => $db->all("SELECT * FROM addons WHERE billing = 'recurring' AND id NOT IN (SELECT addon_id FROM service_addons WHERE service_id = ?) ORDER BY sort, id", [$s['id']]),
            'scripts' => ['combo.js', 'service-addons.js'],
        ], 'services', $s['domain']);
    }

    /** A different price for this one customer (a discount, or a price rise). Applies to renewal invoices not yet created. */
    public function setPrice(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $kobo = \ResellerBill\Core\Money::parseNaira($r->input('price'));
        if ($kobo === null || $kobo < 1 || $this->app->db()->one('SELECT id FROM services WHERE id = ?', [$id]) === null) {
            Flash::set('bad', 'Enter the price in naira, for example 25,000.');
            return Response::redirect($r->url('admin/services/' . $id));
        }
        $old = (int) $this->app->db()->value('SELECT price_kobo FROM services WHERE id = ?', [$id]);
        $this->app->db()->run('UPDATE services SET price_kobo = ? WHERE id = ?', [$kobo, $id]);
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'service.price', (string) $id, $r->ip(), ['from_kobo' => $old, 'to_kobo' => $kobo]);
        Flash::set('ok', 'Price saved. It applies from the next renewal invoice; invoices already created keep their amount.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    public function addAddon(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $id = (int) ($params['id'] ?? 0);
        $s = $db->one('SELECT id, cycle FROM services WHERE id = ?', [$id]);
        $a = ctype_digit($r->input('addon_id')) ? $db->one("SELECT * FROM addons WHERE id = ? AND billing = 'recurring'", [(int) $r->input('addon_id')]) : null;
        if ($s === null || $a === null) {
            Flash::set('bad', 'Choose a recurring add-on service.');
            return Response::redirect($r->url('admin/services/' . $id));
        }
        $typed = trim($r->input('price'));
        $price = $typed === '' ? \ResellerBill\Services\Addons::priceFor($a, (string) $s['cycle']) : \ResellerBill\Core\Money::parseNaira($typed);
        if ($price === null || $price < 1) {
            Flash::set('bad', $typed === '' ? 'This add-on has no ' . $s['cycle'] . ' price. Type the price to charge.' : 'Enter the price in naira, for example 5,000.');
            return Response::redirect($r->url('admin/services/' . $id));
        }
        $n = $db->run('INSERT IGNORE INTO service_addons (service_id, addon_id, name, price_kobo) VALUES (?, ?, ?, ?)', [$id, $a['id'], $a['name'], $price])->rowCount();
        if ($n > 0) {
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'service.addon_add', (string) $id, $r->ip(), ['addon_id' => (int) $a['id'], 'price_kobo' => $price]);
        }
        Flash::set('ok', $n > 0 ? 'Added. It appears on the next renewal invoice.' : 'This service already has that add-on.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    /** When the hosting is next due. Imported accounts often need this corrected. */
    public function setDue(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $id = (int) ($params['id'] ?? 0);
        $due = $r->input('due');
        $d = \DateTime::createFromFormat('!Y-m-d', $due);
        $s = $db->one('SELECT next_due_date FROM services WHERE id = ?', [$id]);
        if ($s === null || $d === false || $d->format('Y-m-d') !== $due) {
            Flash::set('bad', 'Choose the next due date.');
            return Response::redirect($r->url('admin/services/' . $id));
        }
        $old = $s['next_due_date'];
        $db->run('UPDATE services SET next_due_date = ? WHERE id = ?', [$due, $id]);
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'service.due', (string) $id, $r->ip(), ['from' => $old, 'to' => $due]);
        $open = $db->value("SELECT number FROM invoices WHERE service_id = ? AND renewal_for = ? AND status IN ('sent', 'overdue')", [$id, $old]);
        Flash::set($open && $old !== $due ? 'warn' : 'ok', $open && $old !== $due ? "Date saved. $open was made for the old date: cancel it if it is wrong." : 'Next due date saved.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    public function addDomain(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $back = Response::redirect($r->url('admin/services/' . $id));
        $typed = trim($r->input('price'));
        $kobo = $typed === '' ? null : \ResellerBill\Core\Money::parseNaira($typed);
        if ($typed !== '' && ($kobo === null || $kobo < 100 || $kobo % 100 !== 0)) {
            Flash::set('bad', 'Enter the domain price as a whole number of naira.');
            return $back;
        }
        $domains = $this->app->domains();
        $domains->syncServices(); // the account's own domain first
        $res = $domains->attach(mb_substr(trim($r->input('domain')), 0, 253), $id);
        if ($res['error'] !== '') {
            Flash::set('bad', $res['error']);
            return $back;
        }
        $this->app->db()->run('UPDATE domains SET managed_by = ? WHERE id = ?', [$r->input('managed_by') === 'client' ? 'client' : 'reseller', $res['id']]);
        if ($kobo !== null) {
            $domains->setDomainPrice($res['id'], $kobo, (int) $this->admin()['id']);
        }
        $found = $domains->refresh($res['id']);
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'domain.attach', (string) $id, $r->ip(), ['domain_id' => $res['id']]);
        Flash::set($found?->expiresAt ? 'ok' : 'warn', $found?->expiresAt ? 'Domain added. It expires ' . Format::date($found->expiresAt) . '.' : 'Domain added. Its expiry date could not be read yet.');
        return $back;
    }

    /** Takes an extra domain off the account. It stays tracked for the same client. */
    public function unlinkDomain(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $n = $this->app->db()->run('UPDATE domains d JOIN services s ON s.id = d.service_id SET d.service_id = NULL WHERE d.id = ? AND s.id = ? AND d.domain <> s.domain', [(int) ($params['did'] ?? 0), $id])->rowCount();
        if ($n > 0) {
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'domain.unlink', (string) $id, $r->ip());
        }
        Flash::set('ok', $n > 0 ? 'Removed from this account. It is still tracked under Domains.' : 'Nothing to remove.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    /** The admin never sets or sees a cPanel password: the customer is asked to set one. */
    public function passwordReset(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $s = $this->app->db()->one("SELECT s.domain, c.email, c.name FROM services s JOIN clients c ON c.id = s.client_id WHERE s.id = ? AND s.status = 'active'", [$id]);
        if ($s === null) {
            Flash::set('warn', 'Only an active service can be asked to set a password.');
            return Response::redirect($r->url('admin/services/' . $id));
        }
        $link = rtrim((string) $this->app->config->get('app_url', ''), '/') . '/portal/services/' . $id;
        $text = "Hello {$s['name']},\n\nPlease set a new cPanel password for {$s['domain']}. Log in here and use the password form:\n$link";
        $ok = $this->app->mailer()->send($s['email'], 'Set a new cPanel password for ' . $s['domain'], '<p style="line-height:1.6">' . nl2br(e($text)) . '</p>', $text, 'cpanel_password_request');
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'service.password_request', (string) $id, $r->ip());
        Flash::set($ok ? 'ok' : 'warn', $ok ? 'Email sent asking the customer to set a new password.' : 'The email could not be sent. Check your email settings.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    public function removeAddon(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $n = $this->app->db()->run('DELETE FROM service_addons WHERE id = ? AND service_id = ?', [(int) ($params['aid'] ?? 0), $id])->rowCount();
        if ($n > 0) {
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'service.addon_remove', (string) $id, $r->ip());
        }
        Flash::set('ok', $n > 0 ? 'Removed. It stops from the next renewal invoice.' : 'Nothing to remove.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    public function setAutoSuspend(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $on = $r->input('auto_suspend') === '1' ? 1 : 0;
        if ($this->app->db()->run('UPDATE services SET auto_suspend = ? WHERE id = ?', [$on, $id])->rowCount() > 0) {
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'service.auto_suspend', (string) $id, $r->ip(), ['value' => $on]);
        }
        Flash::set('ok', $on ? 'This service will be suspended automatically if an invoice stays unpaid.' : 'This service will never be suspended automatically.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    public function suspend(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $res = $this->app->lifecycle()->suspend($id, 'Suspended by admin', 'manual', null, (int) $this->admin()['id']);
        $this->flashResult($res, 'suspended', 'The account was suspended.', 'This service is already suspended.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    public function unsuspend(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $res = $this->app->lifecycle()->unsuspend($id, (int) $this->admin()['id']);
        $this->flashResult($res, 'restored', 'The account is active again.', 'This service is not suspended.');
        return Response::redirect($r->url('admin/services/' . $id));
    }

    /** "Check now" for the out-of-sync report. */
    public function driftNow(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $res = $this->app->drift()->run();
        Flash::set(str_starts_with($res, 'failed') || str_starts_with($res, 'skipped') ? 'warn' : 'ok', 'Check finished: ' . $res . '.');
        return Response::redirect($r->url('admin'));
    }

    private function flashResult(string $res, string $okValue, string $okText, string $alreadyText): void
    {
        if ($res === $okValue) {
            Flash::set('ok', $okText);
        } elseif ($res === 'already') {
            Flash::set('warn', $alreadyText);
        } elseif (str_starts_with($res, 'failed')) {
            Flash::set('bad', 'WHM could not do it. ' . ucfirst(substr($res, 8)) . '.');
        } else {
            Flash::set('warn', 'Nothing was changed.');
        }
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers\Admin;

use ResellerBill\Core\Flash;
use ResellerBill\Core\Format;
use ResellerBill\Core\Money;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;
use ResellerBill\Services\Invoicing;

final class InvoicesController extends BaseController
{
    private function today(): string
    {
        return Format::today((string) $this->app->settings()->get('timezone', 'Africa/Lagos'));
    }

    public function index(Request $r, array $old = [], string $formError = '', int $status = 200): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $today = $this->today();
        $filter = in_array($r->input('filter'), ['unpaid', 'overdue', 'paid'], true) ? $r->input('filter') : 'all';
        $where = match ($filter) {
            'unpaid' => "i.status IN ('sent', 'overdue')",
            'overdue' => "i.status IN ('sent', 'overdue') AND i.due_date < ?",
            'paid' => "i.status = 'paid'",
            default => '1 = 1',
        };
        $rows = $db->all(
            "SELECT i.*, c.name AS client_name, s.domain, (SELECT description FROM invoice_items WHERE invoice_id = i.id ORDER BY id LIMIT 1) AS first_item
             FROM invoices i JOIN clients c ON c.id = i.client_id LEFT JOIN services s ON s.id = i.service_id
             WHERE $where ORDER BY i.id DESC LIMIT 200",
            $filter === 'overdue' ? [$today] : []
        );
        $counts = [
            'unpaid' => (int) $db->value("SELECT COUNT(*) FROM invoices WHERE status IN ('sent', 'overdue')"),
            'overdue' => (int) $db->value("SELECT COUNT(*) FROM invoices WHERE status IN ('sent', 'overdue') AND due_date < ?", [$today]),
        ];
        foreach ($rows as &$row) {
            $row['d'] = Invoicing::describe($row, $today);
        }
        unset($row);
        // "Create renewal invoice" on the Domains page opens the form filled in.
        if (!$old && ctype_digit($r->input('domain'))) {
            $d = $db->one("SELECT id, client_id, service_id FROM domains WHERE id = ? AND managed_by = 'reseller' AND client_id IS NOT NULL", [(int) $r->input('domain')]);
            if ($d !== null) {
                $old = ['client_id' => (string) $d['client_id'], 'hosting' => (string) $d['service_id'], 'domain_mode' => 'attached', 'domain_id' => (string) $d['id']];
            }
        }
        $prices = \ResellerBill\Domains\Domains::priceList($db);
        $domainRows = $db->all("SELECT id, domain, client_id, service_id, managed_by, renewal_price_kobo, expires_at FROM domains WHERE client_id IS NOT NULL ORDER BY domain LIMIT 2000");
        foreach ($domainRows as &$dr) {
            $dr['price'] = \ResellerBill\Domains\Domains::priceFor($dr, $prices);
        }
        unset($dr);
        return $this->page($r, 'admin/invoices', [
            'domains' => $domainRows,
            'services' => $db->all("SELECT s.id, s.client_id, s.domain, s.cycle, s.price_kobo, p.name AS package_name FROM services s JOIN packages p ON p.id = s.package_id WHERE s.status IN ('active', 'suspended') ORDER BY s.domain LIMIT 2000"),
            'rows' => $rows,
            'filter' => $filter,
            'counts' => $counts,
            'clients' => $db->all("SELECT id, name, email FROM clients WHERE status = 'active' ORDER BY name"),
            'old' => $old,
            'formError' => $formError,
            'packages' => $db->all('SELECT id, name, price_monthly_kobo, price_yearly_kobo FROM packages WHERE price_monthly_kobo > 0 OR price_yearly_kobo > 0 ORDER BY sort, id'),
            'addons' => $db->all('SELECT * FROM addons ORDER BY active DESC, sort, id'),
            'openForm' => $formError !== '' || $r->input('new') === '1' || $r->input('domain') !== '',
            'scripts' => ['combo.js', 'invoice-lines.js'],
        ], 'invoices', 'Invoices', $status);
    }

    public function create(Request $r): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $old = ['client_id' => $r->input('client_id'), 'due' => $r->input('due'), 'send_now' => $r->input('send_now'), 'lines' => []];
        foreach (['hosting', 'domain_mode', 'domain_id', 'domain_price', 'other_domain', 'other_price'] as $k) {
            $old[$k] = $r->input($k);
        }
        $due = \DateTime::createFromFormat('!Y-m-d', $old['due']);
        $client = ctype_digit($old['client_id']) ? $db->one("SELECT id FROM clients WHERE id = ? AND status = 'active'", [(int) $old['client_id']]) : null;
        // Up to 30 lines. A line may start from a package ("12:yearly"), which records the package and the period it pays for.
        $descs = is_array($r->post['desc'] ?? null) ? array_values($r->post['desc']) : [];
        $qtys = is_array($r->post['qty'] ?? null) ? array_values($r->post['qty']) : [];
        $amts = is_array($r->post['amount'] ?? null) ? array_values($r->post['amount']) : [];
        $pkgs = is_array($r->post['pkg'] ?? null) ? array_values($r->post['pkg']) : [];
        $items = [];
        $error = '';
        for ($i = 0; $i < min(30, count($descs)); $i++) {
            $d = is_string($descs[$i] ?? null) ? trim($descs[$i]) : '';
            $q = is_string($qtys[$i] ?? null) ? trim($qtys[$i]) : '1';
            $m = is_string($amts[$i] ?? null) ? trim($amts[$i]) : '';
            $p = is_string($pkgs[$i] ?? null) ? $pkgs[$i] : '';
            $old['lines'][] = ['desc' => $d, 'qty' => $q, 'amount' => $m, 'pkg' => $p];
            if ($d === '' && $m === '') {
                continue; // an empty row
            }
            $kobo = Money::parseNaira($m);
            if ($d === '') {
                $error = 'Describe what line ' . ($i + 1) . ' is for.';
            } elseif ($kobo === null || $kobo < 1) {
                $error = 'Enter an amount greater than zero on line ' . ($i + 1) . ', for example 35,000.';
            } elseif (!ctype_digit($q) || (int) $q < 1 || (int) $q > 999) {
                $error = 'Quantity on line ' . ($i + 1) . ' must be a whole number from 1 to 999.';
            }
            $line = ['description' => mb_substr($d, 0, 255), 'qty' => (int) $q, 'unit_kobo' => (int) $kobo];
            if (preg_match('/^a(\d+):(once|monthly|yearly)$/', $p, $am)) {
                // An add-on service from the catalog: a recurring one pays a term, a one-time one does not.
                if ($db->value('SELECT id FROM addons WHERE id = ?', [(int) $am[1]]) !== null && $am[2] !== 'once' && $due !== false && $due->format('Y-m-d') === $old['due']) {
                    $line += Invoicing::period($old['due'], $am[2]);
                }
            } elseif (preg_match('/^(\d+):(monthly|yearly)$/', $p, $pm)) {
                if ($db->value('SELECT id FROM packages WHERE id = ?', [(int) $pm[1]]) !== null) {
                    $line['package_id'] = (int) $pm[1];
                    if ($due !== false && $due->format('Y-m-d') === $old['due']) {
                        $line += Invoicing::period($old['due'], $pm[2]); // the term starts on the due date, like a renewal
                    }
                }
            }
            $items[] = $line;
        }
        $domainBill = null;
        if ($error === '' && $client !== null && in_array($old['domain_mode'], ['attached', 'other'], true)) {
            $domainBill = $this->domainLine($old, (int) $client['id']);
            if (is_string($domainBill)) {
                $error = $domainBill;
            } else {
                $items[] = $domainBill['line'];
            }
        }
        if ($error === '') {
            $error = match (true) {
                $client === null => 'Choose a client.',
                $items === [] => 'Add at least one line with a description and an amount.',
                $due === false || $due->format('Y-m-d') !== $old['due'] => 'Choose a due date.',
                default => '',
            };
        }
        if ($error !== '') {
            return $this->index($r, $old, $error, 422);
        }
        $draft = $r->input('action') === 'draft';
        $invoicing = new Invoicing($db);
        $id = $invoicing->create([
            'client_id' => (int) $client['id'],
            'kind' => 'manual',
            'status' => $draft ? 'draft' : 'sent',
            'due_date' => $old['due'],
            'items' => $items,
        ]);
        if (is_array($domainBill)) {
            $this->saveDomainBill($domainBill, (int) $client['id'], $id, $r);
        }
        $number = (string) $db->value('SELECT number FROM invoices WHERE id = ?', [$id]);
        $this->app->audit()->log('admin', (int) $this->admin()['id'], 'invoice.create', $number, $r->ip());
        if ($draft) {
            Flash::set('ok', "Invoice $number saved as a draft.");
        } elseif ($old['send_now'] === '1') {
            $sent = $this->app->invoiceMailer()->sendInvoice($id);
            Flash::set($sent ? 'ok' : 'warn', $sent ? "Invoice $number created and emailed." : "Invoice $number created, but the email could not be sent. Check your email settings.");
        } else {
            Flash::set('ok', "Invoice $number created. It was not emailed.");
        }
        return Response::redirect($r->url('admin/invoices'));
    }

    /** The "Domain on this invoice" choice as a line, or a message saying what is wrong. */
    private function domainLine(array $old, int $clientId): array|string
    {
        $db = $this->app->db();
        $attached = $old['domain_mode'] === 'attached';
        if ($attached) {
            $row = $db->one('SELECT * FROM domains WHERE id = ? AND client_id = ?', [(int) $old['domain_id'], $clientId]);
            if ($row === null) {
                return 'Choose one of this client\'s domains.';
            }
            $name = (string) $row['domain'];
        } else {
            $name = \ResellerBill\Domains\DomainName::normalise($old['other_domain']);
            if ($name === null) {
                return 'Enter the domain as a name like example.com.';
            }
            $row = $db->one('SELECT * FROM domains WHERE domain = ?', [$name]);
            if ($row !== null && $row['client_id'] !== null && (int) $row['client_id'] !== $clientId) {
                return "$name belongs to another client.";
            }
        }
        if ($row !== null && $row['managed_by'] === 'client') {
            return "Client manages this domain, so it is not billed. Choose \"No domain charge\".";
        }
        if ($row !== null && $row['billed_for_expiry'] !== null && $row['billed_for_expiry'] === $row['expires_at']) {
            $prev = $db->one('SELECT number, status FROM invoices WHERE id = ?', [$row['renewal_invoice_id']]);
            if ($prev !== null && $prev['status'] !== 'void') {
                return "This renewal of $name is already on {$prev['number']}. Choose \"No domain charge\".";
            }
        }
        $kobo = Money::parseNaira($attached ? $old['domain_price'] : $old['other_price']);
        if ($kobo === null || $kobo < 100 || $kobo % 100 !== 0) {
            return 'Enter the domain price as a whole number of naira.';
        }
        return ['name' => $name, 'id' => $row === null ? null : (int) $row['id'], 'kobo' => $kobo,
            'line' => ['description' => \ResellerBill\Domains\DomainBilling::description($name), 'qty' => 1, 'unit_kobo' => $kobo]
                + ($row !== null && $row['expires_at'] !== null ? \ResellerBill\Domains\DomainBilling::coverage((string) $row['expires_at']) : [])];
    }

    private function saveDomainBill(array $bill, int $clientId, int $invoiceId, Request $r): void
    {
        $domains = $this->app->domains();
        $id = $bill['id'];
        if ($id === null && $r->input('track') === '1') {
            $domains->track($bill['name'], null, $clientId);
            $id = (int) $this->app->db()->value('SELECT id FROM domains WHERE domain = ?', [$bill['name']]) ?: null;
        }
        if ($id === null) {
            return;
        }
        $this->app->db()->run('UPDATE domains SET client_id = COALESCE(client_id, ?) WHERE id = ?', [$clientId, $id]);
        (new \ResellerBill\Domains\DomainBilling($this->app->db()))->markBilled($id, $invoiceId);
        if ($r->input('remember') === '1') {
            $domains->setDomainPrice($id, $bill['kobo'], (int) $this->admin()['id']);
        }
    }

    public function show(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $inv = $db->one(
            'SELECT i.*, c.name AS client_name, c.email AS client_email, c.phone AS client_phone, c.address AS client_address, c.city AS client_city, c.state AS client_state, c.country AS client_country, s.domain FROM invoices i JOIN clients c ON c.id = i.client_id LEFT JOIN services s ON s.id = i.service_id WHERE i.id = ?',
            [(int) ($params['id'] ?? 0)]
        );
        if ($inv === null) {
            return Response::html('Page not found', 404);
        }
        return $this->page($r, 'admin/invoice', [
            'inv' => $inv,
            'items' => $db->all('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY id', [$inv['id']]),
            'payments' => $db->all('SELECT * FROM payments WHERE invoice_id = ? ORDER BY id', [$inv['id']]),
            'd' => Invoicing::describe($inv, $this->today()),
            'scripts' => ['print.js'],
            'payLink' => in_array($inv['status'], ['draft', 'sent', 'overdue'], true) ? (new \ResellerBill\Services\PayLink((string) $this->app->config->get('secret_key', '')))->url((string) $this->app->config->get('app_url', ''), (int) $inv['id']) : '',
            'bank' => (string) $this->app->settings()->get('bank_details', ''),
            'billTo' => ['name' => (string) $inv['client_name'], 'email' => (string) $inv['client_email'], 'phone' => (string) $inv['client_phone'], 'address' => \ResellerBill\Services\ClientDetails::addressText(['address' => $inv['client_address'], 'city' => $inv['client_city'], 'state' => $inv['client_state'], 'country' => $inv['client_country']])],
            'brand' => Invoicing::brand($this->app->settings()),
        ], 'invoices', $inv['number']);
    }

    public function markPaid(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $db = $this->app->db();
        $id = (int) ($params['id'] ?? 0);
        $number = (string) $db->value('SELECT number FROM invoices WHERE id = ?', [$id]);
        if ($number === '') {
            return Response::html('Page not found', 404);
        }
        $methods = ['transfer' => 'Bank transfer', 'cash' => 'Cash', 'pos' => 'POS', 'other' => 'Other'];
        $how = $methods[$r->input('method')] ?? 'Bank transfer';
        $note = mb_substr(trim(preg_replace('/\s+/', ' ', $r->input('note'))), 0, 40);
        $res = $this->app->payments()->settle($id, 'manual', 'MAN-' . $number . '-' . bin2hex(random_bytes(4)) . ' - ' . $how . ($note !== '' ? ' - ' . $note : ''));
        if ($res['changed']) {
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'invoice.mark_paid', $number, $r->ip());
            Flash::set('ok', "Invoice $number marked as paid and a receipt was emailed.");
        } else {
            Flash::set('warn', match ($res['reason']) {
                'already_paid' => "Invoice $number is already paid.",
                'void' => "Invoice $number is void and cannot be paid.",
                default => "Invoice $number could not be marked as paid.",
            });
        }
        return Response::redirect($r->input('back') === 'detail' ? $r->url('admin/invoices/' . $id) : $r->url('admin/invoices'));
    }

    public function remind(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        $inv = $this->app->db()->one('SELECT number, status FROM invoices WHERE id = ?', [$id]);
        if ($inv === null) {
            return Response::html('Page not found', 404);
        }
        if (!in_array($inv['status'], ['sent', 'overdue'], true)) {
            Flash::set('warn', 'Only unpaid, sent invoices can be reminded.');
        } else {
            $ok = $this->app->invoiceMailer()->sendInvoice($id, true);
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'invoice.remind', $inv['number'], $r->ip());
            Flash::set($ok ? 'ok' : 'warn', $ok ? "Reminder for {$inv['number']} sent." : 'The email could not be sent. Check your email settings.');
        }
        return Response::redirect($r->url('admin/invoices'));
    }

    /** Cancels an unpaid invoice. A renewal or domain charge that is still due is raised again by the scheduler. */
    public function cancel(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        if ($this->app->invoicing()->cancel($id)) {
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'invoice.cancel', (string) $id, $r->ip());
            Flash::set('ok', 'Invoice cancelled.');
        } else {
            Flash::set('warn', 'Only an unpaid invoice that is not part of an online order can be cancelled.');
        }
        return Response::redirect($r->url('admin/invoices/' . $id));
    }

    public function send(Request $r, array $params): Response
    {
        if ($redirect = $this->guard($r) ?? $this->badCsrf($r)) {
            return $redirect;
        }
        $id = (int) ($params['id'] ?? 0);
        if ($this->app->invoicing()->markSent($id)) {
            $ok = $this->app->invoiceMailer()->sendInvoice($id);
            $this->app->audit()->log('admin', (int) $this->admin()['id'], 'invoice.send', (string) $id, $r->ip());
            Flash::set($ok ? 'ok' : 'warn', $ok ? 'Invoice sent.' : 'Invoice marked as sent, but the email could not be sent.');
        } else {
            Flash::set('warn', 'Only a draft can be sent.');
        }
        return Response::redirect($r->url('admin/invoices/' . $id));
    }
}

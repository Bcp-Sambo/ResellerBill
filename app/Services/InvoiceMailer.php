<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\View;
use ResellerBill\Models\Settings;

/** Builds and sends the invoice and receipt emails. Returns false on failure; never throws. */
final class InvoiceMailer
{
    public function __construct(private Db $db, private Settings $settings, private Mailer $mailer, private View $view, private string $appUrl, private string $secret = '') {}

    public function sendInvoice(int $invoiceId, bool $reminder = false): bool
    {
        return $this->send($invoiceId, $reminder ? 'reminder' : 'invoice');
    }

    /** Sent once, the moment an invoice turns overdue. */
    public function sendOverdue(int $invoiceId): bool
    {
        return $this->send($invoiceId, 'overdue');
    }

    public function sendReceipt(int $invoiceId): bool
    {
        return $this->send($invoiceId, 'receipt');
    }

    private function send(int $invoiceId, string $kind): bool
    {
        try {
            $inv = $this->db->one(
                'SELECT i.*, c.email AS client_email, c.name AS client_name, c.phone AS client_phone, c.address AS client_address, c.city AS client_city, c.state AS client_state, c.country AS client_country FROM invoices i JOIN clients c ON c.id = i.client_id WHERE i.id = ?',
                [$invoiceId]
            );
            if ($inv === null) {
                return false;
            }
            $data = [
                'inv' => $inv,
                'items' => $this->db->all('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY id', [$invoiceId]),
                'company' => (string) $this->settings->get('company_name', 'ResellerBill'),
                'bank' => (string) $this->settings->get('bank_details', ''),
                'link' => rtrim($this->appUrl, '/') . '/portal/invoices/' . $invoiceId,
                'payLink' => (new PayLink($this->secret))->url($this->appUrl, $invoiceId),
                'kind' => $kind,
                'suspendOn' => null,
                'vatRate' => '',
                'hasPdf' => false,
            ];
            $data['billTo'] = ClientDetails::addressText(['address' => $inv['client_address'], 'city' => $inv['client_city'], 'state' => $inv['client_state'], 'country' => $inv['client_country']]);
            $vi = Invoicing::vatInfo($inv, (string) $this->settings->get('vat_mode', 'included') === 'added' ? '' : (string) $this->settings->get('vat_rate', ''));
            $data['vat'] = $vi['vat'];
            $data['vatRate'] = $vi['percent'];
            $data['vatAdded'] = $vi['added'];
            $attachments = [];
            // The first email about an invoice, and the receipt, carry a PDF copy. Reminders only link to it.
            if (in_array($kind, ['invoice', 'receipt'], true) && $this->mailer->canAttach()) {
                try {
                    $pdf = (new InvoicePdf())->render(
                        $inv,
                        $data['items'],
                        Invoicing::brand($this->settings),
                        ['name' => (string) $inv['client_name'], 'email' => (string) $inv['client_email'], 'phone' => (string) $inv['client_phone'], 'address' => ClientDetails::addressText(['address' => $inv['client_address'], 'city' => $inv['client_city'], 'state' => $inv['client_state'], 'country' => $inv['client_country']])],
                        $data['bank'],
                        $data['link'],
                        (new Branding($this->settings, dirname(__DIR__, 2)))->path('logo')
                    );
                    $attachments[] = ['name' => preg_replace('/[^A-Za-z0-9_-]/', '', (string) $inv['number']) . '.pdf', 'data' => $pdf, 'type' => 'application/pdf'];
                    $data['hasPdf'] = true;
                } catch (\Throwable) {
                    // No PDF is better than no email.
                }
            }
            if ($kind === 'overdue' && $inv['kind'] === 'renewal' && $inv['service_id'] !== null) {
                $auto = $this->db->value('SELECT auto_suspend FROM services WHERE id = ?', [$inv['service_id']]);
                $grace = (int) $this->settings->get('grace_days', '3');
                if ((int) $auto === 1) {
                    $data['suspendOn'] = date('Y-m-d', strtotime(max($inv['due_date'], $inv['renewal_for'] ?? '') . ' +' . ($grace + 1) . ' days'));
                }
            }
            $number = $inv['number'];
            $company = $data['company'];
            $subject = match ($kind) {
                'receipt' => "Receipt for invoice $number from $company",
                'reminder' => "Reminder: invoice $number is due",
                'overdue' => "Invoice $number is now overdue",
                default => "Invoice $number from $company",
            };
            $tpl = $kind === 'receipt' ? 'receipt' : 'invoice';
            return $this->mailer->send(
                (string) $inv['client_email'],
                $subject,
                $this->view->render("emails/$tpl", $data),
                $this->view->render("emails/{$tpl}_text", $data),
                $kind,
                $attachments
            );
        } catch (\Throwable) {
            return false;
        }
    }
}

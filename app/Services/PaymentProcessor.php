<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Gateways\Gateway;
use ResellerBill\Gateways\GatewayException;

/**
 * The single path every confirmed payment takes (webhook, browser return, or admin "Mark paid"):
 * verify with the provider, check the amount, mark the invoice paid once, then provision if it was an order.
 */
final class PaymentProcessor
{
    /**
     * @param callable(string):?Gateway $gateways returns the gateway object for a name, or null if not set up
     * @param callable(int):void|null $receipt sends the receipt email
     * @param callable(int):void|null $afterRenewal called with the service id once a renewal is paid (restores a suspended service)
     */
    public function __construct(private Db $db, private Invoicing $invoicing, private Provisioner $provisioner, private $gateways, private Audit $audit, private $receipt = null, private $afterRenewal = null) {}

    /** Starts a hosted checkout for an unpaid invoice and returns the provider URL. @throws GatewayException|\InvalidArgumentException */
    public function startCheckout(string $gatewayName, int $invoiceId, string $callbackUrl): string
    {
        $gw = ($this->gateways)($gatewayName);
        if ($gw === null) {
            throw new \InvalidArgumentException('This payment method is not available.');
        }
        $inv = $this->db->one('SELECT i.*, c.email FROM invoices i JOIN clients c ON c.id = i.client_id WHERE i.id = ?', [$invoiceId]);
        if ($inv === null || !in_array($inv['status'], ['sent', 'overdue'], true) || (int) $inv['total_kobo'] < 1) {
            throw new \InvalidArgumentException('This invoice cannot be paid online.');
        }
        $reference = 'RB-' . $invoiceId . '-' . bin2hex(random_bytes(6));
        $url = $gw->initialize($reference, (int) $inv['total_kobo'], (string) $inv['email'], $callbackUrl);
        $this->db->run('INSERT INTO payment_attempts (invoice_id, gateway, reference, amount_kobo) VALUES (?, ?, ?, ?)', [$invoiceId, $gatewayName, $reference, $inv['total_kobo']]);
        return $url;
    }

    /**
     * @return array{http:int, result:string}
     */
    public function handleWebhook(string $gatewayName, string $rawBody, string $signature): array
    {
        $gw = ($this->gateways)($gatewayName);
        if ($gw === null) {
            return ['http' => 404, 'result' => 'gateway_not_configured'];
        }
        if (!$gw->validSignature($rawBody, $signature)) {
            return ['http' => 401, 'result' => 'bad_signature'];
        }
        $evt = $gw->parseWebhook($rawBody);
        if ($evt === null || $evt['event'] !== 'charge.success') {
            return ['http' => 200, 'result' => 'ignored'];
        }
        $ref = $evt['reference'];
        $this->db->run('INSERT IGNORE INTO webhook_events (gateway, reference, event, payload) VALUES (?, ?, ?, ?)', [$gatewayName, $ref, $evt['event'], mb_substr($rawBody, 0, 60000)]);
        $row = $this->db->one('SELECT id, processed_at FROM webhook_events WHERE gateway = ? AND reference = ?', [$gatewayName, $ref]);
        if ($row !== null && $row['processed_at'] !== null) {
            return ['http' => 200, 'result' => 'duplicate']; // replay: nothing more to do
        }
        try {
            $result = $this->confirm($gatewayName, $ref);
        } catch (GatewayException) {
            return ['http' => 500, 'result' => 'verify_failed']; // not marked processed, so the provider's retry gets another go
        }
        $this->db->run('UPDATE webhook_events SET processed_at = UTC_TIMESTAMP(), result = ? WHERE gateway = ? AND reference = ?', [$result, $gatewayName, $ref]);
        return ['http' => 200, 'result' => $result];
    }

    /**
     * Verifies a reference with the provider and settles the invoice. Idempotent.
     * @return string paid | already_paid | unknown_reference | not_paid | amount_mismatch | invoice_void
     * @throws GatewayException when the provider cannot be reached
     */
    public function confirm(string $gatewayName, string $reference): string
    {
        $gw = ($this->gateways)($gatewayName);
        $attempt = $this->db->one('SELECT * FROM payment_attempts WHERE gateway = ? AND reference = ?', [$gatewayName, $reference]);
        if ($gw === null || $attempt === null) {
            return 'unknown_reference';
        }
        $v = $gw->verify($reference);
        if (!$v['paid']) {
            return 'not_paid';
        }
        $invoiceId = (int) $attempt['invoice_id'];
        $inv = $this->db->one('SELECT total_kobo FROM invoices WHERE id = ?', [$invoiceId]);
        if ($inv === null || $v['reference'] !== $reference || $v['currency'] !== 'NGN'
            || $v['amount_kobo'] !== (int) $attempt['amount_kobo'] || $v['amount_kobo'] !== (int) $inv['total_kobo']) {
            $this->audit->log('system', null, 'payment.amount_mismatch', $reference, '', ['invoice_id' => $invoiceId, 'paid_kobo' => $v['amount_kobo'], 'currency' => $v['currency'], 'expected_kobo' => $inv['total_kobo'] ?? null]);
            return 'amount_mismatch';
        }
        $res = $this->settle($invoiceId, $gatewayName, $reference, $v['raw']);
        if ($res['reason'] === 'already_paid') {
            // Paid twice (for example by transfer first). The money is real, so flag it for the admin.
            $this->audit->log('system', null, 'payment.paid_twice', $reference, '', ['invoice_id' => $invoiceId]);
            return 'already_paid';
        }
        return $res['reason'] === 'paid' ? 'paid' : $res['reason'];
    }

    /**
     * Marks the invoice paid, then does what the invoice kind calls for. Used for gateway payments and admin "Mark paid".
     * @return array{changed:bool, reason:string}
     */
    public function settle(int $invoiceId, string $gateway, string $reference, ?string $raw = null): array
    {
        $res = $this->invoicing->markPaid($invoiceId, $gateway, $reference, $raw);
        if (!$res['changed']) {
            return $res;
        }
        if ($this->receipt) {
            try {
                ($this->receipt)($invoiceId);
            } catch (\Throwable) {
                // a failed email must never undo a payment
            }
        }
        $renewalService = $this->db->value("SELECT service_id FROM invoices WHERE id = ? AND kind = 'renewal'", [$invoiceId]);
        if ($renewalService !== null && $renewalService !== false && $this->afterRenewal) {
            try {
                ($this->afterRenewal)((int) $renewalService);
            } catch (\Throwable) {
                // the scheduler's restore job will try again
            }
        }
        $orderId = $this->db->value("SELECT order_id FROM invoices WHERE id = ? AND kind = 'order'", [$invoiceId]);
        if ($orderId !== null && $orderId !== false) {
            $this->provisioner->run((int) $orderId);
        }
        return $res;
    }
}

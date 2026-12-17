<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\Format;

/** Creates an order and its invoice. The price always comes from the database, never from the browser. */
final class Orders
{
    public function __construct(private Db $db, private Invoicing $invoicing, private string $timezone = 'Africa/Lagos') {}

    /** Lower-cases and validates a domain name. Returns null if it is not a valid host name. */
    public static function cleanDomain(string $input): ?string
    {
        $d = strtolower(trim($input));
        $d = (string) preg_replace('#^https?://#', '', $d);
        $d = rtrim((string) preg_replace('#/.*$#', '', $d), '.');
        $d = (string) preg_replace('/^www\./', '', $d);
        if (strlen($d) > 253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/', $d)) {
            return null;
        }
        return $d;
    }

    /**
     * What the customer sees on the status page. Raw errors are never shown to them.
     * @return array{steps:array<int,array{label:string,state:string}>, headline:string, done:bool}
     */
    public static function progress(array $order): array
    {
        $st = (string) $order['status'];
        $paid = $st !== 'pending_payment';
        $made = $st === 'complete';
        $mk = fn(string $label, string $state) => ['label' => $label, 'state' => $state];
        $steps = [
            $mk('Payment confirmed', $paid ? 'done' : 'current'),
            $mk('Account created', $made ? 'done' : ($paid ? 'current' : 'todo')),
            $mk('Login details sent', $made ? 'done' : 'todo'),
            $mk('Ready', $made ? 'done' : 'todo'),
        ];
        $headline = match ($st) {
            'pending_payment' => 'Waiting for your payment',
            'complete' => 'Your hosting is ready',
            'failed' => 'We are finishing your setup',
            default => 'Setting up your hosting',
        };
        return ['steps' => $steps, 'headline' => $headline, 'done' => $made];
    }

    /** @return array<int, array<string,mixed>> orderable packages that have a price for $cycle */
    public function packages(string $cycle): array
    {
        $col = $cycle === 'yearly' ? 'price_yearly_kobo' : 'price_monthly_kobo';
        return $this->db->all("SELECT *, $col AS price_kobo FROM packages WHERE orderable = 1 AND $col IS NOT NULL AND $col > 0 ORDER BY sort, id");
    }

    /**
     * @return array{order_id:int, invoice_id:int}
     * @throws \InvalidArgumentException with a message that is safe to show the customer
     */
    public function create(int $clientId, int $packageId, string $domainInput, string $cycle, string $notes = '', array $addonIds = []): array
    {
        if (!in_array($cycle, ['monthly', 'yearly'], true)) {
            throw new \InvalidArgumentException('Choose monthly or yearly billing.');
        }
        $domain = self::cleanDomain($domainInput);
        if ($domain === null) {
            throw new \InvalidArgumentException('Enter a valid domain name, for example yourbusiness.com.');
        }
        $pkg = null;
        foreach ($this->packages($cycle) as $p) {
            if ((int) $p['id'] === $packageId) {
                $pkg = $p;
            }
        }
        if ($pkg === null) {
            throw new \InvalidArgumentException('That package is not available. Please choose another.');
        }
        if ($this->db->value("SELECT COUNT(*) FROM services WHERE domain = ? AND status <> 'cancelled'", [$domain]) > 0) {
            throw new \InvalidArgumentException('This domain already has hosting with us. Log in to manage it.');
        }
        $extras = (new Addons($this->db))->pick($addonIds, $cycle);
        $amount = (int) $pkg['price_kobo']; // the hosting price alone: it becomes the service's renewal price
        $orderId = $this->db->insert(
            "INSERT INTO orders (client_id, package_id, domain, cycle, amount_kobo, status, notes) VALUES (?, ?, ?, ?, ?, 'pending_payment', ?)",
            [$clientId, $packageId, $domain, $cycle, $amount, mb_substr($notes, 0, 500)]
        );
        try {
            $items = [['description' => sprintf('%s hosting, %s (%s)', $pkg['name'], $domain, $cycle), 'qty' => 1, 'unit_kobo' => $amount, 'package_id' => $packageId] + Invoicing::period(Format::today($this->timezone), $cycle)];
            foreach ($extras as $x) {
                $this->db->run('INSERT INTO order_addons (order_id, addon_id, name, billing, price_kobo) VALUES (?, ?, ?, ?, ?)', [$orderId, $x['id'], $x['name'], $x['billing'], $x['price_kobo']]);
                $line = ['description' => $x['name'] . ($x['billing'] === 'recurring' ? sprintf(' (%s)', $cycle) : ''), 'qty' => 1, 'unit_kobo' => (int) $x['price_kobo']];
                $items[] = $x['billing'] === 'recurring' ? $line + Invoicing::period(Format::today($this->timezone), $cycle) : $line;
            }
            $invoiceId = $this->invoicing->create([
                'client_id' => $clientId,
                'kind' => 'order',
                'status' => 'sent',
                'order_id' => $orderId,
                'due_date' => Format::today($this->timezone),
                'items' => $items,
            ]);
        } catch (\Throwable $e) {
            $this->db->run('DELETE FROM orders WHERE id = ?', [$orderId]); // its add-on rows go with it
            throw $e;
        }
        $this->db->run('UPDATE orders SET invoice_id = ? WHERE id = ?', [$invoiceId, $orderId]);
        return ['order_id' => $orderId, 'invoice_id' => $invoiceId];
    }
}

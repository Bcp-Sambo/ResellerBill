<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Controllers;

use ResellerBill\Core\App;
use ResellerBill\Core\Request;
use ResellerBill\Core\Response;

/** Payment provider callbacks. No session and no CSRF: the signature on the raw body is the proof. */
final class WebhookController
{
    public function __construct(private App $app) {}

    public function receive(Request $r, array $params): Response
    {
        $gateway = (string) ($params['gateway'] ?? '');
        $signature = (string) ($r->server['HTTP_X_PAYSTACK_SIGNATURE'] ?? '');
        try {
            $res = $this->app->payments()->handleWebhook($gateway, $r->rawBody(), $signature);
        } catch (\Throwable $e) {
            @file_put_contents($this->app->root . '/storage/logs/webhook.log', gmdate('c') . " $gateway " . get_class($e) . ': ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
            return Response::json(['ok' => false], 500); // the provider will retry
        }
        return Response::json(['ok' => $res['http'] === 200, 'result' => $res['result']], $res['http']);
    }
}

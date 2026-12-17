<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Services;

use ResellerBill\Core\Crypto;
use ResellerBill\Core\Migrator;
use ResellerBill\Core\RateLimiter;
use ResellerBill\Models\Admins;
use ResellerBill\Models\Settings;
use ResellerBill\Services\AdminAuth;
use ResellerBill\Services\Audit;
use ResellerBill\Services\SettingsValidator;
use ResellerBill\Tests\DbTestCase;

final class AuthSettingsTest extends DbTestCase
{
    private function auth($db): AdminAuth
    {
        return new AdminAuth($db, new RateLimiter($db), new Audit($db));
    }

    public function testLoginThrottlesAfterFiveFailuresEvenWithRightPassword(): void
    {
        $db = $this->freshDb();
        (new Admins($db))->create('boss@example.com', 'Boss', 'correct-horse-1');
        $auth = $this->auth($db);
        for ($i = 0; $i < AdminAuth::MAX_PER_EMAIL; $i++) {
            $res = $auth->attempt('boss@example.com', 'wrong', '10.0.0.1');
            $this->assertSame('Wrong email or password.', $res['error']);
        }
        $locked = $auth->attempt('boss@example.com', 'correct-horse-1', '10.0.0.2');
        $this->assertTrue(!$locked['ok'], 'locked out');
        $this->assertTrue(str_contains((string) $locked['error'], 'Too many'));
    }

    public function testSuccessfulLoginWorksAndClearsFailures(): void
    {
        $db = $this->freshDb();
        (new Admins($db))->create('Boss@Example.com', 'Boss', 'correct-horse-1');
        $auth = $this->auth($db);
        $auth->attempt('boss@example.com', 'nope', '10.0.0.1');
        $ok = $auth->attempt('BOSS@example.com', 'correct-horse-1', '10.0.0.1');
        $this->assertTrue($ok['ok']);
        $this->assertSame('boss@example.com', $ok['admin']['email']);
        $this->assertTrue(!$auth->attempt('boss@example.com', 'x', '10.0.0.1')['ok']);
        $this->assertTrue($auth->attempt('boss@example.com', 'correct-horse-1', '10.0.0.1')['ok'], 'counter was reset by success');
        $this->assertTrue((int) $db->value("SELECT COUNT(*) FROM audit_log WHERE action = 'admin.login'") >= 1);
    }

    public function testUnknownEmailGetsSameErrorAndIpIsThrottled(): void
    {
        $db = $this->freshDb();
        $auth = $this->auth($db);
        $this->assertSame('Wrong email or password.', $auth->attempt('ghost@example.com', 'x', '9.9.9.9')['error']);
        for ($i = 0; $i < AdminAuth::MAX_PER_IP; $i++) {
            $auth->attempt("u$i@example.com", 'x', '9.9.9.9');
        }
        $this->assertTrue(str_contains((string) $auth->attempt('new@example.com', 'x', '9.9.9.9')['error'], 'Too many'));
    }

    public function testSecretsAreEncryptedAtRestAndMaskedByIsSet(): void
    {
        $db = $this->freshDb();
        $s = new Settings($db, new Crypto(Crypto::generateKey()));
        $s->set('whm_token', 'SUPERSECRETTOKEN');
        $s->set('company_name', 'Acme');
        $raw = (string) $db->value("SELECT `value` FROM settings WHERE `key` = 'whm_token'");
        $this->assertTrue(!str_contains($raw, 'SUPERSECRETTOKEN'), 'not stored in plain text');
        $this->assertSame('SUPERSECRETTOKEN', $s->get('whm_token'));
        $this->assertTrue($s->isSet('whm_token'));
        $this->assertTrue(!$s->isSet('smtp_password'));
        $this->assertSame('Acme', (string) $db->value("SELECT `value` FROM settings WHERE `key` = 'company_name'"));
    }

    public function testMigrationsAreIdempotent(): void
    {
        $db = $this->freshDb();
        $again = (new Migrator($db, dirname(__DIR__, 2) . '/migrations'))->run();
        $this->assertSame([], $again);
    }

    public function testValidatorAcceptsGoodInputAndKeepsBlankSecretOut(): void
    {
        $res = SettingsValidator::validate([
            'company_name' => 'Acme', 'support_email' => 'help@acme.ng', 'timezone' => 'Africa/Lagos',
            'grace_days' => '5', 'reminder_days' => '1, 7,3,3', 'smtp_port' => '587', 'smtp_secure' => 'tls',
            'whm_host' => 'https://S1.example.com:2087/', 'whm_token' => '', 'smtp_password' => 'pw',
        ]);
        $this->assertSame([], $res['errors']);
        $this->assertSame('7,3,1', $res['values']['reminder_days']);
        $this->assertSame('s1.example.com', $res['values']['whm_host']);
        $this->assertTrue(!array_key_exists('whm_token', $res['values']), 'blank token keeps the saved one');
        $this->assertSame('pw', $res['values']['smtp_password']);
    }

    public function testValidatorRejectsBadInput(): void
    {
        $res = SettingsValidator::validate([
            'company_name' => '', 'support_email' => 'nope', 'timezone' => 'Mars/Base',
            'grace_days' => '-1', 'reminder_days' => 'a,b', 'smtp_port' => '99999',
        ]);
        foreach (['company_name', 'support_email', 'timezone', 'grace_days', 'reminder_days', 'smtp_port'] as $k) {
            $this->assertTrue(isset($res['errors'][$k]), "error for $k");
        }
    }
}

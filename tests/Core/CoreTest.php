<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Tests\Core;

use ResellerBill\Core\Crypto;
use ResellerBill\Core\Csrf;
use ResellerBill\Core\Migrator;
use ResellerBill\Core\Request;
use ResellerBill\Core\Router;
use ResellerBill\Core\View;
use ResellerBill\Tests\TestCase;

final class CoreTest extends TestCase
{
    public function testRouterMatchesParamsAndMethods(): void
    {
        $r = new Router();
        $r->get('/order/status/{id}', fn($req, $p) => \ResellerBill\Core\Response::html('order ' . $p['id']));
        $this->assertSame('order 42', $r->dispatch(Request::make('GET', '/order/status/42', ''))->body);
        $this->assertSame(405, $r->dispatch(Request::make('POST', '/order/status/42', ''))->status);
        $this->assertSame(404, $r->dispatch(Request::make('GET', '/nope', ''))->status);
    }

    public function testBasePathWorksInSubfolderWithAndWithoutPublicRewrite(): void
    {
        $this->assertSame('/billing', Request::detectBasePath('/billing/public/index.php', '/billing/login'));
        $this->assertSame('/billing/public', Request::detectBasePath('/billing/public/index.php', '/billing/public/login'));
        $this->assertSame('', Request::detectBasePath('/index.php', '/login'));
        $this->assertSame('/billing', Request::detectBasePath('/billing/public/install/index.php', '/billing/install/'));
        $req = Request::make('GET', '/billing/portal/', '/billing');
        $this->assertSame('/portal', $req->path);
        $this->assertSame('/billing/login', $req->url('login'));
    }

    public function testCsrfAcceptsOnlyTheIssuedToken(): void
    {
        $session = [];
        $csrf = new Csrf($session);
        $token = $csrf->token();
        $this->assertTrue($csrf->verify($token));
        $this->assertTrue(!$csrf->verify('wrong'));
        $this->assertTrue(!$csrf->verify(null));
        $fresh = [];
        $this->assertTrue(!(new Csrf($fresh))->verify(''));
    }

    public function testCryptoRoundTripAndTamperDetection(): void
    {
        $c = new Crypto(Crypto::generateKey());
        $enc = $c->encrypt('whm-secret-token');
        $this->assertTrue(!str_contains($enc, 'whm-secret-token'));
        $this->assertSame('whm-secret-token', $c->decrypt($enc));
        $this->assertTrue($c->encrypt('a') !== $c->encrypt('a'), 'random IV');
        $bad = substr($enc, 0, -2) . (str_ends_with($enc, 'AA') ? 'BB' : 'AA');
        $this->expectException(\RuntimeException::class, fn() => $c->decrypt($bad));
        $other = new Crypto(Crypto::generateKey());
        $this->expectException(\RuntimeException::class, fn() => $other->decrypt($enc));
    }

    public function testViewEscapesWhenTemplatesUseE(): void
    {
        $dir = sys_get_temp_dir() . '/rb_view_' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("$dir/hello.php", 'Hi <?= e($name) ?>');
        file_put_contents("$dir/wrap.php", '[<?= $content ?>]');
        $v = new View($dir);
        $this->assertSame('Hi &lt;b&gt;', $v->render('hello', ['name' => '<b>']));
        $this->assertSame('[Hi x]', $v->render('hello', ['name' => 'x'], 'wrap'));
        unlink("$dir/hello.php"); unlink("$dir/wrap.php"); rmdir($dir);
    }

    public function testMigratorSplitsStatementsAndIgnoresComments(): void
    {
        $sql = "-- header\nCREATE TABLE a (id INT);\n\n-- note\nCREATE TABLE b (id INT);\n";
        $this->assertSame(['CREATE TABLE a (id INT)', 'CREATE TABLE b (id INT)'], Migrator::splitStatements($sql));
    }
}

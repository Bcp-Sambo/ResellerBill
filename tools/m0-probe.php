<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);
/**
 * ResellerBill M0 probe: checks the WHM API calls the app depends on.
 *
 * Usage (the token is read from the environment so it never lands in shell history or chat):
 *   WHM_TOKEN='your-token' php tools/m0-probe.php <whm-host> <whm-username> [test-cpanel-user] [options]
 *
 * Options:
 *   --allow-suspend        suspend then immediately unsuspend the named TEST account
 *   --set-password=USER    set a random password on a THROWAWAY account (checks the passwd permission)
 *   --create-user=NAME     create a throwaway account (needs --create-domain and --plan)
 *   --create-domain=DOMAIN throwaway domain for the account above
 *   --plan=PLAN            WHM package name to create the throwaway account on
 *   --email=ADDRESS        contact email for the throwaway account (default: probe@<domain>)
 *
 * Read-only steps always run. Write steps run only when you pass the flags above.
 * The probe cannot delete the throwaway account (removeacct is not built in v1):
 * remove it yourself in WHM -> Terminate an Account.
 * The probe never prints the token, the generated password or the one-click session URL.
 */
require __DIR__ . '/../app/bootstrap.php';

use ResellerBill\Whm\CurlHttp;
use ResellerBill\Whm\WhmClient;

$opts = [];
$args = [];
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--')) {
        [$k, $v] = array_pad(explode('=', substr($a, 2), 2), 2, true);
        $opts[$k] = $v;
    } else {
        $args[] = $a;
    }
}
[$host, $user, $testUser] = [$args[0] ?? null, $args[1] ?? null, $args[2] ?? null];
$token = getenv('WHM_TOKEN') ?: '';
if (!$host || !$user || $token === '') {
    fwrite(STDERR, "Usage: WHM_TOKEN=... php tools/m0-probe.php <whm-host> <whm-username> [test-cpanel-user] [--allow-suspend] [--create-user=X --create-domain=Y --plan=Z]\n");
    exit(2);
}

$whm = new WhmClient($host, $user, $token, new CurlHttp());
$failed = 0;
$step = function (string $name, callable $fn) use (&$failed): void {
    try {
        $out = $fn();
        echo "PASS  $name" . ($out ? " - $out" : '') . "\n";
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL  $name - " . $e->getMessage() . "\n";
    }
};

$step('1. List accounts (listaccts)', function () use ($whm) {
    $rows = $whm->listAccounts();
    $sample = array_slice(array_column($rows, 'user'), 0, 5);
    return count($rows) . ' accounts (e.g. ' . implode(', ', $sample) . ')';
});

$packages = [];
$step('2. List packages (listpkgs)', function () use ($whm, &$packages) {
    $packages = $whm->listPackages();
    return count($packages) . ' packages (' . implode(', ', array_slice(array_column($packages, 'name'), 0, 5)) . ')';
});

if ($testUser) {
    $step("3. Account summary (accountsummary) for $testUser", function () use ($whm, $testUser) {
        $a = $whm->accountSummary($testUser);
        return $a ? "found, domain {$a['domain']}, plan {$a['plan']}" : 'not found';
    });
    $step("4. One-click cPanel login (create_user_session) for $testUser", function () use ($whm, $testUser) {
        $url = $whm->createUserSession($testUser);
        return 'session URL received (' . parse_url($url, PHP_URL_HOST) . ')';
    });
    if (isset($opts['allow-suspend'])) {
        $step("5. Suspend $testUser (suspendacct)", function () use ($whm, $testUser) {
            $whm->suspend($testUser, 'ResellerBill probe');
            return 'ok';
        });
        $step("6. Unsuspend $testUser (unsuspendacct)", function () use ($whm, $testUser) {
            $whm->unsuspend($testUser);
            return 'ok';
        });
    } else {
        echo "SKIP  5-6. Suspend/unsuspend (re-run with --allow-suspend on a TEST account)\n";
    }
} else {
    echo "SKIP  3-6. Pass a test cPanel username as the third argument to test summary, login and suspend\n";
}

if (isset($opts['set-password'])) {
    // Changes the password of a THROWAWAY account, to check the reseller login is allowed to call "passwd".
    $pu = (string) $opts['set-password'];
    $step("8. Set a random password on {$pu} (passwd)", function () use ($whm, $pu) {
        $whm->changePassword($pu, 'Rb9!' . bin2hex(random_bytes(12)));
        return 'ok';
    });
} else {
    echo "SKIP  8. passwd (pass --set-password=USER naming a THROWAWAY account; its password is changed)\n";
}

if (isset($opts['create-user'], $opts['create-domain'], $opts['plan'])) {
    $cu = (string) $opts['create-user'];
    $cd = (string) $opts['create-domain'];
    $plan = (string) $opts['plan'];
    $email = is_string($opts['email'] ?? null) ? $opts['email'] : "probe@$cd";
    $step("7. Create throwaway account $cu on $cd (createacct)", function () use ($whm, $cu, $cd, $plan, $email) {
        if ($whm->accountSummary($cu) !== null) {
            throw new RuntimeException("user '$cu' already exists; pick another throwaway name");
        }
        $whm->createAccount($cu, $cd, bin2hex(random_bytes(10)), $plan, $email);
        $made = $whm->accountSummary($cu);
        return $made ? "created ($cu). Remove it in WHM -> Terminate an Account" : 'call succeeded but account not visible yet';
    });
} else {
    echo "SKIP  7. createacct (pass --create-user, --create-domain and --plan with a throwaway domain)\n";
}

echo $failed
    ? "\n$failed step(s) failed. A denied call means a missing reseller ACL: stop and tell the owner. Do not work around it.\n"
    : "\nAll run steps passed.\n";
exit($failed ? 1 : 0);

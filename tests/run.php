<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/TestCase.php';
require __DIR__ . '/DbTestCase.php';

$filter = $argv[1] ?? null;
$pass = 0; $fail = 0; $skip = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (!str_ends_with($f->getFilename(), 'Test.php')) { continue; }
    require_once $f->getPathname();
}
foreach (get_declared_classes() as $class) {
    if (!is_subclass_of($class, \ResellerBill\Tests\TestCase::class)) { continue; }
    foreach (get_class_methods($class) as $m) {
        if (!str_starts_with($m, 'test')) { continue; }
        if ($filter && !str_contains("$class::$m", $filter)) { continue; }
        try { (new $class())->$m(); $pass++; echo "PASS $class::$m\n"; }
        catch (\ResellerBill\Tests\SkipException $e) { $skip++; echo "SKIP $class::$m (" . $e->getMessage() . ")\n"; }
        catch (\Throwable $e) { $fail++; echo "FAIL $class::$m — " . $e->getMessage() . "\n"; }
    }
}
echo "\n$pass passed, $fail failed, $skip skipped\n";
exit($fail > 0 ? 1 : 0);

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Money;

/** Checks the form an admin fills in to record a hosting account that already exists on WHM. */
final class ServiceEntry
{
    /**
     * @param array<string,mixed> $in
     * @param array<string,mixed>|null $package the chosen package row, for the default price
     * @return array{values:array<string,mixed>, errors:array<string,string>}
     */
    public static function validate(array $in, ?array $package): array
    {
        $s = fn(string $k) => isset($in[$k]) && is_string($in[$k]) ? trim($in[$k]) : '';
        $domain = strtolower(preg_replace('#^https?://#i', '', $s('domain')));
        $domain = rtrim(explode('/', $domain)[0], '.');
        $user = strtolower($s('cpanel_user'));
        $cycle = $s('cycle') === 'yearly' ? 'yearly' : 'monthly';
        $due = $s('due');
        $err = [];
        if (!preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
            $err['domain'] = 'Enter a domain name such as yourbusiness.com.';
        }
        if (!preg_match('/^[a-z][a-z0-9]{0,31}$/', $user)) {
            $err['cpanel_user'] = 'Enter the cPanel username: letters and digits only, starting with a letter.';
        }
        if ($package === null) {
            $err['package_id'] = 'Choose a package.';
        }
        $typed = $s('price');
        $price = $typed === '' ? ($package !== null ? (int) $package['price_' . $cycle . '_kobo'] : 0) : (Money::parseNaira($typed) ?? 0);
        if ($price < 1) {
            $err['price'] = $typed === '' ? 'This package has no ' . $cycle . ' price. Type the price to charge.' : 'Enter the price in naira, for example 25,000.';
        }
        $d = \DateTime::createFromFormat('!Y-m-d', $due);
        if ($d === false || $d->format('Y-m-d') !== $due) {
            $err['due'] = 'Choose the date the next payment is due.';
        }
        return ['values' => ['domain' => $domain, 'cpanel_user' => $user, 'cycle' => $cycle, 'price_kobo' => $price, 'due' => $due], 'errors' => $err];
    }
}

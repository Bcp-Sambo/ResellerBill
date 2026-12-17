<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;

/** The contact and billing details we collect when someone orders. */
final class ClientDetails
{
    /**
     * @param array<string,mixed> $in raw form values
     * @return array{values:array<string,string>, error:string}
     */
    public static function validate(array $in, bool $termsRequired): array
    {
        $v = [];
        foreach (['phone' => 40, 'address' => 255, 'city' => 100, 'state' => 100, 'country' => 100] as $k => $max) {
            $val = isset($in[$k]) && is_string($in[$k]) ? trim(preg_replace('/\s+/', ' ', $in[$k])) : '';
            $v[$k] = mb_substr($val, 0, $max);
        }
        $digits = preg_match_all('/\d/', $v['phone']);
        $error = '';
        if (!preg_match('/^\+?[\d\s().-]+$/', $v['phone']) || $digits < 7 || $digits > 15) {
            $error = 'Enter a phone number we can reach you on, for example +234 801 234 5678.';
        } elseif ($v['address'] === '') {
            $error = 'Enter your street address.';
        } elseif ($v['city'] === '') {
            $error = 'Enter your city.';
        } elseif ($v['state'] === '') {
            $error = 'Enter your state or region.';
        } elseif ($v['country'] === '') {
            $error = 'Enter your country.';
        } elseif ($termsRequired && ($in['accept_terms'] ?? '') !== '1') {
            $error = 'Please tick the box to accept the terms and conditions.';
        }
        return ['values' => $v, 'error' => $error];
    }

    /**
     * The admin's edit form. Unlike ordering, only name and email are required: older clients have no phone or address.
     * @param array<string,mixed> $in
     * @return array{values:array<string,string>, errors:array<string,string>}
     */
    public static function validateEdit(array $in): array
    {
        $v = [];
        foreach (['name' => 150, 'email' => 190, 'company' => 150, 'phone' => 40, 'address' => 255, 'city' => 100, 'state' => 100, 'country' => 100] as $k => $max) {
            $val = isset($in[$k]) && is_string($in[$k]) ? trim(preg_replace('/\s+/', ' ', $in[$k])) : '';
            $v[$k] = mb_substr($val, 0, $max);
        }
        $v['email'] = strtolower($v['email']);
        $err = [];
        if ($v['name'] === '') {
            $err['name'] = 'Enter the client\'s name.';
        }
        if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            $err['email'] = 'Enter a valid email address.';
        }
        if ($v['phone'] !== '') {
            $digits = preg_match_all('/\d/', $v['phone']);
            if (!preg_match('/^\+?[\d\s().-]+$/', $v['phone']) || $digits < 7 || $digits > 15) {
                $err['phone'] = 'Enter a valid phone number, or leave it empty.';
            }
        }
        return ['values' => $v, 'errors' => $err];
    }

    /** "12 Allen Avenue\nIkeja, Lagos\nNigeria" */
    public static function addressText(array $c): string
    {
        $line2 = implode(', ', array_filter([(string) ($c['city'] ?? ''), (string) ($c['state'] ?? '')], fn($x) => $x !== ''));
        return implode("\n", array_filter([(string) ($c['address'] ?? ''), $line2, (string) ($c['country'] ?? '')], fn($x) => $x !== ''));
    }

    /**
     * Saves details for a client. With $onlyIfEmpty (someone who is not logged in, ordering with an existing email)
     * nothing is overwritten, so a stranger cannot change another person's details.
     * @param array<string,string> $v
     */
    public static function save(Db $db, int $clientId, array $v, bool $onlyIfEmpty): void
    {
        $db->run(
            'UPDATE clients SET phone = ?, address = ?, city = ?, state = ?, country = ? WHERE id = ?' . ($onlyIfEmpty ? " AND phone = ''" : ''),
            [$v['phone'], $v['address'], $v['city'], $v['state'], $v['country'], $clientId]
        );
    }
}

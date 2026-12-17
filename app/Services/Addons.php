<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\Money;

/** The add-on services the owner sells (managed hosting, setup fees, ...). Prices always come from here, never from the browser. */
final class Addons
{
    public function __construct(private Db $db) {}

    /**
     * What the owner typed on the add-on form, checked. Prices are in naira text ("5,000").
     * A recurring add-on needs a monthly or yearly price; a missing yearly price defaults to 12 x monthly.
     * @param array<string,mixed> $in
     * @return array{values:array<string,mixed>, errors:array<string,string>}
     */
    public static function validate(array $in): array
    {
        $str = fn(string $k, int $max) => mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($in[$k] ?? ''))), 0, $max);
        $v = [
            'name' => $str('name', 120),
            'description' => $str('description', 255),
            'billing' => ($in['billing'] ?? '') === 'one_time' ? 'one_time' : 'recurring',
            'active' => !empty($in['active']) ? 1 : 0,
            'price_once_kobo' => null, 'price_monthly_kobo' => null, 'price_yearly_kobo' => null,
        ];
        $err = [];
        if ($v['name'] === '') {
            $err['name'] = 'Enter a name for this service.';
        }
        $money = function (string $field) use ($in, &$err): ?int {
            $raw = trim((string) ($in[$field] ?? ''));
            if ($raw === '') {
                return null;
            }
            $k = Money::parseNaira($raw);
            if ($k === null || $k < 1) {
                $err[$field] = 'Enter an amount in naira, for example 5,000.';
                return null;
            }
            return $k;
        };
        if ($v['billing'] === 'one_time') {
            $v['price_once_kobo'] = $money('price_once');
            if ($v['price_once_kobo'] === null && !isset($err['price_once'])) {
                $err['price_once'] = 'Enter the price.';
            }
        } else {
            $v['price_monthly_kobo'] = $money('price_monthly');
            $v['price_yearly_kobo'] = $money('price_yearly');
            if ($v['price_yearly_kobo'] === null && $v['price_monthly_kobo'] !== null) {
                $v['price_yearly_kobo'] = $v['price_monthly_kobo'] * 12;
            }
            if ($v['price_monthly_kobo'] === null && $v['price_yearly_kobo'] === null && !isset($err['price_monthly']) && !isset($err['price_yearly'])) {
                $err['price_monthly'] = 'Enter a monthly price, a yearly price, or both.';
            }
        }
        return ['values' => $v, 'errors' => $err];
    }

    /** The price of an add-on for a service billed $cycle, or null when it is not sold that way. */
    public static function priceFor(array $addon, string $cycle): ?int
    {
        $k = $addon['billing'] === 'one_time' ? ($addon['price_once_kobo'] ?? null) : ($addon[$cycle === 'yearly' ? 'price_yearly_kobo' : 'price_monthly_kobo'] ?? null);
        return $k !== null && (int) $k > 0 ? (int) $k : null;
    }

    /** @return array<int,array<string,mixed>> add-ons offered on the order page that can be bought with this billing cycle */
    public function forOrderPage(): array
    {
        return $this->db->all('SELECT * FROM addons WHERE active = 1 ORDER BY sort, id');
    }

    /**
     * Checks the add-ons chosen on an order and returns them with their price for the cycle.
     * @param array<int,mixed> $ids
     * @return array<int,array<string,mixed>>
     * @throws \InvalidArgumentException when one is not available
     */
    public function pick(array $ids, string $cycle): array
    {
        $out = [];
        foreach (array_unique(array_filter(array_map(fn($x) => is_string($x) && ctype_digit($x) ? (int) $x : 0, $ids))) as $id) {
            $a = $this->db->one('SELECT * FROM addons WHERE id = ? AND active = 1', [$id]);
            $price = $a === null ? null : self::priceFor($a, $cycle);
            if ($a === null || $price === null) {
                throw new \InvalidArgumentException('One of the extras you chose is not available with this billing cycle. Please review your choices.');
            }
            $out[] = $a + ['price_kobo' => $price];
        }
        return $out;
    }
}

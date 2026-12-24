<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

use ResellerBill\Core\Db;
use ResellerBill\Core\RateLimiter;
use ResellerBill\Whm\WhmClient;

/**
 * A customer sets their own cPanel password. It goes straight to WHM and is never stored, logged or emailed.
 */
final class CpanelPassword
{
    public const MIN_LENGTH = 12;
    public const MAX_LENGTH = 64;
    public const MAX_PER_HOUR = 5;
    private const COMMON = ['password1234', '123456789012', 'qwertyuiop12', 'password12345', 'passw0rd1234', 'iloveyou1234', 'administrator', 'welcome12345', 'letmein123456', '111111111111'];

    /** @param callable(array $service):void|null $notify emails "your password was changed" */
    public function __construct(private Db $db, private RateLimiter $limiter, private Audit $audit, private ?WhmClient $whm, private $notify = null) {}

    /** @return string an error in plain words, or '' when changed */
    public function change(int $clientId, int $serviceId, #[\SensitiveParameter] string $new, #[\SensitiveParameter] string $confirm, string $ip): string
    {
        $s = $this->db->one('SELECT * FROM services WHERE id = ? AND client_id = ?', [$serviceId, $clientId]);
        if ($s === null) {
            return 'Service not found.';
        }
        if ($s['status'] !== 'active') {
            return $s['status'] === 'suspended'
                ? 'You cannot change the password while the service is suspended.'
                : 'You can change the password once the service has finished setting up.';
        }
        $scope = 'cpw:service:' . $serviceId;
        if ($this->limiter->tooMany($scope, self::MAX_PER_HOUR, 3600)) {
            return 'Too many attempts. Please wait an hour.';
        }
        $this->limiter->hit($scope);
        $problem = self::problem($new, $confirm, (string) $s['cpanel_user']);
        if ($problem !== '') {
            return $problem;
        }
        if ($this->whm === null) {
            return 'We could not change the password right now. Please contact support.';
        }
        try {
            $this->whm->changePassword((string) $s['cpanel_user'], $new);
        } catch (\Throwable) {
            // WHM's own message is not shown or logged: it could repeat the password.
            return 'The hosting server did not accept that password. Try a longer, more varied one, or contact support.';
        }
        $this->audit->log('client', $clientId, 'client_changed_cpanel_password', 'service:' . $serviceId, $ip);
        if ($this->notify) {
            try {
                ($this->notify)($s);
            } catch (\Throwable) {
                // the password is changed either way
            }
        }
        return '';
    }

    public static function problem(#[\SensitiveParameter] string $new, #[\SensitiveParameter] string $confirm, string $cpanelUser): string
    {
        $len = mb_strlen($new);
        return match (true) {
            $len < self::MIN_LENGTH => 'Use at least ' . self::MIN_LENGTH . ' characters.',
            $len > self::MAX_LENGTH => 'Use at most ' . self::MAX_LENGTH . ' characters.',
            $new !== $confirm => 'The two passwords do not match.',
            strcasecmp($new, $cpanelUser) === 0 => 'The password cannot be your username.',
            in_array(mb_strtolower($new), self::COMMON, true) || count(array_unique(mb_str_split($new))) < 5 => 'That password is too easy to guess.',
            default => '',
        };
    }
}

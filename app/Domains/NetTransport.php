<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Domains;

/**
 * Real RDAP and WHOIS calls. Hosts come only from the IANA list or whois-servers.php, and every address
 * (including redirects) must be a public one, so a lookup can never be turned against this server's own network.
 */
final class NetTransport implements Transport
{
    public function __construct(private int $timeout = 8) {}

    public function get(string $url): array
    {
        for ($hop = 0; $hop <= 2; $hop++) {
            $host = (string) parse_url($url, PHP_URL_HOST);
            if (parse_url($url, PHP_URL_SCHEME) !== 'https' || $host === '') {
                throw new \RuntimeException('Refused a lookup address that is not https.');
            }
            $ip = $this->publicIp($host);
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => $this->timeout,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_RESOLVE => ["$host:443:$ip"], // connect to the address that was checked
                CURLOPT_HTTPHEADER => ['Accept: application/rdap+json, application/json', 'User-Agent: ResellerBill'],
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            $err = curl_error($ch);
            curl_close($ch);
            if ($body === false) {
                throw new \RuntimeException('No answer from the registry: ' . $err);
            }
            if ($status >= 300 && $status < 400 && $next !== '') {
                $url = $next;
                continue;
            }
            return ['status' => $status, 'body' => substr((string) $body, 0, 2_000_000)];
        }
        throw new \RuntimeException('The registry redirected too many times.');
    }

    public function whois(string $server, string $query): string
    {
        $ip = $this->publicIp($server);
        $sock = @stream_socket_client("tcp://$ip:43", $errno, $errstr, $this->timeout);
        if ($sock === false) {
            throw new \RuntimeException('Could not connect to the WHOIS server on port 43: ' . $errstr);
        }
        stream_set_timeout($sock, $this->timeout);
        fwrite($sock, $query . "\r\n");
        $out = '';
        while (!feof($sock) && strlen($out) < 100_000) {
            $chunk = fread($sock, 8192);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $out .= $chunk;
        }
        fclose($sock);
        return $out;
    }

    private function publicIp(string $host): string
    {
        $ip = gethostbyname($host);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new \RuntimeException("Could not find a public address for $host.");
        }
        return $ip;
    }
}

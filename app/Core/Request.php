<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Core;

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,      // path without the sub-folder prefix, e.g. "/login"
        public readonly array $query,
        public readonly array $post,
        public readonly array $server,
        public readonly string $basePath,  // "" or "/billing"
        private string $rawBody = '',
    ) {}

    public static function fromGlobals(): self
    {
        $uriPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $base = self::detectBasePath((string) ($_SERVER['SCRIPT_NAME'] ?? ''), $uriPath);
        return self::make((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $uriPath, $base, $_GET, $_POST, $_SERVER);
    }

    public static function make(string $method, string $uriPath, string $base, array $query = [], array $post = [], array $server = [], string $rawBody = ''): self
    {
        $path = substr($uriPath, strlen($base));
        $path = '/' . trim($path, '/');
        return new self(strtoupper($method), $path, $query, $post, $server, $base, $rawBody);
    }

    /**
     * Works in a sub-folder (/billing) whether or not the root .htaccess rewrote into /public.
     * The installer lives in /install, so that suffix is ignored.
     */
    public static function detectBasePath(string $scriptName, string $requestPath): string
    {
        $dir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
        $dir = (string) preg_replace('#/install$#', '', $dir);
        $starts = static fn(string $p): bool => $p !== '' && ($requestPath === $p || str_starts_with($requestPath, $p . '/'));
        if ($starts($dir)) {
            return $dir;
        }
        if (str_ends_with($dir, '/public')) {
            $outer = substr($dir, 0, -7);
            if ($starts($outer)) {
                return $outer;
            }
        }
        return '';
    }

    public function input(string $key, string $default = ''): string
    {
        $v = $this->post[$key] ?? $this->query[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '');
    }

    public function isHttps(): bool
    {
        return ($this->server['HTTPS'] ?? '') !== '' && $this->server['HTTPS'] !== 'off'
            || ($this->server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    /** Raw body, needed later to verify webhook signatures. */
    public function rawBody(): string
    {
        return $this->rawBody !== '' ? $this->rawBody : (string) file_get_contents('php://input');
    }

    public function url(string $path = ''): string
    {
        return $this->basePath . '/' . ltrim($path, '/');
    }
}

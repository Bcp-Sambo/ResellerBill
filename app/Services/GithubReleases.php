<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

/**
 * Reads the newest release of one public GitHub repository.
 * It sends nothing about the installation: only an ordinary web request with a generic client name.
 */
final class GithubReleases implements ReleaseSource
{
    public function __construct(private string $repo, private int $timeout = 8) {}

    public function latest(): array
    {
        [$status, $body] = $this->fetch("https://api.github.com/repos/{$this->repo}/releases/latest", $this->timeout);
        if ($status === 404) {
            throw new UpdateException('No release has been published yet.');
        }
        if ($status !== 200) {
            throw new UpdateException("GitHub answered with status $status. Please try again later.");
        }
        $json = json_decode($body, true);
        if (!is_array($json)) {
            throw new UpdateException('GitHub sent an answer this app could not read.');
        }
        return self::parse($json, $this->repo);
    }

    /**
     * Picks the update files out of GitHub's answer. Only files hosted in this repository's own releases are accepted.
     * @return array{version:string, notes:string, zip_url:string, sig_url:string, page_url:string}
     */
    public static function parse(array $json, string $repo): array
    {
        if (!empty($json['draft']) || !empty($json['prerelease'])) {
            throw new UpdateException('The newest release is not final yet.');
        }
        $version = ltrim((string) ($json['tag_name'] ?? ''), 'vV');
        $prefix = "https://github.com/$repo/releases/download/";
        $zip = '';
        $sig = '';
        foreach ((array) ($json['assets'] ?? []) as $asset) {
            $name = (string) ($asset['name'] ?? '');
            $url = (string) ($asset['browser_download_url'] ?? '');
            if (!str_starts_with($url, $prefix)) {
                continue;
            }
            if ($name === "resellerbill-$version.zip") {
                $zip = $url;
            } elseif ($name === "resellerbill-$version.zip.sig") {
                $sig = $url;
            }
        }
        $page = (string) ($json['html_url'] ?? '');
        return [
            'version' => $version,
            'notes' => (string) ($json['body'] ?? ''),
            'zip_url' => ($zip !== '' && $sig !== '') ? $zip : '',
            'sig_url' => ($zip !== '' && $sig !== '') ? $sig : '',
            'page_url' => str_starts_with($page, "https://github.com/$repo/") ? $page : "https://github.com/$repo/releases",
        ];
    }

    public function download(string $url, string $dest, int $maxBytes): void
    {
        if (!str_starts_with($url, "https://github.com/{$this->repo}/releases/download/")) {
            throw new UpdateException('Refusing to download from an address outside the official releases.');
        }
        $fh = @fopen($dest, 'wb');
        if ($fh === false) {
            throw new UpdateException('Could not write the download to the storage folder.');
        }
        $written = 0;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['User-Agent: ResellerBill-Updater'],
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use ($fh, &$written, $maxBytes): int {
                $written += strlen($chunk);
                if ($written > $maxBytes) {
                    return 0; // makes curl stop with an error
                }
                return (int) fwrite($fh, $chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        fclose($fh);
        if ($written > $maxBytes) {
            @unlink($dest);
            throw new UpdateException('The update file is larger than expected, so it was refused.');
        }
        if ($ok === false || $status !== 200) {
            @unlink($dest);
            throw new UpdateException($ok === false ? "Could not download the update: $error" : "The download failed (status $status).");
        }
    }

    /** @return array{0:int,1:string} */
    private function fetch(string $url, int $timeout): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json', 'User-Agent: ResellerBill-Updater'],
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $out = curl_exec($ch);
        if ($out === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new UpdateException("Could not reach GitHub to look for updates: $err");
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$status, (string) $out];
    }
}

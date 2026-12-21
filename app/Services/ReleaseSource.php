<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace ResellerBill\Services;

/** Where new versions come from. GitHub in production, a local folder in tests. */
interface ReleaseSource
{
    /**
     * The newest published release.
     * @return array{version:string, notes:string, zip_url:string, sig_url:string, page_url:string}
     *         zip_url / sig_url are '' when the release has no signed update file.
     * @throws UpdateException when the source cannot be reached
     */
    public function latest(): array;

    /** Saves the file at $url to $dest. Must stop and throw if it grows past $maxBytes. */
    public function download(string $url, string $dest, int $maxBytes): void;
}

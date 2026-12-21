# Contributing to ResellerBill

Thank you for helping. ResellerBill is licensed AGPL-3.0-or-later.

## Ground rules

- Vanilla PHP 8.1+, no framework, no Composer, no new dependencies without a discussion first.
- MySQL through PDO with prepared statements only. Money is always an integer number of kobo, never a float.
- Keep files small and code plain. One responsibility per class.
- Never log or print WHM tokens, gateway keys or session URLs.
- Do not add features that are not on the roadmap without opening an issue first.

## Running the tests

You need PHP 8.1+ and a MySQL server that a throwaway database can be created on. Then:

    php tests/run.php

It prints one summary line. It never calls the real internet. All tests must pass before a pull request.

## Sign your work (DCO)

Every commit must carry a `Signed-off-by` line, which certifies the Developer Certificate of Origin 1.1 (https://developercertificate.org/):

    git commit -s -m "Your message"

By signing off you state that you wrote the change or have the right to submit it under this project's license.

## Making a release (maintainer)

Installs only accept an update that is signed with the maintainer's key. The public half is in `app/Services/Updater.php` (`PUBLIC_KEY`); the secret half lives outside the project and is never committed, uploaded or shared.

One time: `php tools/keygen.php` (prints the public key to paste into `Updater::PUBLIC_KEY`, and saves the secret key in your home folder under `.resellerbill/`). Back that file up privately. If it is lost, installs can no longer trust new releases and everyone must upload a release that carries a new key by hand.

Each release:

    # 1. bump VERSION and CHANGELOG.md, commit, push
    php -d extension=zip tools/build.php            # makes resellerbill-X.Y.Z.zip
    php tools/sign.php resellerbill-X.Y.Z.zip       # makes resellerbill-X.Y.Z.zip.sig
    gh release create vX.Y.Z resellerbill-X.Y.Z.zip resellerbill-X.Y.Z.zip.sig --title "ResellerBill X.Y.Z" --notes-file notes.md

Both files must be attached with exactly those names. The release notes are shown to admins on the Updates page, so write them for the business owner. A release without the `.sig` file is shown but must be installed by hand.

A new file placed directly in the project root (not inside a folder) is only installed by an updater that already lists it. If you add one, say so in the release notes.

## Pull requests

Describe what changed and why, and say how you tested it. Add a test for every bug you fix.

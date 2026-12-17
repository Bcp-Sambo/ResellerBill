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

## Pull requests

Describe what changed and why, and say how you tested it. Add a test for every bug you fix.

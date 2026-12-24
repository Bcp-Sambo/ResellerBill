<p align="center"><img src="docs/brand/readme-banner.jpg" alt="ResellerBill: billing for hosting resellers. Simple. Open source." width="100%"></p>

# ResellerBill

A small, free billing and automation system for web-hosting resellers who run WHM/cPanel and sell in Naira.

Customers order and pay online (Paystack). The account is created on WHM automatically. Renewals are invoiced, reminded, and overdue accounts are suspended and restored without you touching anything.

- Plain PHP 8.1+ and MySQL. No framework, no Composer. Upload a zip, open `/install`.
- Money is stored as whole kobo, never decimals. Currency is NGN only.
- Licensed AGPL-3.0-or-later.

## Screenshots

| Admin dashboard | Invoices and the New invoice popup |
|---|---|
| ![Admin dashboard](docs/screenshots/admin-dashboard.png) | ![New invoice popup](docs/screenshots/admin-new-invoice.png) |

| Catalog: packages and add-on services | Customer portal |
|---|---|
| ![Catalog](docs/screenshots/admin-catalog.png) | ![Customer portal](docs/screenshots/portal-dashboard.png) |

| Order page | Import from WHM |
|---|---|
| ![Order page](docs/screenshots/portal-order.png) | ![Import](docs/screenshots/admin-import.png) |

| Phone menu | Phone: new invoice | Phone: customer portal |
|---|---|---|
| ![Phone menu](docs/screenshots/mobile-menu.png) | ![Phone new invoice](docs/screenshots/mobile-new-invoice.png) | ![Phone portal](docs/screenshots/mobile-portal.png) |

More: [clients](docs/screenshots/admin-clients.png), [client page](docs/screenshots/admin-client.png), [services](docs/screenshots/admin-services.png), [service page](docs/screenshots/admin-service.png), [invoice](docs/screenshots/admin-invoice.png), [add-on services](docs/screenshots/admin-addons.png), [settings](docs/screenshots/admin-settings.png), [dark mode admin](docs/screenshots/admin-dashboard-dark.png), [dark mode portal](docs/screenshots/portal-dashboard-dark.png), [customer invoices](docs/screenshots/portal-invoices.png), [customer account](docs/screenshots/portal-account.png), [customer login](docs/screenshots/portal-login.png), [admin login](docs/screenshots/admin-login.png).

The screenshots use made-up demo data.

## What you need

- A cPanel hosting account (or any Apache host) with **PHP 8.1 or newer** and these PHP extensions: `pdo_mysql`, `curl`, `openssl`, `mbstring`, `json`. In cPanel: *Select PHP Version*.
- An empty **MySQL database and user** (cPanel > *MySQL Databases*).
- A **WHM API token** from the server where your customers' hosting lives (WHM > *Manage API Tokens*). Give it only what it needs: list accounts and packages, create accounts, suspend/unsuspend, create user sessions.
- A **Paystack secret key** if you want online payments (optional at install time).
- HTTPS on the domain you install to.

## Install (about 10 minutes)

1. Download `resellerbill-1.0.0.zip`.
2. In cPanel open **File Manager**, go to the folder for your billing site (for example `public_html/billing`, or the document root of a subdomain like `billing.yourdomain.com`), click **Upload** and upload the zip, then right-click it and choose **Extract**.
   The zip contains one folder called `resellerbill`. Move its contents up into your billing folder, so that `index`-level files like `.htaccess` and the `public`, `app` and `storage` folders sit directly in it.
3. Open `https://billing.yourdomain.com/install/` in your browser.

   ![Requirements check](docs/images/1-requirements.png)

   Every line must be green. Each red line tells you what to change in cPanel.
4. **Database:** type the host (usually `localhost`), the database name, user and password. Press *Test and continue*.

   ![Database step](docs/images/2-database.png)
5. **Admin account:** your name, email and a password of 10 or more characters.
6. **Your site:** your company name and the address of the billing site.
7. **WHM:** host, username and API token. The installer tests them live and explains any failure in plain words. You can skip this and add it later in Settings.
8. **Cron:** copy the cron line it shows you (next section).
9. **Finish.** The installer writes `config.php`, locks itself, and will refuse to run again.

## Set up the cron job (important)

In cPanel open **Cron Jobs**, choose *Once Per Five Minutes*, and paste the command shown on the installer's Cron step. It looks like this (your real secret is shown in Settings):

    */5 * * * * curl -fsS "https://billing.yourdomain.com/cron.php?key=YOUR_SECRET" >/dev/null

Why: invoices, reminders, suspensions and retries all run from this job. If you forget it, ResellerBill still runs the scheduler whenever someone visits (a fallback), and the dashboard shows a red **"Scheduler has not run for …"** warning with a *Run now* button.

## First hour after installing

1. **Settings:** check company details, grace days (how long after the due date before suspension), reminder days (for example `15,7,3,1`), bank details, and the Paystack key.
2. **Import from WHM:** step 1 pulls your hosting packages. Set a monthly and yearly price for each and tick which ones customers may order. Step 2 imports existing accounts, each needing a customer email. Import only reads from WHM; it never changes anything there.
3. **Catalog:** open *Catalog* to rename packages, edit what they include, add a package by hand, and add **add-on services** (managed hosting, setup fees, anything you sell next to hosting), one-time or recurring.
4. **Paystack:** in your Paystack dashboard set the webhook URL shown in Settings. Use a test key first and place a test order at `/order`.
5. Open `/login` in a private window, enter a customer's email, and follow the link to see what they see.

   ![Customer login](docs/images/4-customer-login.png)
   ![Order page](docs/images/5-order.png)

## Daily use

- **Dashboard:** recurring revenue, active services, overdue invoices, setup failures, a 12-month revenue chart and a service status chart. If an order was paid but WHM refused to create the account, it appears under *Recent orders* with the reason and a **Retry setup** button.
- **Invoices:** filter, mark paid (for bank transfers), remind. **New invoice** opens a popup: choose a client and due date, then add as many line items as you need. A line can be filled from a package or an add-on service.

- **Catalog:** hosting packages and add-on services. Changing a package price affects new orders; tick *move accounts on the standard price* to change existing customers from their next renewal invoice. A customer with a special price keeps it. A single customer's price and add-ons are edited on their service page.
- **Services:** suspend or unsuspend by hand, and switch auto-suspend off for a customer you trust. A hand suspension is never undone automatically.
- **Clients:** search, add a client by hand, open one to see their services, invoices and orders; edit their details.
- **Services:** search by domain, cPanel username or client; **Add a service** records an account that already exists on WHM for a client. To receive money for an invoice, open it: copy the payment link for the customer, or record a bank transfer, cash or POS payment.

### Customer accounts

A customer logs in with an emailed link. Following the link proves the email is theirs; after that they can set a password in *Account* and log in with email and password. A password only works once the email is verified. Customers can also register at `/register`, and an emailed invoice has a pay link that needs no login (it works for that one invoice only).

## Domains

Admin, Domains shows when each client domain expires, using the public registry (RDAP, or WHOIS on port 43). Some registries are slow or unreachable at times; a failed check keeps the last known date and is tried again. Set renewal prices per extension, mark who manages each domain, and use Mark renewed after you renew at your registrar.

Customers can set their cPanel password from their service page. This needs your reseller login to be allowed to change passwords (WHM `passwd`): check it on a throwaway account first.

## Security notes

- `config.php` holds the database login and the key that encrypts your WHM token and gateway secrets. It is never in the zip and is blocked from the web. Back it up privately.
- Keep the PHP version and cPanel up to date, and use a long, unique admin password.
- Webhooks are accepted only with a valid Paystack signature and can be replayed safely.
- Report security problems privately to the maintainer instead of opening a public issue.

## Updating

**From version 1.1.0 on, update from the admin area.** Open **Admin → Settings → Updates** (a banner also appears when a new version is out). ResellerBill checks GitHub twice a day, shows what is new, and installs it when you click **Update** and confirm your password.

What it does, in order: downloads the release, checks its **digital signature** (an update that was altered or not signed by the publisher is refused), keeps a copy of your current files in `storage/backups`, swaps the files with the site paused for a few seconds, and restores the old files by itself if anything fails. Database changes apply on the next request. Your data, settings, uploads and `config.php` are never touched. An `.htaccess` you already have is kept as it is, because cPanel adds its own lines to it.

It needs the PHP `zip`, `sodium` and `curl` extensions (the Updates page tells you if one is missing) and folders the web server may write to. If your host does not allow that, update by hand instead: upload the new zip over the old files (do **not** delete `config.php`). Database changes apply automatically on the next request.

Versions 1.0.0 and 1.0.1 do not have the updater, so move from those to 1.1.0 by uploading the zip once. After that it is one click.

## Not in 1.0

Flutterwave, support tickets (planned), domain registration or renewal at a registrar (ResellerBill tracks and bills domains; you renew them at your registrar) and partial payments.

## Development

    php tests/run.php        # needs PHP 8.1+ and a local MySQL for a throwaway test database
    php tools/build.php      # builds resellerbill-<version>.zip from tracked files

See `CONTRIBUTING.md`. Built by Kabiru Sambo, Lagos.

# Changelog

## 1.3.0

- Change: a domain you manage is billed on the same invoice as its hosting, whichever comes due first.
- New: add more domains to a hosting account, or move one, from the account page.
- New: change an account’s next due date, and cancel an unpaid invoice.
- Domain lines and domain reminder emails now show the period the renewal covers.

## 1.2.0

- New: Domains. Every hosting account's domain is tracked, with its expiry date from the public registry. Check up to 100 domains at once, export to CSV.
- New: expiry reminders at 60, 30, 14 and 7 days and on the day, to you and the client (the client emails can be switched off in Settings).
- New: renewal prices per extension or per domain. Domains you manage are added to the hosting renewal invoice, or invoiced on their own 60 days before expiry.
- New: a service page for customers with nameservers, domain details and a way to set their cPanel password.
- New settings: nameservers and server IP (a package can have its own).

## 1.1.1

- New: "Test cron job" button in Settings. It tells you whether the cPanel cron job is really running (visits to the site and the Run now button do not count, so a missing cron job cannot hide).

## 1.1.0

- New: update from the admin area (Settings → Updates). It checks GitHub twice a day, shows the release notes, and installs a new version after you confirm your password. Every update is verified against the publisher's digital signature, backed up first, swapped in with the site paused for a few seconds, and rolled back automatically if anything fails. Data, settings, uploads, `config.php` and any existing `.htaccess` are never touched.
- New: a banner in the admin area when a newer version is available.
- Release tooling: `tools/keygen.php` (one time) and `tools/sign.php` sign each release zip. Upload the `.zip` and its `.zip.sig` to the GitHub release.
- Moving from 1.0.x to 1.1.0 is one manual upload; every update after that is automatic.

## 1.0.1

- Fix: the home address (for example https://billing.example.com/) showed "page not found" after installing. It now sends visitors to the customer portal, which asks them to log in.

## 1.0.0

First release.

- Installer wizard for cPanel (requirements, database, admin account, address, WHM with live test, cron, lock).
- Admin: login with rate limiting, settings, import of packages and accounts from WHM (read-only), invoices, orders, services, clients, dashboard with charts.
- Customer portal: email login link (single use, 15 minutes), services, invoices, one-click cPanel login.
- Invoicing in integer kobo (NGN), automatic renewal invoices, reminders (default 7, 3, 1 days; any list up to 60 days), overdue notice, auto-suspend after a grace period, auto-unsuspend on payment.
- Paystack payments with signed, replay-safe webhooks; automatic account creation on WHM after payment, with retry and adopt-existing-account.
- Invoice PDF carries the company logo (needs the PHP GD extension, otherwise the company name is printed).
- Packages: edit the name customers see and a free-text feature list (Admin > Packages); long names no longer push the radio button out of the card.
- Invoice, reminder and overdue emails show the customer's billing address (HTML and plain text).
- Import: yearly package price fills in as 12 x monthly (overridable); each account row has its own billing cycle and next due date, suggested from its WHM start date, plus a bulk-apply helper.
- Catalog (Admin > Catalog): add hosting packages by hand, change monthly and yearly prices, and choose whether a price change also moves existing customers on the standard price (customers on a special price are left alone). Every price change is recorded in the audit log.
- Add-on services such as managed hosting or website setup, one-time or recurring. Customers tick them on the order page; a recurring add-on is added to every renewal invoice of that service, a one-time one only to the first invoice. Admin can add or remove them on an existing service and give one customer a different price.
- Invoices page: the table uses the full width, and "New invoice" opens a popup that starts with one line and an "Add line item" button. Lines can come from packages or add-on services.
- Customers can set a password (only after their email is verified by a link), register themselves, and manage details on an Account page. Signed pay links let a customer pay one invoice without logging in; "Pay all unpaid" settles several at once.
- Optional late fee (a percentage, applied once to an overdue renewal or manual invoice, waived if the customer paid the earlier amount in time); default invoice footer; a setup-failed email to the admin.
- Official ResellerBill logo, white logo for dark mode and favicon are the defaults until you upload your own.
- Admin can add clients and add services by hand (a hosting account that already exists on WHM, checked there when WHM is connected), and search services by domain, username or client.
- Search-as-you-type pickers for clients, packages and add-on services (on the invoice popup, add-service and service pages).
- Record a payment on any unpaid or draft invoice (bank transfer, cash, POS, other, with a note), and a copy-able payment link on the invoice page.
- Optional VAT: leave the rate empty for none, or choose whether prices already include VAT or VAT is added on top. VAT on top is stored per invoice and shown on the order page, invoice, PDF and emails.
- A proper phone menu (hamburger) for the admin area and the customer portal.
- Scheduler with a real cron job plus a lazy-cron fallback and a visible "last ran" indicator.
- Invoice lines show the hosting period they pay for; VAT shown as an included amount; first invoice email and receipts carry a PDF copy (needs SMTP).
- Order form collects phone, billing address and a terms checkbox (recorded with the order); shown on invoices and the client page.
- Logo, dark-mode logo, favicon, company details, terms and conditions page, email previews, floating menu.
- WHM check that reports differences and never changes anything on its own.

Not in 1.0: Flutterwave, support tickets (planned for 1.1), domain registration, partial payments.

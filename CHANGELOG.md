# Changelog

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
- Scheduler with a real cron job plus a lazy-cron fallback and a visible "last ran" indicator.
- Invoice lines show the hosting period they pay for; VAT shown as an included amount; first invoice email and receipts carry a PDF copy (needs SMTP).
- Order form collects phone, billing address and a terms checkbox (recorded with the order); shown on invoices and the client page.
- Logo, dark-mode logo, favicon, company details, terms and conditions page, email previews, floating menu.
- WHM check that reports differences and never changes anything on its own.

Not in 1.0: Flutterwave, support tickets (planned for 1.1), domains and add-ons.

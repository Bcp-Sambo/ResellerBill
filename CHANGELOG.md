# Changelog

## 1.0.0

First release.

- Installer wizard for cPanel (requirements, database, admin account, address, WHM with live test, cron, lock).
- Admin: login with rate limiting, settings, import of packages and accounts from WHM (read-only), invoices, orders, services, clients, dashboard with charts.
- Customer portal: email login link (single use, 15 minutes), services, invoices, one-click cPanel login.
- Invoicing in integer kobo (NGN), automatic renewal invoices, reminders (default 7, 3, 1 days; any list up to 60 days), overdue notice, auto-suspend after a grace period, auto-unsuspend on payment.
- Paystack payments with signed, replay-safe webhooks; automatic account creation on WHM after payment, with retry and adopt-existing-account.
- Scheduler with a real cron job plus a lazy-cron fallback and a visible "last ran" indicator.
- WHM check that reports differences and never changes anything on its own.

Not in 1.0: Flutterwave, support tickets (planned for 1.1), domains and add-ons.

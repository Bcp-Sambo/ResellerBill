-- A late fee added once to an overdue invoice (0 = none). Kept so it can be removed if the customer paid before it was added.
ALTER TABLE invoices
    ADD COLUMN late_fee_kobo BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER total_kobo;

-- Optional VAT added on top of prices (Settings > VAT: "added on top"). Stored per invoice so old invoices never change.
ALTER TABLE invoices ADD COLUMN vat_kobo BIGINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE invoices ADD COLUMN vat_percent VARCHAR(6) NULL;

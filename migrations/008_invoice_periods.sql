-- The hosting period an invoice line pays for (for example 15 Apr 2027 to 14 Apr 2028).
ALTER TABLE invoice_items
    ADD COLUMN period_start DATE NULL AFTER unit_kobo,
    ADD COLUMN period_end DATE NULL AFTER period_start;

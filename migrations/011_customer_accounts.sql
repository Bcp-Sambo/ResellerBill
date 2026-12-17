-- Customer passwords (optional) and the proof that the customer owns their email address.
ALTER TABLE clients
    ADD COLUMN password_hash VARCHAR(255) NULL AFTER email,
    ADD COLUMN email_verified_at DATETIME NULL AFTER password_hash;

-- One checkout can pay several invoices at once ("Pay all unpaid"). The attempt's own invoice_id is the first of them.
CREATE TABLE IF NOT EXISTS payment_attempt_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    attempt_id BIGINT UNSIGNED NOT NULL,
    invoice_id BIGINT UNSIGNED NOT NULL,
    amount_kobo BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attempt_item (attempt_id, invoice_id),
    CONSTRAINT fk_item_attempt FOREIGN KEY (attempt_id) REFERENCES payment_attempts (id),
    CONSTRAINT fk_item_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

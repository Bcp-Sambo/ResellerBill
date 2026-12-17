-- M7: reminder steps (one row per invoice and step, so each step is sent once) and why a service is suspended.
CREATE TABLE IF NOT EXISTS invoice_reminders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    days_before INT UNSIGNED NOT NULL,
    emailed TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_reminder_step (invoice_id, days_before),
    CONSTRAINT fk_reminder_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 'overdue' = suspended automatically for non-payment (and restored automatically on payment);
-- 'manual' = suspended by an admin (never restored automatically); NULL = unknown, for example imported.
ALTER TABLE services ADD COLUMN suspend_reason VARCHAR(20) NULL AFTER suspended_at;

-- M6: orders, payment attempts and the webhook idempotency guard.
CREATE TABLE IF NOT EXISTS orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    client_id BIGINT UNSIGNED NOT NULL,
    package_id BIGINT UNSIGNED NOT NULL,
    domain VARCHAR(253) NOT NULL,
    cycle VARCHAR(10) NOT NULL DEFAULT 'monthly',
    amount_kobo BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending_payment',
    invoice_id BIGINT UNSIGNED NULL,
    service_id BIGINT UNSIGNED NULL,
    provision_attempts INT UNSIGNED NOT NULL DEFAULT 0,
    next_retry_at DATETIME NULL,
    last_error VARCHAR(500) NULL,
    notes VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_orders_client (client_id),
    KEY idx_orders_status (status, next_retry_at),
    CONSTRAINT fk_orders_client FOREIGN KEY (client_id) REFERENCES clients (id),
    CONSTRAINT fk_orders_package FOREIGN KEY (package_id) REFERENCES packages (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per checkout we start. Lets us tie a gateway reference back to an invoice and the amount we asked for.
CREATE TABLE IF NOT EXISTS payment_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    invoice_id BIGINT UNSIGNED NOT NULL,
    gateway VARCHAR(20) NOT NULL,
    reference VARCHAR(100) NOT NULL,
    amount_kobo BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attempt_reference (reference),
    KEY idx_attempt_invoice (invoice_id),
    CONSTRAINT fk_attempt_invoice FOREIGN KEY (invoice_id) REFERENCES invoices (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    gateway VARCHAR(20) NOT NULL,
    reference VARCHAR(100) NOT NULL,
    event VARCHAR(60) NOT NULL DEFAULT '',
    payload MEDIUMTEXT NULL,
    processed_at DATETIME NULL,
    result VARCHAR(40) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_webhook_gateway_reference (gateway, reference)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

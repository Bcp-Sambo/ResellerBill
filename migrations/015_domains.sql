-- Client domains: expiry tracking, renewal prices, reminders, and per-package nameservers.
CREATE TABLE IF NOT EXISTS domains (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    domain VARCHAR(253) NOT NULL,
    client_id BIGINT UNSIGNED NULL,
    service_id BIGINT UNSIGNED NULL,
    registrar VARCHAR(120) NULL,
    expires_at DATE NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'unknown',      -- active, expired, unregistered, unknown
    source VARCHAR(20) NOT NULL DEFAULT 'manual',       -- import, manual, lookup
    managed_by VARCHAR(10) NOT NULL DEFAULT 'reseller', -- reseller, client
    renewal_price_kobo BIGINT UNSIGNED NULL,            -- NULL = use the extension price
    last_checked_at DATETIME NULL,
    last_error VARCHAR(255) NULL,
    check_fail_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    renewal_invoice_id BIGINT UNSIGNED NULL,
    billed_for_expiry DATE NULL,                        -- the expiry date the last invoice line was for
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_domain (domain),
    KEY ix_expires (expires_at),
    KEY ix_checked (last_checked_at),
    KEY ix_domain_service (service_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS domain_reminders (
    domain_id BIGINT UNSIGNED NOT NULL,
    expires_on DATE NOT NULL,
    days_before SMALLINT NOT NULL,
    sent_at DATETIME NOT NULL,
    PRIMARY KEY (domain_id, expires_on, days_before)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS domain_prices (
    tld VARCHAR(63) NOT NULL PRIMARY KEY,
    renewal_price_kobo BIGINT UNSIGNED NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS domain_lookups (
    domain VARCHAR(253) NOT NULL PRIMARY KEY,
    status VARCHAR(20) NOT NULL,
    expires_at DATE NULL,
    registrar VARCHAR(120) NULL,
    error VARCHAR(255) NULL,
    checked_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE packages
    ADD COLUMN ns1 VARCHAR(190) NOT NULL DEFAULT '',
    ADD COLUMN ns2 VARCHAR(190) NOT NULL DEFAULT '',
    ADD COLUMN server_ip VARCHAR(45) NOT NULL DEFAULT '';

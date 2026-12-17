-- Clients, hosting packages and the services (hosting accounts) that belong to clients.
-- Money is stored as integer kobo. NULL limits on a package mean "unlimited".

CREATE TABLE IF NOT EXISTS clients (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(40) NOT NULL DEFAULT '',
    company VARCHAR(150) NOT NULL DEFAULT '',
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_clients_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS packages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    whm_plan VARCHAR(100) NOT NULL,
    name VARCHAR(150) NOT NULL,
    disk_mb INT UNSIGNED NULL,
    bandwidth_mb INT UNSIGNED NULL,
    email_accounts INT UNSIGNED NULL,
    domains INT UNSIGNED NULL,
    price_monthly_kobo BIGINT UNSIGNED NULL,
    price_yearly_kobo BIGINT UNSIGNED NULL,
    orderable TINYINT(1) NOT NULL DEFAULT 0,
    sort INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_packages_plan (whm_plan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    client_id BIGINT UNSIGNED NOT NULL,
    package_id BIGINT UNSIGNED NOT NULL,
    domain VARCHAR(253) NOT NULL,
    cpanel_user VARCHAR(32) NOT NULL,
    cycle VARCHAR(10) NOT NULL DEFAULT 'monthly',
    price_kobo BIGINT UNSIGNED NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL DEFAULT 'NGN',
    status VARCHAR(30) NOT NULL DEFAULT 'pending',
    next_due_date DATE NULL,
    suspended_at DATETIME NULL,
    source VARCHAR(20) NOT NULL DEFAULT 'manual',
    server_ip VARCHAR(45) NULL,
    auto_suspend TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_services_cpanel_user (cpanel_user),
    KEY idx_services_client (client_id),
    KEY idx_services_due (status, next_due_date),
    CONSTRAINT fk_services_client FOREIGN KEY (client_id) REFERENCES clients (id),
    CONSTRAINT fk_services_package FOREIGN KEY (package_id) REFERENCES packages (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

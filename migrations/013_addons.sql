-- Add-on services the owner sells next to hosting packages (for example "Managed hosting"): one-time or recurring.
CREATE TABLE IF NOT EXISTS addons (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(255) NOT NULL DEFAULT '',
    billing VARCHAR(10) NOT NULL DEFAULT 'recurring',      -- 'recurring' (renews with the hosting) or 'one_time'
    price_once_kobo BIGINT UNSIGNED NULL,                   -- one-time price
    price_monthly_kobo BIGINT UNSIGNED NULL,                -- recurring price on a monthly service
    price_yearly_kobo BIGINT UNSIGNED NULL,                 -- recurring price on a yearly service
    active TINYINT(1) NOT NULL DEFAULT 1,                   -- offered on the order page
    sort INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Extras chosen on an order, with the price at that moment.
CREATE TABLE IF NOT EXISTS order_addons (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    addon_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    billing VARCHAR(10) NOT NULL,
    price_kobo BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY uq_order_addon (order_id, addon_id),
    CONSTRAINT fk_oa_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_oa_addon FOREIGN KEY (addon_id) REFERENCES addons (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Recurring add-ons on a hosting service. Each renewal invoice gets one line per row, at this price.
CREATE TABLE IF NOT EXISTS service_addons (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    service_id BIGINT UNSIGNED NOT NULL,
    addon_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    price_kobo BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_service_addon (service_id, addon_id),
    CONSTRAINT fk_sa_service FOREIGN KEY (service_id) REFERENCES services (id) ON DELETE CASCADE,
    CONSTRAINT fk_sa_addon FOREIGN KEY (addon_id) REFERENCES addons (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

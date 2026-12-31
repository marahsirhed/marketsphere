-- Additive only. Run against the selected Lab or Full database once.
-- Existing stores, customers, products, accounts and orders are not modified.
CREATE TABLE IF NOT EXISTS app_admin_accounts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

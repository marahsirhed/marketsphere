CREATE TABLE IF NOT EXISTS app_accounts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    store_id INT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('shopper', 'merchant') NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_account (store_id, email, role),
    UNIQUE KEY uq_customer (customer_id),

    FOREIGN KEY (store_id) REFERENCES stores(id),
    FOREIGN KEY (customer_id) REFERENCES customers(id),

    CHECK (
        (role = 'shopper' AND customer_id IS NOT NULL)
        OR
        (role = 'merchant' AND customer_id IS NULL)
    )
) ENGINE=InnoDB;

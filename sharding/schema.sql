CREATE TABLE tenants (
    id INT UNSIGNED PRIMARY KEY,
    name VARCHAR(120) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE stores (
    id INT UNSIGNED PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    currency CHAR(3) NOT NULL,

    UNIQUE KEY uq_tenant_store (tenant_id, id),

    FOREIGN KEY (tenant_id)
        REFERENCES tenants(id)
) ENGINE=InnoDB;

CREATE TABLE orders (
    id BIGINT UNSIGNED PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    store_id INT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL,
    currency CHAR(3) NOT NULL,
    total DECIMAL(12,2) NOT NULL,
    created_at DATETIME NOT NULL,

    INDEX idx_tenant_created (tenant_id, created_at),

    FOREIGN KEY (tenant_id, store_id)
        REFERENCES stores(tenant_id, id)
) ENGINE=InnoDB;

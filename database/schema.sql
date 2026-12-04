CREATE TABLE IF NOT EXISTS inventory_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    category ENUM('Seed', 'Fertilizer', 'Pesticide', 'Equipment') NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 0,
    unit VARCHAR(24) NOT NULL,
    reorder_level INT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_inventory_category_name (category, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE inventory_items
    ADD COLUMN IF NOT EXISTS is_active TINYINT(1) NOT NULL DEFAULT 1;

CREATE TABLE IF NOT EXISTS inventory_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    item_name VARCHAR(120) NOT NULL,
    item_category ENUM('Seed', 'Fertilizer', 'Pesticide', 'Equipment') NOT NULL,
    item_unit VARCHAR(24) NOT NULL,
    transaction_type ENUM('stock_in', 'stock_out') NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    before_quantity INT UNSIGNED NOT NULL,
    after_quantity INT UNSIGNED NOT NULL,
    reason VARCHAR(255) NOT NULL DEFAULT '',
    created_by VARCHAR(80) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_transactions_created_at (created_at),
    KEY idx_transactions_item_created (item_id, created_at),
    CONSTRAINT fk_transactions_item FOREIGN KEY (item_id)
        REFERENCES inventory_items (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO inventory_items (name, category, quantity, unit, reorder_level) VALUES
    ('Maize seed - hybrid', 'Seed', 42, 'kg', 20),
    ('NPK 17-17-17', 'Fertilizer', 8, 'bags', 12),
    ('Knapsack sprayer', 'Equipment', 5, 'units', 2)
ON DUPLICATE KEY UPDATE name = VALUES(name);

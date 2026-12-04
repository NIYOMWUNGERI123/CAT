CREATE TABLE IF NOT EXISTS inventory_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    category ENUM('Seed', 'Fertilizer', 'Pesticide', 'Equipment') NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 0,
    unit VARCHAR(24) NOT NULL,
    reorder_level INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_inventory_category_name (category, name),
    INDEX idx_inventory_category_name (category, name),
    INDEX idx_inventory_reorder (quantity, reorder_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO inventory_items (name, category, quantity, unit, reorder_level) VALUES
    ('Maize seed - hybrid', 'Seed', 42, 'kg', 20),
    ('NPK 17-17-17', 'Fertilizer', 8, 'bags', 12),
    ('Knapsack sprayer', 'Equipment', 5, 'units', 2)
ON DUPLICATE KEY UPDATE name = VALUES(name);

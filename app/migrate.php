<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/bootstrap.php';

$pdo = database();
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        version VARCHAR(32) NOT NULL PRIMARY KEY,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
);
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS categories (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(80) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_categories_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS suppliers (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(120) NOT NULL,
        contact_name VARCHAR(120) NOT NULL DEFAULT \'\',
        email VARCHAR(190) NOT NULL DEFAULT \'\',
        phone VARCHAR(40) NOT NULL DEFAULT \'\',
        address VARCHAR(255) NOT NULL DEFAULT \'\',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_suppliers_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS users (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        username VARCHAR(80) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        role ENUM(\'admin\', \'trainer\') NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_users_username (username)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$columnExists = static function (string $table, string $column) use ($pdo): bool {
    $query = $pdo->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
    );
    $query->execute(['table' => $table, 'column' => $column]);
    return $query->fetchColumn() !== false;
};

$addColumn = static function (string $table, string $column, string $definition) use ($columnExists, $pdo): void {
    if (!$columnExists($table, $column)) {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }
};

$addColumn('inventory_items', 'sku', 'VARCHAR(64) NULL');
$addColumn('inventory_items', 'description', 'TEXT NULL');
$addColumn('inventory_items', 'purchase_price', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00');
$addColumn('inventory_items', 'selling_price', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00');
$addColumn('inventory_items', 'supplier_id', 'BIGINT UNSIGNED NULL');
$addColumn('inventory_items', 'expiry_date', 'DATE NULL');
$addColumn('inventory_items', 'created_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');

$pdo->exec("INSERT IGNORE INTO categories (name) VALUES ('Seed'), ('Fertilizer'), ('Pesticide'), ('Equipment')");
$pdo->exec(
    'INSERT IGNORE INTO categories (name)
     SELECT DISTINCT category FROM inventory_items WHERE category IS NOT NULL AND category <> \'\''
);
$pdo->exec(
    'UPDATE inventory_items
     SET sku = CONCAT(\'AGRO-\', LPAD(id, 8, \'0\'))
     WHERE sku IS NULL OR sku = \'\''
);
$pdo->exec('ALTER TABLE inventory_items MODIFY category VARCHAR(80) NOT NULL');
$pdo->exec('ALTER TABLE inventory_items MODIFY sku VARCHAR(64) NOT NULL');
$pdo->exec('ALTER TABLE inventory_transactions MODIFY item_category VARCHAR(80) NOT NULL');

$indexExists = static function (string $table, string $column, bool $unique) use ($pdo): bool {
    $query = $pdo->prepare(
        'SELECT 1 FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table
           AND COLUMN_NAME = :column AND NON_UNIQUE = :non_unique'
    );
    $query->execute([
        'table' => $table,
        'column' => $column,
        'non_unique' => $unique ? 0 : 1,
    ]);
    return $query->fetchColumn() !== false;
};
if (!$indexExists('inventory_items', 'sku', true)) {
    $pdo->exec('ALTER TABLE inventory_items ADD UNIQUE KEY uq_inventory_sku (sku)');
}
if (!$indexExists('inventory_items', 'supplier_id', false)) {
    $pdo->exec('ALTER TABLE inventory_items ADD KEY idx_inventory_supplier (supplier_id)');
}

$foreignKeyExists = static function (string $table, string $constraint) use ($pdo): bool {
    $query = $pdo->prepare(
        'SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :table AND CONSTRAINT_NAME = :constraint'
    );
    $query->execute(['table' => $table, 'constraint' => $constraint]);
    return $query->fetchColumn() !== false;
};
if (!$foreignKeyExists('inventory_items', 'fk_inventory_category')) {
    $pdo->exec(
        'ALTER TABLE inventory_items ADD CONSTRAINT fk_inventory_category
         FOREIGN KEY (category) REFERENCES categories (name)
         ON UPDATE CASCADE ON DELETE RESTRICT'
    );
}
if (!$foreignKeyExists('inventory_items', 'fk_inventory_supplier')) {
    $pdo->exec(
        'ALTER TABLE inventory_items ADD CONSTRAINT fk_inventory_supplier
         FOREIGN KEY (supplier_id) REFERENCES suppliers (id)
         ON UPDATE CASCADE ON DELETE SET NULL'
    );
}

$migration = $pdo->prepare(
    'INSERT IGNORE INTO schema_migrations (version) VALUES (:version)'
);
$migration->execute(['version' => '001-inventory-management']);
echo "Schema migration 001-inventory-management applied safely.\n";

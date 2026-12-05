<?php
declare(strict_types=1);

final class InventoryRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(string $search = '', string $category = ''): array
    {
        $sql = 'SELECT i.id, i.sku, i.name, i.category, i.description, i.quantity, i.unit,
                       i.purchase_price, i.selling_price, i.supplier_id, s.name AS supplier_name,
                       i.expiry_date, i.reorder_level, i.updated_at,
                       (SELECT COUNT(*) FROM inventory_transactions t WHERE t.item_id = i.id) AS movement_count
                FROM inventory_items i
                LEFT JOIN suppliers s ON s.id = i.supplier_id
                WHERE i.is_active = 1';
        $parameters = [];
        if ($search !== '') {
            $sql .= ' AND (i.name LIKE :name OR i.sku LIKE :sku OR i.description LIKE :description)';
            $pattern = '%' . $search . '%';
            $parameters += ['name' => $pattern, 'sku' => $pattern, 'description' => $pattern];
        }
        if ($category !== '') {
            $sql .= ' AND i.category = :category';
            $parameters['category'] = $category;
        }
        $sql .= ' ORDER BY i.category, i.name';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    public function item(int $id): array|false
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM inventory_items WHERE id = :id AND is_active = 1'
        );
        $statement->execute(['id' => $id]);
        return $statement->fetch();
    }

    public function dashboardSummary(): array
    {
        $summary = $this->pdo->query(
            'SELECT COUNT(*) AS item_count,
                    COALESCE(SUM(quantity <= reorder_level), 0) AS low_stock_count,
                    COALESCE(SUM(quantity * purchase_price), 0) AS stock_value
             FROM inventory_items WHERE is_active = 1'
        )->fetch();
        $summary['category_count'] = (int) $this->pdo->query(
            'SELECT COUNT(*) FROM categories'
        )->fetchColumn();
        $summary['transaction_count'] = (int) $this->pdo->query(
            'SELECT COUNT(*) FROM inventory_transactions'
        )->fetchColumn();
        return $summary;
    }

    public function lowStock(): array
    {
        return $this->pdo->query(
            'SELECT id, sku, name, category, quantity, unit, reorder_level
             FROM inventory_items
             WHERE is_active = 1 AND quantity <= reorder_level
             ORDER BY quantity, category, name'
        )->fetchAll();
    }

    public function expiringSoon(int $days = 60): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, sku, name, expiry_date, quantity, unit
             FROM inventory_items
             WHERE is_active = 1 AND expiry_date IS NOT NULL
               AND expiry_date <= DATE_ADD(CURRENT_DATE, INTERVAL :days DAY)
             ORDER BY expiry_date, name'
        );
        $statement->bindValue('days', $days, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }

    public function categories(): array
    {
        return $this->pdo->query(
            'SELECT c.id, c.name, c.created_at, COUNT(i.id) AS product_count
             FROM categories c LEFT JOIN inventory_items i ON i.category = c.name
             GROUP BY c.id, c.name, c.created_at ORDER BY c.name'
        )->fetchAll();
    }

    public function addCategory(string $name): bool
    {
        try {
            $statement = $this->pdo->prepare('INSERT INTO categories (name) VALUES (:name)');
            $statement->execute(['name' => $name]);
            return true;
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                return false;
            }
            throw $error;
        }
    }

    public function updateCategory(int $id, string $name): bool
    {
        try {
            $statement = $this->pdo->prepare('UPDATE categories SET name = :name WHERE id = :id');
            $statement->execute(['id' => $id, 'name' => $name]);
            return $statement->rowCount() === 1 || $this->categoryExists($id);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                return false;
            }
            throw $error;
        }
    }

    public function deleteCategory(int $id): bool
    {
        $usage = $this->pdo->prepare(
            'SELECT COUNT(*) FROM inventory_items i
             JOIN categories c ON c.name = i.category WHERE c.id = :id'
        );
        $usage->execute(['id' => $id]);
        if ((int) $usage->fetchColumn() > 0) {
            return false;
        }
        $statement = $this->pdo->prepare('DELETE FROM categories WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $statement->rowCount() === 1;
    }

    public function suppliers(): array
    {
        return $this->pdo->query(
            'SELECT s.id, s.name, s.contact_name, s.email, s.phone, s.address,
                    COUNT(i.id) AS product_count
             FROM suppliers s LEFT JOIN inventory_items i ON i.supplier_id = s.id
             GROUP BY s.id, s.name, s.contact_name, s.email, s.phone, s.address
             ORDER BY s.name'
        )->fetchAll();
    }

    public function addSupplier(array $supplier): bool
    {
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO suppliers (name, contact_name, email, phone, address)
                 VALUES (:name, :contact_name, :email, :phone, :address)'
            );
            $statement->execute($supplier);
            return true;
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                return false;
            }
            throw $error;
        }
    }

    public function updateSupplier(int $id, array $supplier): bool
    {
        try {
            $supplier['id'] = $id;
            $statement = $this->pdo->prepare(
                'UPDATE suppliers
                 SET name = :name, contact_name = :contact_name, email = :email,
                     phone = :phone, address = :address
                 WHERE id = :id'
            );
            $statement->execute($supplier);
            if ($statement->rowCount() === 1) {
                return true;
            }
            $check = $this->pdo->prepare('SELECT 1 FROM suppliers WHERE id = :id');
            $check->execute(['id' => $id]);
            return $check->fetchColumn() !== false;
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                return false;
            }
            throw $error;
        }
    }

    public function deleteSupplier(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM suppliers WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $statement->rowCount() === 1;
    }

    public function addItem(array $item, int $quantity, string $createdBy): bool
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO inventory_items
                    (sku, name, category, description, quantity, unit, purchase_price,
                     selling_price, supplier_id, expiry_date, reorder_level)
                 VALUES
                    (:sku, :name, :category, :description, :quantity, :unit, :purchase_price,
                     :selling_price, :supplier_id, :expiry_date, :reorder_level)'
            );
            $statement->execute($item + ['quantity' => $quantity]);
            $itemId = (int) $this->pdo->lastInsertId();
            if ($quantity > 0) {
                $this->insertMovement(
                    $itemId,
                    $item['name'],
                    $item['category'],
                    $item['unit'],
                    'stock_in',
                    $quantity,
                    0,
                    $quantity,
                    'Opening balance',
                    $createdBy
                );
            }
            $this->pdo->commit();
            return true;
        } catch (PDOException $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($error->getCode() === '23000') {
                return false;
            }
            throw $error;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function updateItem(int $id, array $item): bool
    {
        try {
            $item['id'] = $id;
            $statement = $this->pdo->prepare(
                'UPDATE inventory_items
                 SET sku = :sku, name = :name, category = :category, description = :description,
                     unit = :unit, purchase_price = :purchase_price, selling_price = :selling_price,
                     supplier_id = :supplier_id, expiry_date = :expiry_date,
                     reorder_level = :reorder_level
                 WHERE id = :id AND is_active = 1'
            );
            $statement->execute($item);
            return $statement->rowCount() === 1 || $this->item($id) !== false;
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                return false;
            }
            throw $error;
        }
    }

    public function deleteItem(int $id): bool
    {
        $this->pdo->beginTransaction();
        try {
            $item = $this->pdo->prepare(
                'SELECT quantity FROM inventory_items WHERE id = :id AND is_active = 1 FOR UPDATE'
            );
            $item->execute(['id' => $id]);
            $quantity = $item->fetchColumn();
            if ($quantity === false || (int) $quantity !== 0) {
                $this->pdo->rollBack();
                return false;
            }
            $history = $this->pdo->prepare(
                'SELECT COUNT(*) FROM inventory_transactions WHERE item_id = :id'
            );
            $history->execute(['id' => $id]);
            if ((int) $history->fetchColumn() > 0) {
                $this->pdo->rollBack();
                return false;
            }
            $delete = $this->pdo->prepare('DELETE FROM inventory_items WHERE id = :id');
            $delete->execute(['id' => $id]);
            $this->pdo->commit();
            return $delete->rowCount() === 1;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function archive(int $id): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE inventory_items
             SET is_active = 0
             WHERE id = :id AND is_active = 1 AND quantity = 0'
        );
        $statement->execute(['id' => $id]);
        return $statement->rowCount() === 1;
    }

    public function applyTransaction(int $id, string $type, int $quantity, string $reason, string $createdBy): bool
    {
        if (!in_array($type, ['stock_in', 'stock_out'], true) || $quantity < 1) {
            throw new InvalidArgumentException('Choose a valid transaction and a positive quantity.');
        }

        $this->pdo->beginTransaction();
        try {
            $itemQuery = $this->pdo->prepare(
                'SELECT quantity, name, category, unit FROM inventory_items
                 WHERE id = :id AND is_active = 1 FOR UPDATE'
            );
            $itemQuery->execute(['id' => $id]);
            $item = $itemQuery->fetch();
            if ($item === false) {
                $this->pdo->rollBack();
                return false;
            }

            $before = (int) $item['quantity'];
            $after = $type === 'stock_in' ? $before + $quantity : $before - $quantity;
            if ($after < 0) {
                throw new DomainException('The issue quantity exceeds the available stock.');
            }
            if ($after > 4294967295) {
                throw new DomainException('The resulting stock exceeds the supported quantity.');
            }

            $update = $this->pdo->prepare(
                'UPDATE inventory_items SET quantity = :quantity WHERE id = :id AND is_active = 1'
            );
            $update->execute(['quantity' => $after, 'id' => $id]);
            $this->insertMovement(
                $id,
                $item['name'],
                $item['category'],
                $item['unit'],
                $type,
                $quantity,
                $before,
                $after,
                $reason,
                $createdBy
            );
            $this->pdo->commit();
            return true;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function transactions(?string $from = null, ?string $to = null, int $limit = 100): array
    {
        [$where, $parameters] = $this->dateFilter($from, $to);
        $limit = min(max($limit, 1), 500);
        $statement = $this->pdo->prepare(
            'SELECT t.id, t.transaction_type, t.quantity, t.before_quantity, t.after_quantity,
                    t.reason, t.created_by, t.created_at, t.item_name AS name,
                    t.item_category AS category, t.item_unit AS unit
             FROM inventory_transactions t'
             . $where
             . " ORDER BY t.created_at DESC, t.id DESC LIMIT {$limit}"
        );
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    public function transactionSummary(?string $from = null, ?string $to = null): array
    {
        [$where, $parameters] = $this->dateFilter($from, $to);
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) AS transaction_count,
                    COALESCE(SUM(transaction_type = 'stock_in'), 0) AS stock_in_count,
                    COALESCE(SUM(transaction_type = 'stock_out'), 0) AS stock_out_count
             FROM inventory_transactions t"
             . $where
        );
        $statement->execute($parameters);
        return array_map('intval', $statement->fetch());
    }

    private function insertMovement(
        int $itemId,
        string $name,
        string $category,
        string $unit,
        string $type,
        int $quantity,
        int $before,
        int $after,
        string $reason,
        string $createdBy
    ): void {
        $insert = $this->pdo->prepare(
            'INSERT INTO inventory_transactions
                (item_id, item_name, item_category, item_unit, transaction_type,
                 quantity, before_quantity, after_quantity, reason, created_by)
             VALUES
                (:item_id, :item_name, :item_category, :item_unit, :transaction_type,
                 :quantity, :before_quantity, :after_quantity, :reason, :created_by)'
        );
        $insert->execute([
            'item_id' => $itemId,
            'item_name' => $name,
            'item_category' => $category,
            'item_unit' => $unit,
            'transaction_type' => $type,
            'quantity' => $quantity,
            'before_quantity' => $before,
            'after_quantity' => $after,
            'reason' => $reason,
            'created_by' => $createdBy,
        ]);
    }

    private function categoryExists(int $id): bool
    {
        $check = $this->pdo->prepare('SELECT 1 FROM categories WHERE id = :id');
        $check->execute(['id' => $id]);
        return $check->fetchColumn() !== false;
    }

    private function dateFilter(?string $from, ?string $to): array
    {
        $conditions = [];
        $parameters = [];
        if ($from !== null) {
            $conditions[] = 't.created_at >= :from_date';
            $parameters['from_date'] = $from . ' 00:00:00';
        }
        if ($to !== null) {
            $conditions[] = 't.created_at < :to_exclusive';
            $parameters['to_exclusive'] = (new DateTimeImmutable($to))
                ->modify('+1 day')
                ->format('Y-m-d 00:00:00');
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        return [$where, $parameters];
    }
}

<?php
declare(strict_types=1);

final class InventoryRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(string $search = ''): array
    {
        $sql = 'SELECT id, name, category, quantity, unit, reorder_level, updated_at
                FROM inventory_items WHERE is_active = 1';
        $parameters = [];
        if ($search !== '') {
            $sql .= ' AND (name LIKE :name OR category LIKE :category)';
            $pattern = '%' . $search . '%';
            $parameters = ['name' => $pattern, 'category' => $pattern];
        }
        $sql .= ' ORDER BY category, name';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    public function dashboardSummary(): array
    {
        $summary = $this->pdo->query(
            'SELECT COUNT(*) AS item_count,
                    COALESCE(SUM(quantity <= reorder_level), 0) AS low_stock_count
             FROM inventory_items WHERE is_active = 1'
        )->fetch();

        $categories = $this->pdo->query(
            'SELECT category, COUNT(*) AS item_count
             FROM inventory_items WHERE is_active = 1
             GROUP BY category ORDER BY category'
        )->fetchAll();

        return [
            'item_count' => (int) $summary['item_count'],
            'low_stock_count' => (int) $summary['low_stock_count'],
            'categories' => $categories,
        ];
    }

    public function lowStock(): array
    {
        return $this->pdo->query(
            'SELECT id, name, category, quantity, unit, reorder_level
             FROM inventory_items
             WHERE is_active = 1 AND quantity <= reorder_level
             ORDER BY quantity, category, name'
        )->fetchAll();
    }

    public function add(
        string $name,
        string $category,
        int $quantity,
        string $unit,
        int $reorderLevel,
        string $createdBy
    ): bool
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO inventory_items (name, category, quantity, unit, reorder_level)
             VALUES (:name, :category, :quantity, :unit, :reorder_level)'
        );
        $this->pdo->beginTransaction();
        try {
            $statement->execute([
                'name' => $name,
                'category' => $category,
                'quantity' => $quantity,
                'unit' => $unit,
                'reorder_level' => $reorderLevel,
            ]);
            $itemId = (int) $this->pdo->lastInsertId();
            if ($quantity > 0) {
                $openingBalance = $this->pdo->prepare(
                    "INSERT INTO inventory_transactions
                        (item_id, item_name, item_category, item_unit, transaction_type,
                         quantity, before_quantity, after_quantity, reason, created_by)
                     VALUES (:item_id, :item_name, :item_category, :item_unit, 'stock_in',
                             :quantity, 0, :after_quantity, 'Opening balance', :created_by)"
                );
                $openingBalance->execute([
                    'item_id' => $itemId,
                    'item_name' => $name,
                    'item_category' => $category,
                    'item_unit' => $unit,
                    'quantity' => $quantity,
                    'after_quantity' => $quantity,
                    'created_by' => $createdBy,
                ]);
            }
            $this->pdo->commit();
            return true;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($error instanceof PDOException && $error->getCode() === '23000') {
                return false;
            }
            throw $error;
        }
    }

    public function updateDetails(
        int $id,
        string $name,
        string $category,
        string $unit,
        int $reorderLevel
    ): bool {
        $statement = $this->pdo->prepare(
            'UPDATE inventory_items
             SET name = :name, category = :category, unit = :unit, reorder_level = :reorder_level
             WHERE id = :id AND is_active = 1'
        );
        try {
            $statement->execute([
                'id' => $id,
                'name' => $name,
                'category' => $category,
                'unit' => $unit,
                'reorder_level' => $reorderLevel,
            ]);
        } catch (PDOException $error) {
            if ($error->getCode() !== '23000') {
                throw $error;
            }
            return false;
        }

        if ($statement->rowCount() === 1) {
            return true;
        }
        return $this->isActive($id);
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

            $insert = $this->pdo->prepare(
                'INSERT INTO inventory_transactions
                    (item_id, item_name, item_category, item_unit, transaction_type,
                     quantity, before_quantity, after_quantity, reason, created_by)
                 VALUES
                    (:item_id, :item_name, :item_category, :item_unit, :transaction_type,
                     :quantity, :before_quantity, :after_quantity, :reason, :created_by)'
            );
            $insert->execute([
                'item_id' => $id,
                'item_name' => $item['name'],
                'item_category' => $item['category'],
                'item_unit' => $item['unit'],
                'transaction_type' => $type,
                'quantity' => $quantity,
                'before_quantity' => $before,
                'after_quantity' => $after,
                'reason' => $reason,
                'created_by' => $createdBy,
            ]);
            $this->pdo->commit();
            return true;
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
        $summary = $statement->fetch();
        return array_map('intval', $summary);
    }

    private function isActive(int $id): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM inventory_items WHERE id = :id AND is_active = 1'
        );
        $statement->execute(['id' => $id]);
        return $statement->fetchColumn() !== false;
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

<?php
declare(strict_types=1);

final class InventoryRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(string $search = ''): array
    {
        if ($search === '') {
            return $this->pdo->query(
                'SELECT id, name, category, quantity, unit, reorder_level, updated_at
                 FROM inventory_items ORDER BY category, name'
            )->fetchAll();
        }

        $statement = $this->pdo->prepare(
            'SELECT id, name, category, quantity, unit, reorder_level, updated_at
             FROM inventory_items
             WHERE name LIKE :name OR category LIKE :category
             ORDER BY category, name'
        );
        $pattern = '%' . $search . '%';
        $statement->execute(['name' => $pattern, 'category' => $pattern]);
        return $statement->fetchAll();
    }

    public function add(string $name, string $category, int $quantity, string $unit, int $reorderLevel): bool
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO inventory_items (name, category, quantity, unit, reorder_level)
             VALUES (:name, :category, :quantity, :unit, :reorder_level)'
        );
        try {
            $statement->execute([
                'name' => $name,
                'category' => $category,
                'quantity' => $quantity,
                'unit' => $unit,
                'reorder_level' => $reorderLevel,
            ]);
            return true;
        } catch (PDOException $error) {
            if ($error->getCode() !== '23000') {
                throw $error;
            }
            return false;
        }
    }

    public function updateQuantity(int $id, int $quantity): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE inventory_items SET quantity = :quantity WHERE id = :id'
        );
        $statement->execute(['quantity' => $quantity, 'id' => $id]);
        if ($statement->rowCount() === 1) {
            return true;
        }

        $exists = $this->pdo->prepare('SELECT 1 FROM inventory_items WHERE id = :id');
        $exists->execute(['id' => $id]);
        return $exists->fetchColumn() !== false;
    }

    public function remove(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM inventory_items WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $statement->rowCount() === 1;
    }
}

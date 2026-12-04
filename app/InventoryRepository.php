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

    public function add(string $name, string $category, int $quantity, string $unit, int $reorderLevel): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO inventory_items (name, category, quantity, unit, reorder_level)
             VALUES (:name, :category, :quantity, :unit, :reorder_level)'
        );
        $statement->execute([
            'name' => $name,
            'category' => $category,
            'quantity' => $quantity,
            'unit' => $unit,
            'reorder_level' => $reorderLevel,
        ]);
    }

    public function remove(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM inventory_items WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $statement->rowCount() === 1;
    }
}

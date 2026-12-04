<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/InventoryRepository.php';
requireLogin();

$repository = new InventoryRepository(database());
$categories = ['Seed', 'Fertilizer', 'Pesticide', 'Equipment'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'add') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $category = (string) ($_POST['category'] ?? '');
        $unit = trim((string) ($_POST['unit'] ?? ''));
        $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
        $reorderLevel = filter_var($_POST['reorder_level'] ?? null, FILTER_VALIDATE_INT);

        if ($name === '' || strlen($name) > 120 || !in_array($category, $categories, true)
            || $unit === '' || strlen($unit) > 24 || $quantity === false || $quantity < 0
            || $reorderLevel === false || $reorderLevel < 0) {
            $error = 'Enter a name, valid category, unit and non-negative whole-number quantities.';
        } elseif (!$repository->add($name, $category, $quantity, $unit, $reorderLevel)) {
            $error = 'An item with that name already exists in this category.';
        } else {
            header('Location: /?saved=1');
            exit;
        }
    } elseif ($action === 'update') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1 || $quantity === false || $quantity < 0
            || !$repository->updateQuantity($id, $quantity)) {
            $error = 'Enter a valid non-negative quantity for an existing item.';
        } else {
            header('Location: /?updated=1');
            exit;
        }
    } elseif ($action === 'remove') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1 || !$repository->remove($id)) {
            $error = 'That inventory item could not be found.';
        } else {
            header('Location: /?removed=1');
            exit;
        }
    } else {
        http_response_code(400);
        $error = 'Unsupported inventory action.';
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$items = $repository->all($search);
$lowStockCount = count(array_filter(
    $items,
    static fn (array $item): bool => (int) $item['quantity'] <= (int) $item['reorder_level']
));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inventory | FieldStock</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="/">FieldStock<span> / INVENTORY</span></a>
    <form method="post" action="/logout.php">
        <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
        <button class="button-quiet" type="submit">Sign out</button>
    </form>
</header>
<main class="layout">
    <section class="intro">
        <div><p class="eyebrow">FARM OPERATIONS</p><h1>Inventory overview</h1>
            <p class="muted">Track essential supplies and catch low stock before the next field day.</p></div>
        <div class="summary"><span>Items shown</span><strong><?= count($items) ?></strong>
            <span class="low-label"><?= $lowStockCount ?> need attention</span></div>
    </section>

    <?php if ($error !== ''): ?><p class="alert" role="alert"><?= escape($error) ?></p><?php endif; ?>
    <?php if (isset($_GET['saved'])): ?><p class="success" role="status">Inventory item added.</p><?php endif; ?>
    <?php if (isset($_GET['updated'])): ?><p class="success" role="status">Stock quantity updated.</p><?php endif; ?>
    <?php if (isset($_GET['removed'])): ?><p class="success" role="status">Inventory item removed.</p><?php endif; ?>

    <div class="content-grid">
        <section class="panel">
            <div class="panel-heading"><div><p class="eyebrow">CURRENT STOCK</p><h2>Supplies</h2></div>
                <form method="get" class="search"><label class="sr-only" for="q">Search inventory</label>
                    <input id="q" name="q" value="<?= escape($search) ?>" placeholder="Search name or category">
                    <button class="button-secondary" type="submit">Search</button></form></div>
            <div class="table-wrap"><table><thead><tr><th>Item</th><th>Category</th><th>On hand</th><th>Reorder at</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): $low = (int) $item['quantity'] <= (int) $item['reorder_level']; ?>
                    <tr><td class="item-name"><?= escape($item['name']) ?></td>
                        <td><?= escape($item['category']) ?></td>
                        <td><form method="post" class="stock-update">
                            <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                            <label class="sr-only" for="quantity-<?= (int) $item['id'] ?>">On-hand quantity for <?= escape($item['name']) ?></label>
                            <input id="quantity-<?= (int) $item['id'] ?>" type="number" name="quantity" min="0" step="1" value="<?= (int) $item['quantity'] ?>" required>
                            <span><?= escape($item['unit']) ?></span><button class="button-secondary" type="submit">Update</button>
                        </form></td>
                        <td><?= (int) $item['reorder_level'] ?> <?= escape($item['unit']) ?></td>
                        <td><span class="badge <?= $low ? 'badge-low' : 'badge-good' ?>"><?= $low ? 'Low stock' : 'In stock' ?></span></td>
                        <td><form method="post" onsubmit="return confirm('Remove this item?')">
                            <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                            <button class="button-link" type="submit" aria-label="Remove <?= escape($item['name']) ?>">Remove</button>
                        </form></td></tr>
                <?php endforeach; ?>
                <?php if ($items === []): ?>                <tr><td colspan="6" class="empty">No inventory items match this search.</td></tr><?php endif; ?>
                </tbody></table></div>
        </section>
        <aside class="panel add-panel"><p class="eyebrow">STOCK CONTROL</p><h2>Add an item</h2>
            <form method="post" class="stack">
                <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                <input type="hidden" name="action" value="add">
                <label>Item name <input name="name" maxlength="120" required></label>
                <label>Category <select name="category" required>
                    <?php foreach ($categories as $category): ?><option value="<?= escape($category) ?>"><?= escape($category) ?></option><?php endforeach; ?>
                </select></label>
                <div class="form-row"><label>Quantity <input type="number" name="quantity" min="0" step="1" required></label>
                    <label>Unit <input name="unit" maxlength="24" placeholder="kg, bags, units" required></label></div>
                <label>Reorder threshold <input type="number" name="reorder_level" min="0" step="1" required></label>
                <button type="submit">Add to inventory</button>
            </form>
        </aside>
    </div>
    <footer>FieldStock · Agricultural inventory · Stock at or below reorder level is flagged.</footer>
</main>
</body>
</html>

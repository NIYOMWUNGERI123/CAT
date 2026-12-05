<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/InventoryRepository.php';
requireLogin();

function inventoryPostString(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function inventoryPostInteger(string $key, int $minimum = 0): int|false
{
    $value = $_POST[$key] ?? null;
    if (!is_string($value) && !is_int($value)) {
        return false;
    }
    $integer = filter_var($value, FILTER_VALIDATE_INT);
    return $integer === false || $integer < $minimum ? false : $integer;
}

$repository = new InventoryRepository(database());
$categories = ['Seed', 'Fertilizer', 'Pesticide', 'Equipment'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    requireWriteAccess();
    $action = inventoryPostString('action');

    if ($action === 'add' || $action === 'edit') {
        $id = $action === 'edit' ? inventoryPostInteger('id', 1) : null;
        $name = inventoryPostString('name');
        $category = inventoryPostString('category');
        $unit = inventoryPostString('unit');
        $quantity = inventoryPostInteger('quantity');
        $reorderLevel = inventoryPostInteger('reorder_level');
        if (($action === 'edit' && $id === false) || $name === '' || strlen($name) > 120
            || !in_array($category, $categories, true) || $unit === '' || strlen($unit) > 24
            || $quantity === false || $reorderLevel === false) {
            $error = 'Enter a name, valid category, unit and non-negative whole-number quantities.';
        } elseif ($action === 'add') {
            if (!$repository->add(
                $name,
                $category,
                $quantity,
                $unit,
                $reorderLevel,
                envValue('APP_ADMIN_USERNAME', 'Administrator') ?? 'Administrator'
            )) {
                $error = 'An item with that name already exists in this category.';
            } else {
                header('Location: /?saved=1');
                exit;
            }
        } elseif (!$repository->updateDetails($id, $name, $category, $unit, $reorderLevel)) {
            $error = 'That item could not be updated; check for a duplicate name.';
        } else {
            header('Location: /?edited=1');
            exit;
        }
    } elseif ($action === 'stock_in' || $action === 'stock_out') {
        $id = inventoryPostInteger('id', 1);
        $quantity = inventoryPostInteger('quantity', 1);
        $reason = inventoryPostString('reason');
        if ($id === false || $quantity === false || strlen($reason) > 255) {
            $error = 'Choose a product, enter a positive whole-number quantity and keep the note under 256 characters.';
        } else {
            try {
                $created = $repository->applyTransaction(
                    $id,
                    $action,
                    $quantity,
                    $reason,
                    envValue('APP_ADMIN_USERNAME', 'Administrator') ?? 'Administrator'
                );
                if (!$created) {
                    $error = 'That active inventory item could not be found.';
                } else {
                    header('Location: /?transaction=' . rawurlencode($action));
                    exit;
                }
            } catch (DomainException $exception) {
                $error = $exception->getMessage();
            }
        }
    } elseif ($action === 'archive') {
        $id = inventoryPostInteger('id', 1);
        if ($id === false || !$repository->archive($id)) {
            $error = 'Only active items with zero stock can be archived.';
        } else {
            header('Location: /?archived=1');
            exit;
        }
    } else {
        http_response_code(400);
        $error = 'Unsupported inventory action.';
    }
}

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$items = $repository->all($search);
$summary = $repository->dashboardSummary();
$lowStockItems = $repository->lowStock();
$recentTransactions = $repository->transactions(limit: 8);
$recentTransactionSummary = $repository->transactionSummary();
$successMessages = [
    'saved' => 'Product added; its opening quantity is recorded in the stock ledger.',
    'edited' => 'Product details updated.',
    'archived' => 'Zero-stock product archived; its transaction history was retained.',
    'stock_in' => 'Stock received and recorded.',
    'stock_out' => 'Stock issued and recorded.',
];
$success = '';
if (isset($_GET['saved'])) {
    $success = $successMessages['saved'];
} elseif (isset($_GET['edited'])) {
    $success = $successMessages['edited'];
} elseif (isset($_GET['archived'])) {
    $success = $successMessages['archived'];
} elseif (isset($_GET['transaction']) && is_string($_GET['transaction'])) {
    $success = $successMessages[$_GET['transaction']] ?? '';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard | AgroStock</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="/">AgroStock<span> / FARM OPERATIONS</span></a>
    <nav class="topbar-actions" aria-label="Main navigation">
        <a class="nav-link" href="/reports.php">Reports</a>
        <form method="post" action="/logout.php">
            <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
            <button class="button-quiet" type="submit">Sign out</button>
        </form>
    </nav>
</header>
<main class="layout">
    <section class="intro">
        <div>
            <p class="eyebrow">AGRICULTURAL INVENTORY</p>
            <h1>Farm supply dashboard</h1>
            <p class="muted">Monitor supplies, record movements and act before a stockout interrupts field work.</p>
        </div>
        <a class="button-link report-link" href="/reports.php">View stock report &rarr;</a>
    </section>

    <?php if (isReadOnlyDemo()): ?>
        <p class="demo-banner" role="status">Trainer demo access is read-only. You can review inventory, alerts and reports; changes are disabled.</p>
    <?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert" role="alert"><?= escape($error) ?></p><?php endif; ?>
    <?php if ($success !== ''): ?><p class="success" role="status"><?= escape($success) ?></p><?php endif; ?>

    <section class="metric-grid" aria-label="Inventory summary">
        <article class="metric-card"><span>Active products</span><strong><?= $summary['item_count'] ?></strong></article>
        <article class="metric-card metric-warning"><span>Low-stock alerts</span><strong><?= $summary['low_stock_count'] ?></strong></article>
        <article class="metric-card"><span>Categories</span><strong><?= count($summary['categories']) ?></strong></article>
        <article class="metric-card"><span>Recorded movements</span><strong><?= $recentTransactionSummary['transaction_count'] ?></strong></article>
    </section>

    <?php if ($lowStockItems !== []): ?>
        <section class="alert-panel" aria-labelledby="low-stock-heading">
            <div class="panel-heading">
                <div><p class="eyebrow">REORDER REQUIRED</p><h2 id="low-stock-heading">Low-stock alerts</h2></div>
                <span class="badge badge-low"><?= count($lowStockItems) ?> items</span>
            </div>
            <div class="alert-list">
                <?php foreach ($lowStockItems as $item): ?>
                    <div class="alert-item">
                        <strong><?= escape($item['name']) ?></strong>
                        <span><?= escape($item['category']) ?></span>
                        <span><?= (int) $item['quantity'] ?> <?= escape($item['unit']) ?> on hand</span>
                        <span>Reorder at <?= (int) $item['reorder_level'] ?> <?= escape($item['unit']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <div class="content-grid">
        <section class="panel">
            <div class="panel-heading">
                <div><p class="eyebrow">PRODUCT MANAGEMENT</p><h2>Current inventory</h2></div>
                <form method="get" class="search">
                    <label class="sr-only" for="q">Search inventory</label>
                    <input id="q" name="q" value="<?= escape($search) ?>" placeholder="Search products">
                    <button class="button-secondary" type="submit">Search</button>
                </form>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Product</th><th>Category</th><th>On hand</th><th>Reorder at</th><th>Status</th><th>Manage</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $item): $low = (int) $item['quantity'] <= (int) $item['reorder_level']; ?>
                        <tr>
                            <td class="item-name"><?= escape($item['name']) ?><small><?= escape($item['unit']) ?></small></td>
                            <td><?= escape($item['category']) ?></td>
                            <td><strong><?= (int) $item['quantity'] ?></strong> <?= escape($item['unit']) ?></td>
                            <td><?= (int) $item['reorder_level'] ?> <?= escape($item['unit']) ?></td>
                            <td><span class="badge <?= $low ? 'badge-low' : 'badge-good' ?>"><?= $low ? 'Low stock' : 'In stock' ?></span></td>
                            <td>
                                <?php if (isReadOnlyDemo()): ?>
                                    <span class="badge badge-good">Read only</span>
                                <?php else: ?>
                                <details class="manage-menu">
                                    <summary>Manage</summary>
                                    <div class="manage-content">
                                        <form method="post" class="stack compact-form">
                                            <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="stock_in">
                                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                            <strong>Receive stock</strong>
                                            <label>Quantity <input type="number" name="quantity" min="1" step="1" required></label>
                                            <label>Note <input name="reason" maxlength="255" placeholder="Supplier delivery" required></label>
                                            <button type="submit">Record stock in</button>
                                        </form>
                                        <form method="post" class="stack compact-form">
                                            <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="stock_out">
                                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                            <strong>Issue stock</strong>
                                            <label>Quantity <input type="number" name="quantity" min="1" step="1" required></label>
                                            <label>Note <input name="reason" maxlength="255" placeholder="Field use" required></label>
                                            <button class="button-secondary" type="submit">Record stock out</button>
                                        </form>
                                        <details class="edit-details">
                                            <summary>Edit product details</summary>
                                            <form method="post" class="stack compact-form">
                                                <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                                                <input type="hidden" name="action" value="edit">
                                                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                                <label>Name <input name="name" maxlength="120" value="<?= escape($item['name']) ?>" required></label>
                                                <label>Category
                                                    <select name="category" required>
                                                        <?php foreach ($categories as $category): ?>
                                                            <option value="<?= escape($category) ?>" <?= $category === $item['category'] ? 'selected' : '' ?>><?= escape($category) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </label>
                                                <label>Unit <input name="unit" maxlength="24" value="<?= escape($item['unit']) ?>" required></label>
                                                <label>Reorder threshold <input type="number" name="reorder_level" min="0" value="<?= (int) $item['reorder_level'] ?>" required></label>
                                                <input type="hidden" name="quantity" value="<?= (int) $item['quantity'] ?>">
                                                <button class="button-secondary" type="submit">Save details</button>
                                            </form>
                                        </details>
                                        <?php if ((int) $item['quantity'] === 0): ?>
                                            <form method="post" class="archive-form" onsubmit="return confirm('Archive this zero-stock product? Its history will remain in reports.')">
                                                <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                                                <input type="hidden" name="action" value="archive">
                                                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                                <button class="button-danger" type="submit">Archive product</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </details>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($items === []): ?><tr><td colspan="6" class="empty">No products match this search.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php if (isReadOnlyDemo()): ?>
            <aside class="panel add-panel demo-readonly-panel">
                <p class="eyebrow">TRAINER ACCESS</p>
                <h2>Read-only demo</h2>
                <p class="muted">Product changes and stock transactions are unavailable in this demo account.</p>
            </aside>
        <?php else: ?>
        <aside class="panel add-panel">
            <p class="eyebrow">PRODUCT CATALOG</p><h2>Add a product</h2>
            <form method="post" class="stack">
                <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                <input type="hidden" name="action" value="add">
                <label>Product name <input name="name" maxlength="120" required></label>
                <label>Category <select name="category" required>
                    <?php foreach ($categories as $category): ?><option value="<?= escape($category) ?>"><?= escape($category) ?></option><?php endforeach; ?>
                </select></label>
                <div class="form-row">
                    <label>Opening quantity <input type="number" name="quantity" min="0" step="1" required></label>
                    <label>Unit <input name="unit" maxlength="24" placeholder="kg, bags, units" required></label>
                </div>
                <label>Reorder threshold <input type="number" name="reorder_level" min="0" step="1" required></label>
                <button type="submit">Add product</button>
                <p class="form-hint">Opening stock is added to the transaction ledger automatically.</p>
            </form>
        </aside>
        <?php endif; ?>
    </div>

    <section class="panel recent-panel">
        <div class="panel-heading">
            <div><p class="eyebrow">AUDIT TRAIL</p><h2>Recent stock movements</h2></div>
            <a class="button-link report-link" href="/reports.php">Full report &rarr;</a>
        </div>
        <?php if ($recentTransactions === []): ?>
            <p class="empty">No stock movements have been recorded yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>When</th><th>Product</th><th>Movement</th><th>Change</th><th>Balance</th><th>Note</th><th>Recorded by</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentTransactions as $transaction): ?>
                        <tr>
                            <td><?= escape((new DateTimeImmutable($transaction['created_at']))->format('d M Y H:i')) ?></td>
                            <td><?= escape($transaction['name']) ?></td>
                            <td><?= $transaction['transaction_type'] === 'stock_in' ? 'Stock in' : 'Stock out' ?></td>
                            <td><?= $transaction['transaction_type'] === 'stock_in' ? '+' : '-' ?><?= (int) $transaction['quantity'] ?> <?= escape($transaction['unit']) ?></td>
                            <td><?= (int) $transaction['before_quantity'] ?> &rarr; <?= (int) $transaction['after_quantity'] ?></td>
                            <td><?= escape($transaction['reason']) ?></td>
                            <td><?= escape($transaction['created_by']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <footer>AgroStock &middot; Agricultural inventory &middot; Stock at or below reorder level is flagged.</footer>
</main>
</body>
</html>

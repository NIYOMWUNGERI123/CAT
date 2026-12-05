<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/InventoryRepository.php';
require_once __DIR__ . '/../app/layout.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    requireWriteAccess();
    http_response_code(400);
    exit('Use the inventory or stock movements page for changes.');
}

$repository = new InventoryRepository(database());
$summary = $repository->dashboardSummary();
$lowStockItems = $repository->lowStock();
$expiringItems = $repository->expiringSoon();
$recentTransactions = $repository->transactions(limit: 8);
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
<?php renderHeader('dashboard'); ?>
<main class="layout">
    <section class="intro">
        <div><p class="eyebrow">AGRICULTURAL INVENTORY</p><h1>Farm supply dashboard</h1>
            <p class="muted">Live stock, purchasing value, reorder alerts and recent activity.</p></div>
        <?php if (isAdmin()): ?><a class="button-link report-link" href="/inventory.php#product-form">Add a product &rarr;</a><?php endif; ?>
    </section>
    <?php if (isReadOnlyDemo()): ?><p class="demo-banner" role="status">Trainer access is read-only. You can review inventory, alerts and reports; changes are disabled.</p><?php endif; ?>

    <section class="metric-grid" aria-label="Inventory summary">
        <article class="metric-card"><span>Active products</span><strong><?= (int) $summary['item_count'] ?></strong></article>
        <article class="metric-card metric-warning"><span>Low-stock alerts</span><strong><?= (int) $summary['low_stock_count'] ?></strong></article>
        <article class="metric-card"><span>Categories</span><strong><?= (int) $summary['category_count'] ?></strong></article>
        <article class="metric-card"><span>Recorded movements</span><strong><?= (int) $summary['transaction_count'] ?></strong></article>
    </section>
    <section class="metric-grid secondary-metrics">
        <article class="metric-card"><span>Current stock purchase value</span><strong><?= number_format((float) $summary['stock_value'], 2) ?></strong></article>
        <article class="metric-card"><span>Expired / expiring in 60 days</span><strong><?= count($expiringItems) ?></strong></article>
    </section>

    <div class="dashboard-grid">
        <section class="panel">
            <div class="panel-heading"><div><p class="eyebrow">REORDER REQUIRED</p><h2>Low-stock alerts</h2></div><a class="report-link" href="/inventory.php">Inventory &rarr;</a></div>
            <?php if ($lowStockItems === []): ?>
                <p class="empty">All active products are above their minimum stock levels.</p>
            <?php else: ?>
                <div class="table-wrap"><table>
                    <thead><tr><th>SKU / Product</th><th>Category</th><th>On hand</th><th>Minimum</th></tr></thead>
                    <tbody><?php foreach ($lowStockItems as $item): ?>
                        <tr><td class="item-name"><?= escape($item['name']) ?><small><?= escape($item['sku']) ?></small></td>
                            <td><?= escape($item['category']) ?></td><td><?= (int) $item['quantity'] ?> <?= escape($item['unit']) ?></td>
                            <td><?= (int) $item['reorder_level'] ?> <?= escape($item['unit']) ?></td></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </section>
        <section class="panel">
            <div class="panel-heading"><div><p class="eyebrow">EXPIRY WATCH</p><h2>Expired / expiring</h2></div></div>
            <?php if ($expiringItems === []): ?>
                <p class="empty">No active product has expired or expires within the next 60 days.</p>
            <?php else: ?>
                <div class="table-wrap"><table>
                    <thead><tr><th>Product</th><th>Expiry</th><th>Quantity</th></tr></thead>
                    <tbody><?php foreach ($expiringItems as $item): ?>
                        <tr><td class="item-name"><?= escape($item['name']) ?><small><?= escape($item['sku']) ?></small></td>
                            <td><?= escape($item['expiry_date']) ?></td><td><?= (int) $item['quantity'] ?> <?= escape($item['unit']) ?></td></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </section>
    </div>

    <section class="panel recent-panel">
        <div class="panel-heading"><div><p class="eyebrow">AUDIT TRAIL</p><h2>Recent stock movements</h2></div><a class="report-link" href="/movements.php">All movements &rarr;</a></div>
        <?php if ($recentTransactions === []): ?>
            <p class="empty">No stock movements have been recorded yet.</p>
        <?php else: ?>
            <div class="table-wrap"><table>
                <thead><tr><th>When</th><th>Product</th><th>Movement</th><th>Change</th><th>Balance</th><th>Recorded by</th></tr></thead>
                <tbody><?php foreach ($recentTransactions as $transaction): ?>
                    <tr><td><?= escape((new DateTimeImmutable($transaction['created_at']))->format('d M Y H:i')) ?></td>
                        <td class="item-name"><?= escape($transaction['name']) ?></td>
                        <td><?= $transaction['transaction_type'] === 'stock_in' ? 'Stock in' : 'Stock out' ?></td>
                        <td><?= $transaction['transaction_type'] === 'stock_in' ? '+' : '-' ?><?= (int) $transaction['quantity'] ?> <?= escape($transaction['unit']) ?></td>
                        <td><?= (int) $transaction['before_quantity'] ?> &rarr; <?= (int) $transaction['after_quantity'] ?></td>
                        <td><?= escape($transaction['created_by']) ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>
    <footer>AgroStock &middot; Live database inventory summary</footer>
</main>
</body>
</html>

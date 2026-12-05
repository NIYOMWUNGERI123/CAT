<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/InventoryRepository.php';
require_once __DIR__ . '/../app/layout.php';
requireLogin();

$repository = new InventoryRepository(database());
$products = $repository->all();
$error = '';
$success = '';
$postString = static function (string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    requireWriteAccess();
    $action = $postString('action');
    $id = filter_var($postString('id'), FILTER_VALIDATE_INT);
    $quantity = filter_var($postString('quantity'), FILTER_VALIDATE_INT);
    $reason = $postString('reason');
    if (!in_array($action, ['stock_in', 'stock_out'], true)
        || $id === false || $id < 1 || $quantity === false || $quantity < 1
        || $quantity > 4294967295 || $reason === '' || strlen($reason) > 255) {
        $error = 'Choose a product, a valid positive quantity and a reason under 256 characters.';
    } else {
        try {
            if ($repository->applyTransaction($id, $action, $quantity, $reason, currentUsername())) {
                header('Location: /movements.php?success=' . rawurlencode($action));
                exit;
            }
            $error = 'That active product could not be found.';
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        }
    }
}

$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$defaultFrom = (new DateTimeImmutable('first day of this month'))->format('Y-m-d');
$from = isset($_GET['from']) && is_string($_GET['from']) ? $_GET['from'] : $defaultFrom;
$to = isset($_GET['to']) && is_string($_GET['to']) ? $_GET['to'] : $today;
$dateIsValid = static function (string $date): bool {
    if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $date)) {
        return false;
    }
    [$year, $month, $day] = array_map('intval', explode('-', $date));
    return checkdate($month, $day, $year);
};
if (!$dateIsValid($from) || !$dateIsValid($to) || $from > $to) {
    http_response_code(400);
    exit('Use valid dates and ensure the start date is not after the end date.');
}
$transactions = $repository->transactions($from, $to, 500);
$summary = $repository->transactionSummary($from, $to);
if (isset($_GET['success']) && is_string($_GET['success'])) {
    $success = match ($_GET['success']) {
        'stock_in' => 'Stock received and recorded.',
        'stock_out' => 'Stock issued and recorded.',
        default => '',
    };
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Stock movements | AgroStock</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
<?php renderHeader('movements'); ?>
<main class="layout">
    <section class="intro"><div><p class="eyebrow">STOCK CONTROL</p><h1>Stock movements</h1>
        <p class="muted">Receive or issue inventory with a durable, attributable ledger entry.</p></div></section>
    <?php if (isReadOnlyDemo()): ?><p class="demo-banner" role="status">Trainer access is read-only. You can review movement history; changes are disabled.</p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert" role="alert"><?= escape($error) ?></p><?php endif; ?>
    <?php if ($success !== ''): ?><p class="success" role="status"><?= escape($success) ?></p><?php endif; ?>
    <section class="metric-grid">
        <article class="metric-card"><span>Movements</span><strong><?= $summary['transaction_count'] ?></strong></article>
        <article class="metric-card"><span>Stock received</span><strong><?= $summary['stock_in_count'] ?></strong></article>
        <article class="metric-card"><span>Stock issued</span><strong><?= $summary['stock_out_count'] ?></strong></article>
        <article class="metric-card"><span>Period</span><strong class="metric-period"><?= escape($from) ?> – <?= escape($to) ?></strong></article>
    </section>

    <?php if (isAdmin()): ?>
        <section class="content-grid movement-forms">
            <?php foreach (['stock_in' => ['Receive stock', 'Supplier delivery, opening receipt or return'], 'stock_out' => ['Issue stock', 'Sale, field use or damaged quantity']] as $type => [$title, $hint]): ?>
                <section class="panel">
                    <p class="eyebrow"><?= $type === 'stock_in' ? 'GOODS RECEIVED' : 'GOODS ISSUED' ?></p><h2><?= escape($title) ?></h2>
                    <form method="post" class="stack movement-form">
                        <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                        <input type="hidden" name="action" value="<?= escape($type) ?>">
                        <label>Product <select name="id" required>
                            <option value="">Select a product</option>
                            <?php foreach ($products as $product): ?><option value="<?= (int) $product['id'] ?>"><?= escape($product['sku'] . ' · ' . $product['name'] . ' (' . $product['quantity'] . ' ' . $product['unit'] . ')') ?></option><?php endforeach; ?>
                        </select></label>
                        <label>Quantity <input type="number" name="quantity" min="1" max="4294967295" step="1" required></label>
                        <label>Reason / reference <input name="reason" maxlength="255" placeholder="<?= escape($hint) ?>" required></label>
                        <button class="<?= $type === 'stock_out' ? 'button-secondary' : '' ?>" type="submit"><?= escape($title) ?></button>
                    </form>
                </section>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <section class="panel report-filter">
        <form method="get" class="date-filter">
            <label>From <input type="date" name="from" value="<?= escape($from) ?>" required></label>
            <label>To <input type="date" name="to" value="<?= escape($to) ?>" required></label>
            <button type="submit">Apply dates</button>
        </form>
    </section>
    <section class="panel recent-panel">
        <div class="panel-heading"><div><p class="eyebrow">AUDIT HISTORY</p><h2>Transaction ledger</h2></div><span class="muted">Showing up to 500 movements</span></div>
        <?php if ($transactions === []): ?>
            <p class="empty">No stock movements were recorded in this period.</p>
        <?php else: ?>
            <div class="table-wrap"><table>
                <thead><tr><th>Date</th><th>Product</th><th>Category</th><th>Movement</th><th>Quantity</th><th>Balance</th><th>Reason</th><th>Responsible user</th></tr></thead>
                <tbody><?php foreach ($transactions as $transaction): ?>
                    <tr><td><?= escape((new DateTimeImmutable($transaction['created_at']))->format('d M Y H:i')) ?></td>
                        <td class="item-name"><?= escape($transaction['name']) ?></td><td><?= escape($transaction['category']) ?></td>
                        <td><span class="badge <?= $transaction['transaction_type'] === 'stock_in' ? 'badge-good' : 'badge-low' ?>"><?= $transaction['transaction_type'] === 'stock_in' ? 'Stock in' : 'Stock out' ?></span></td>
                        <td><?= (int) $transaction['quantity'] ?> <?= escape($transaction['unit']) ?></td>
                        <td><?= (int) $transaction['before_quantity'] ?> &rarr; <?= (int) $transaction['after_quantity'] ?></td>
                        <td><?= escape($transaction['reason']) ?></td><td><?= escape($transaction['created_by']) ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>
</main>
</body>
</html>

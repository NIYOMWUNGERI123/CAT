<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/InventoryRepository.php';
requireLogin();

function reportDate(string $key, string $fallback): ?string
{
    $value = $_GET[$key] ?? $fallback;
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        return null;
    }
    [$year, $month, $day] = array_map('intval', explode('-', $value));
    return checkdate($month, $day, $year) ? $value : null;
}

$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$monthStart = (new DateTimeImmutable('first day of this month'))->format('Y-m-d');
$from = reportDate('from', $monthStart);
$to = reportDate('to', $today);
if ($from === null || $to === null || $from > $to) {
    http_response_code(400);
    exit('Use valid dates and ensure the start date is not after the end date.');
}

$repository = new InventoryRepository(database());
$summary = $repository->transactionSummary($from, $to);
$transactions = $repository->transactions($from, $to, 500);

if (isset($_GET['format']) && $_GET['format'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fieldstock-stock-report.csv"');
    $output = fopen('php://output', 'wb');
    if ($output === false) {
        throw new RuntimeException('Unable to open the report output stream.');
    }
    fputcsv($output, [
        'Date and time',
        'Product',
        'Category',
        'Movement',
        'Quantity',
        'Balance before',
        'Balance after',
        'Reason',
        'Recorded by',
    ]);
    foreach ($transactions as $transaction) {
        $cells = [
            $transaction['created_at'],
            $transaction['name'],
            $transaction['category'],
            $transaction['transaction_type'],
            $transaction['quantity'],
            $transaction['before_quantity'],
            $transaction['after_quantity'],
            $transaction['reason'],
            $transaction['created_by'],
        ];
        foreach ($cells as &$cell) {
            $cell = (string) $cell;
            if (preg_match('/^[\s]*[=+\-@]/u', $cell) === 1) {
                $cell = "'" . $cell;
            }
        }
        unset($cell);
        fputcsv($output, $cells);
    }
    fclose($output);
    exit;
}

$downloadUrl = '/reports.php?' . http_build_query([
    'from' => $from,
    'to' => $to,
    'format' => 'csv',
]);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Stock reports | AgroStock</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="/">AgroStock<span> / FARM OPERATIONS</span></a>
    <nav class="topbar-actions" aria-label="Main navigation">
        <a class="nav-link" href="/">Dashboard</a>
        <form method="post" action="/logout.php">
            <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
            <button class="button-quiet" type="submit">Sign out</button>
        </form>
    </nav>
</header>
<main class="layout">
    <section class="intro">
        <div>
            <p class="eyebrow">INVENTORY AUDIT</p>
            <h1>Stock movement report</h1>
            <p class="muted">Review receipts and issues for a selected period.</p>
        </div>
        <a class="button-secondary export-link" href="<?= escape($downloadUrl) ?>">Download CSV</a>
    </section>

    <section class="panel report-filter">
        <form method="get" class="date-filter">
            <label>From <input type="date" name="from" value="<?= escape($from) ?>" required></label>
            <label>To <input type="date" name="to" value="<?= escape($to) ?>" required></label>
            <button type="submit">Apply dates</button>
        </form>
    </section>

    <section class="metric-grid" aria-label="Report totals">
        <article class="metric-card"><span>Movements</span><strong><?= $summary['transaction_count'] ?></strong></article>
        <article class="metric-card"><span>Stock received</span><strong><?= $summary['stock_in_count'] ?></strong></article>
        <article class="metric-card"><span>Stock issued</span><strong><?= $summary['stock_out_count'] ?></strong></article>
        <article class="metric-card"><span>Rows shown</span><strong><?= count($transactions) ?></strong></article>
    </section>

    <section class="panel recent-panel">
        <div class="panel-heading">
            <div><p class="eyebrow">FROM <?= escape($from) ?> TO <?= escape($to) ?></p><h2>Transaction ledger</h2></div>
            <span class="muted">Showing up to 500 movements</span>
        </div>
        <?php if ($transactions === []): ?>
            <p class="empty">No stock movements were recorded in this period.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Date</th><th>Product</th><th>Category</th><th>Movement</th><th>Quantity</th><th>Balance</th><th>Reason</th><th>Recorded by</th></tr></thead>
                    <tbody>
                    <?php foreach ($transactions as $transaction): ?>
                        <tr>
                            <td><?= escape((new DateTimeImmutable($transaction['created_at']))->format('d M Y H:i')) ?></td>
                            <td class="item-name"><?= escape($transaction['name']) ?></td>
                            <td><?= escape($transaction['category']) ?></td>
                            <td><span class="badge <?= $transaction['transaction_type'] === 'stock_in' ? 'badge-good' : 'badge-low' ?>"><?= $transaction['transaction_type'] === 'stock_in' ? 'Stock in' : 'Stock out' ?></span></td>
                            <td><?= (int) $transaction['quantity'] ?> <?= escape($transaction['unit']) ?></td>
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
    <footer>AgroStock &middot; Stock reports include the selected dates, inclusive.</footer>
</main>
</body>
</html>

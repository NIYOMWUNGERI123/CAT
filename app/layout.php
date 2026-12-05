<?php
declare(strict_types=1);

function renderHeader(string $active): void
{
    $links = [
        'dashboard' => ['/', 'Dashboard'],
        'inventory' => ['/inventory.php', 'Inventory'],
        'movements' => ['/movements.php', 'Stock movements'],
        'categories' => ['/categories.php', 'Categories'],
        'suppliers' => ['/suppliers.php', 'Suppliers'],
        'reports' => ['/reports.php', 'Reports'],
    ];
    ?>
    <header class="topbar">
        <a class="brand" href="/">AgroStock<span> / FARM OPERATIONS</span></a>
        <nav class="main-nav" aria-label="Main navigation">
            <?php foreach ($links as $key => [$url, $label]): ?>
                <a class="nav-link<?= $key === $active ? ' active' : '' ?>"
                   href="<?= escape($url) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= escape($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="topbar-actions">
            <span class="user-badge"><?= escape(currentUsername()) ?> · <?= escape(ucfirst(currentRole() ?? '')) ?></span>
            <form method="post" action="/logout.php">
                <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                <button class="button-quiet" type="submit">Sign out</button>
            </form>
        </div>
    </header>
    <?php
}

<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/InventoryRepository.php';
require_once __DIR__ . '/../app/layout.php';
requireLogin();

$repository = new InventoryRepository(database());
$categories = $repository->categories();
$suppliers = $repository->suppliers();
$error = '';
$success = '';
$postedEditId = false;
$formValues = [
    'sku' => '',
    'name' => '',
    'category' => $categories[0]['name'] ?? '',
    'description' => '',
    'unit' => '',
    'purchase_price' => '0.00',
    'selling_price' => '0.00',
    'supplier_id' => '',
    'expiry_date' => '',
    'reorder_level' => '0',
    'quantity' => '0',
];

$readPost = static function (string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
};
$readInteger = static function (string $value, int $minimum = 0): int|false {
    $integer = filter_var($value, FILTER_VALIDATE_INT);
    return $integer === false || $integer < $minimum || $integer > 4294967295
        ? false
        : $integer;
};
$readPrice = static function (string $value): string|false {
    if (!preg_match('/\A(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?\z/D', $value)) {
        return false;
    }
    [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
    return $whole . '.' . str_pad($fraction, 2, '0');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    requireWriteAccess();
    $action = $readPost('action');
    $id = $readInteger($readPost('id'), 1);

    if ($action === 'delete' || $action === 'archive') {
        if ($id === false) {
            $error = 'Choose a valid product.';
        } elseif ($action === 'delete') {
            if ($repository->deleteItem($id)) {
                header('Location: /inventory.php?deleted=1');
                exit;
            }
            $error = 'Products with stock or movement history cannot be deleted. Set stock to zero and archive the product to preserve its audit trail.';
        } elseif ($repository->archive($id)) {
            header('Location: /inventory.php?archived=1');
            exit;
        } else {
            $error = 'Only active products with zero stock can be archived.';
        }
    } elseif ($action === 'add' || $action === 'edit') {
        if ($action === 'edit') {
            $postedEditId = $id;
        }
        $formValues = [
            'sku' => $readPost('sku'),
            'name' => $readPost('name'),
            'category' => $readPost('category'),
            'description' => $readPost('description'),
            'unit' => $readPost('unit'),
            'purchase_price' => $readPost('purchase_price'),
            'selling_price' => $readPost('selling_price'),
            'supplier_id' => $readPost('supplier_id'),
            'expiry_date' => $readPost('expiry_date'),
            'reorder_level' => $readPost('reorder_level'),
            'quantity' => $readPost('quantity'),
        ];
        $quantity = $readInteger($formValues['quantity']);
        $reorderLevel = $readInteger($formValues['reorder_level']);
        $purchasePrice = $readPrice($formValues['purchase_price']);
        $sellingPrice = $readPrice($formValues['selling_price']);
        $supplierId = $formValues['supplier_id'] === ''
            ? null
            : $readInteger($formValues['supplier_id'], 1);
        $expiryDate = $formValues['expiry_date'];
        $validExpiry = $expiryDate === ''
            || (preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $expiryDate)
                && checkdate((int) substr($expiryDate, 5, 2), (int) substr($expiryDate, 8, 2), (int) substr($expiryDate, 0, 4)));
        $categoryNames = array_column($categories, 'name');
        $supplierIds = array_map('intval', array_column($suppliers, 'id'));
        if ($action === 'edit' && $id === false) {
            $error = 'Choose a valid product to edit.';
        } elseif (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._\/-]{0,63}\z/D', $formValues['sku'])
            || $formValues['name'] === '' || strlen($formValues['name']) > 120
            || !in_array($formValues['category'], $categoryNames, true)
            || strlen($formValues['description']) > 5000
            || $formValues['unit'] === '' || strlen($formValues['unit']) > 24
            || $purchasePrice === false || $sellingPrice === false
            || ($formValues['supplier_id'] !== '' && ($supplierId === false || !in_array($supplierId, $supplierIds, true)))
            || !$validExpiry || $reorderLevel === false
            || ($action === 'add' && $quantity === false)) {
            $error = 'Enter a valid SKU, product name, category, unit, prices, minimum stock and optional supplier/expiry date.';
        } else {
            $item = [
                'sku' => $formValues['sku'],
                'name' => $formValues['name'],
                'category' => $formValues['category'],
                'description' => $formValues['description'],
                'unit' => $formValues['unit'],
                'purchase_price' => $purchasePrice,
                'selling_price' => $sellingPrice,
                'supplier_id' => $supplierId,
                'expiry_date' => $expiryDate === '' ? null : $expiryDate,
                'reorder_level' => $reorderLevel,
            ];
            if ($action === 'add') {
                if ($repository->addItem($item, $quantity, currentUsername())) {
                    header('Location: /inventory.php?saved=1');
                    exit;
                }
                $error = 'The SKU or product name is already in use, or a selected reference is no longer available.';
            } elseif ($repository->updateItem($id, $item)) {
                header('Location: /inventory.php?edited=1');
                exit;
            } else {
                $error = 'The SKU or product name is already in use, or the product is no longer active.';
            }
        }
    } else {
        http_response_code(400);
        $error = 'Unsupported inventory action.';
    }
}

$query = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$selectedCategory = isset($_GET['category']) && is_string($_GET['category'])
    ? trim($_GET['category'])
    : '';
if ($selectedCategory !== '' && !in_array($selectedCategory, array_column($categories, 'name'), true)) {
    $selectedCategory = '';
}
$items = $repository->all($query, $selectedCategory);
$editId = isset($_GET['edit']) && is_string($_GET['edit'])
    ? filter_var($_GET['edit'], FILTER_VALIDATE_INT)
    : false;
$selectedEditId = $editId !== false && $editId > 0 ? $editId : $postedEditId;
$editing = isAdmin() && $selectedEditId !== false && $selectedEditId > 0
    ? $repository->item($selectedEditId)
    : false;
if ($editing !== false && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    foreach ($formValues as $key => $_) {
        $formValues[$key] = (string) ($editing[$key] ?? '');
    }
    $formValues['quantity'] = '0';
}
if (isset($_GET['saved'])) {
    $success = 'Product added; any opening stock was recorded in the ledger.';
} elseif (isset($_GET['edited'])) {
    $success = 'Product details updated.';
} elseif (isset($_GET['deleted'])) {
    $success = 'Product deleted; it had no stock or movement history.';
} elseif (isset($_GET['archived'])) {
    $success = 'Zero-stock product archived; its movement history was retained.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inventory | AgroStock</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
<?php renderHeader('inventory'); ?>
<main class="layout">
    <section class="intro">
        <div><p class="eyebrow">PRODUCT MANAGEMENT</p><h1>Inventory</h1>
            <p class="muted">Search, filter and maintain agricultural products.</p></div>
        <span class="summary"><span>Products shown</span><strong><?= count($items) ?></strong></span>
    </section>
    <?php if (isReadOnlyDemo()): ?><p class="demo-banner" role="status">Trainer access is read-only. You can review inventory; changes are disabled.</p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert" role="alert"><?= escape($error) ?></p><?php endif; ?>
    <?php if ($success !== ''): ?><p class="success" role="status"><?= escape($success) ?></p><?php endif; ?>

    <section class="panel inventory-filters">
        <form method="get" class="filter-form">
            <label>Search products
                <input name="q" value="<?= escape($query) ?>" placeholder="Name, SKU or description">
            </label>
            <label>Category
                <select name="category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= escape($category['name']) ?>" <?= $selectedCategory === $category['name'] ? 'selected' : '' ?>><?= escape($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit">Apply filters</button>
            <a class="button-secondary button-link-reset" href="/inventory.php">Clear</a>
        </form>
    </section>

    <section class="panel inventory-table-panel">
        <div class="panel-heading"><div><p class="eyebrow">LIVE STOCK</p><h2>Products</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>SKU / Product</th><th>Category</th><th>Quantity</th><th>Minimum</th><th>Price</th><th>Supplier</th><th>Expiry</th><?php if (isAdmin()): ?><th>Actions</th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($items as $item): $low = (int) $item['quantity'] <= (int) $item['reorder_level']; ?>
                    <tr>
                        <td class="item-name" data-product-id="<?= (int) $item['id'] ?>" data-sku="<?= escape($item['sku']) ?>"><?= escape($item['name']) ?><small><?= escape($item['sku']) ?> · <?= escape($item['unit']) ?></small></td>
                        <td><?= escape($item['category']) ?></td>
                        <td><strong><?= (int) $item['quantity'] ?></strong> <?= escape($item['unit']) ?><br><span class="badge <?= $low ? 'badge-low' : 'badge-good' ?>"><?= $low ? 'Low stock' : 'In stock' ?></span></td>
                        <td><?= (int) $item['reorder_level'] ?> <?= escape($item['unit']) ?></td>
                        <td>Buy <?= number_format((float) $item['purchase_price'], 2) ?><br>Sell <?= number_format((float) $item['selling_price'], 2) ?></td>
                        <td><?= escape($item['supplier_name'] ?? '—') ?></td>
                        <td><?= escape($item['expiry_date'] ?? '—') ?></td>
                        <?php if (isAdmin()): ?>
                            <td class="action-cell">
                                <a class="small-action" href="/inventory.php?edit=<?= (int) $item['id'] ?>">Edit</a>
                                <?php if ((int) $item['quantity'] === 0 && (int) $item['movement_count'] === 0): ?>
                                    <form method="post" onsubmit="return confirm('Permanently delete this zero-stock product with no movement history?')">
                                        <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <button class="button-danger small-action" type="submit">Delete</button>
                                    </form>
                                <?php elseif ((int) $item['quantity'] === 0): ?>
                                    <form method="post" onsubmit="return confirm('Archive this zero-stock product and retain its movement history?')">
                                        <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="archive">
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <button class="button-secondary small-action" type="submit">Archive</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if ($items === []): ?><tr><td colspan="<?= isAdmin() ? 8 : 7 ?>" class="empty">No products match these filters.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if (isAdmin()): ?>
        <section class="panel product-form-panel" id="product-form">
            <div class="panel-heading">
                <div><p class="eyebrow"><?= $editing !== false ? 'UPDATE CATALOG' : 'PRODUCT CATALOG' ?></p>
                    <h2><?= $editing !== false ? 'Edit product' : 'Add a product' ?></h2></div>
                <?php if ($editing !== false): ?><a class="button-secondary button-link-reset" href="/inventory.php">Cancel edit</a><?php endif; ?>
            </div>
            <form method="post" class="product-form">
                <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                <input type="hidden" name="action" value="<?= $editing !== false ? 'edit' : 'add' ?>">
                <?php if ($editing !== false): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
                <label>Product name <input name="name" maxlength="120" value="<?= escape($formValues['name']) ?>" required></label>
                <label>SKU <input name="sku" maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9._/-]{0,63}" value="<?= escape($formValues['sku']) ?>" required></label>
                <label>Category <select name="category" required>
                    <?php foreach ($categories as $category): ?><option value="<?= escape($category['name']) ?>" <?= $formValues['category'] === $category['name'] ? 'selected' : '' ?>><?= escape($category['name']) ?></option><?php endforeach; ?>
                </select></label>
                <label>Unit <input name="unit" maxlength="24" value="<?= escape($formValues['unit']) ?>" placeholder="kg, bags, units" required></label>
                <?php if ($editing === false): ?><label>Opening quantity <input name="quantity" type="number" min="0" max="4294967295" step="1" value="<?= escape($formValues['quantity']) ?>" required></label><?php endif; ?>
                <label>Minimum stock level <input name="reorder_level" type="number" min="0" max="4294967295" step="1" value="<?= escape($formValues['reorder_level']) ?>" required></label>
                <label>Purchase price <input name="purchase_price" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="<?= escape($formValues['purchase_price']) ?>" required></label>
                <label>Selling price <input name="selling_price" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="<?= escape($formValues['selling_price']) ?>" required></label>
                <label>Supplier <select name="supplier_id"><option value="">No supplier</option>
                    <?php foreach ($suppliers as $supplier): ?><option value="<?= (int) $supplier['id'] ?>" <?= (string) $formValues['supplier_id'] === (string) $supplier['id'] ? 'selected' : '' ?>><?= escape($supplier['name']) ?></option><?php endforeach; ?>
                </select></label>
                <label>Expiry date <input type="date" name="expiry_date" value="<?= escape($formValues['expiry_date']) ?>"></label>
                <label class="wide-field">Description <textarea name="description" rows="3" maxlength="5000"><?= escape($formValues['description']) ?></textarea></label>
                <div class="wide-field"><button type="submit"><?= $editing !== false ? 'Save product changes' : 'Add product' ?></button>
                    <p class="form-hint">Opening stock is added to the auditable stock movement ledger.</p></div>
            </form>
        </section>
    <?php endif; ?>
</main>
</body>
</html>

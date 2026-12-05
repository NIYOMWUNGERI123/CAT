<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/InventoryRepository.php';
require_once __DIR__ . '/../app/layout.php';
requireLogin();

$repository = new InventoryRepository(database());
$error = '';
$success = '';
$form = ['name' => '', 'contact_name' => '', 'email' => '', 'phone' => '', 'address' => ''];
$readPost = static function (string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    requireWriteAccess();
    $action = $readPost('action');
    $id = filter_var($readPost('id'), FILTER_VALIDATE_INT);
    if ($action === 'delete') {
        if ($id === false || $id < 1) {
            $error = 'Choose a valid supplier.';
        } elseif ($repository->deleteSupplier($id)) {
            header('Location: /suppliers.php?deleted=1');
            exit;
        } else {
            $error = 'That supplier could not be found.';
        }
    } elseif ($action === 'add' || $action === 'edit') {
        foreach (array_keys($form) as $key) {
            $form[$key] = $readPost($key);
        }
        if ($form['name'] === '' || strlen($form['name']) > 120
            || strlen($form['contact_name']) > 120 || strlen($form['email']) > 190
            || ($form['email'] !== '' && !filter_var($form['email'], FILTER_VALIDATE_EMAIL))
            || strlen($form['phone']) > 40 || strlen($form['address']) > 255) {
            $error = 'Enter a supplier name and valid contact details within the field limits.';
        } elseif ($action === 'add' && $repository->addSupplier($form)) {
            header('Location: /suppliers.php?saved=1');
            exit;
        } elseif ($action === 'edit' && $id !== false && $id > 0 && $repository->updateSupplier($id, $form)) {
            header('Location: /suppliers.php?edited=1');
            exit;
        } else {
            $error = 'That supplier name already exists or the selected supplier is unavailable.';
        }
    } else {
        http_response_code(400);
        $error = 'Unsupported supplier action.';
    }
}

$suppliers = $repository->suppliers();
if (isset($_GET['saved'])) {
    $success = 'Supplier added.';
} elseif (isset($_GET['edited'])) {
    $success = 'Supplier details updated.';
} elseif (isset($_GET['deleted'])) {
    $success = 'Supplier deleted; linked products remain and their supplier has been cleared.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Suppliers | AgroStock</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
<?php renderHeader('suppliers'); ?>
<main class="layout">
    <section class="intro"><div><p class="eyebrow">PROCUREMENT CONTACTS</p><h1>Suppliers</h1>
        <p class="muted">Maintain contact details for farms, distributors and equipment vendors.</p></div></section>
    <?php if (isReadOnlyDemo()): ?><p class="demo-banner" role="status">Trainer access is read-only. You can review suppliers; changes are disabled.</p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert" role="alert"><?= escape($error) ?></p><?php endif; ?>
    <?php if ($success !== ''): ?><p class="success" role="status"><?= escape($success) ?></p><?php endif; ?>
    <?php if (isAdmin()): ?>
        <section class="panel supplier-create-panel"><div class="panel-heading"><div><p class="eyebrow">CONTACT DIRECTORY</p><h2>Add supplier</h2></div></div>
            <form method="post" class="supplier-form">
                <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                <input type="hidden" name="action" value="add">
                <label>Supplier name <input name="name" maxlength="120" required></label>
                <label>Contact name <input name="contact_name" maxlength="120"></label>
                <label>Email <input type="email" name="email" maxlength="190"></label>
                <label>Phone <input name="phone" maxlength="40"></label>
                <label class="wide-field">Address <input name="address" maxlength="255"></label>
                <button type="submit">Add supplier</button>
            </form>
        </section>
    <?php endif; ?>
    <section class="panel recent-panel"><div class="panel-heading"><div><p class="eyebrow">SUPPLIER DIRECTORY</p><h2>Current suppliers</h2></div></div>
        <?php if ($suppliers === []): ?><p class="empty">No suppliers have been added.</p><?php else: ?>
            <div class="table-wrap"><table><thead><tr><th>Name / Contact</th><th>Email</th><th>Phone</th><th>Address</th><th>Products</th><?php if (isAdmin()): ?><th>Actions</th><?php endif; ?></tr></thead>
                <tbody><?php foreach ($suppliers as $supplier): ?>
                    <tr data-supplier-id="<?= (int) $supplier['id'] ?>"><td class="item-name"><?= escape($supplier['name']) ?><small><?= escape($supplier['contact_name']) ?></small></td>
                        <td><?= escape($supplier['email'] ?: '—') ?></td><td><?= escape($supplier['phone'] ?: '—') ?></td>
                        <td><?= escape($supplier['address'] ?: '—') ?></td><td><?= (int) $supplier['product_count'] ?></td>
                        <?php if (isAdmin()): ?><td class="action-cell">
                            <details class="inline-edit"><summary>Edit</summary>
                                <form method="post" class="supplier-form supplier-edit-form">
                                    <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="edit">
                                    <input type="hidden" name="id" value="<?= (int) $supplier['id'] ?>">
                                    <label>Name <input name="name" maxlength="120" value="<?= escape($supplier['name']) ?>" required></label>
                                    <label>Contact <input name="contact_name" maxlength="120" value="<?= escape($supplier['contact_name']) ?>"></label>
                                    <label>Email <input type="email" name="email" maxlength="190" value="<?= escape($supplier['email']) ?>"></label>
                                    <label>Phone <input name="phone" maxlength="40" value="<?= escape($supplier['phone']) ?>"></label>
                                    <label class="wide-field">Address <input name="address" maxlength="255" value="<?= escape($supplier['address']) ?>"></label>
                                    <button class="button-secondary" type="submit">Save</button>
                                </form>
                            </details>
                            <form method="post" onsubmit="return confirm('Delete this supplier? Linked products will be kept without a supplier.')">
                                <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $supplier['id'] ?>">
                                <button class="button-danger small-action" type="submit">Delete</button>
                            </form>
                        </td><?php endif; ?>
                    </tr>
                <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>
</main>
</body>
</html>

<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/InventoryRepository.php';
require_once __DIR__ . '/../app/layout.php';
requireLogin();

$repository = new InventoryRepository(database());
$error = '';
$success = '';
$value = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    requireWriteAccess();
    $action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';
    $id = isset($_POST['id']) && is_string($_POST['id'])
        ? filter_var($_POST['id'], FILTER_VALIDATE_INT)
        : false;
    $value = isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '';
    if ($action === 'delete') {
        if ($id === false || $id < 1) {
            $error = 'Choose a valid category.';
        } elseif ($repository->deleteCategory($id)) {
            header('Location: /categories.php?deleted=1');
            exit;
        } else {
            $error = 'This category is assigned to products or could not be found; it cannot be deleted safely.';
        }
    } elseif (in_array($action, ['add', 'edit'], true)) {
        if ($value === '' || strlen($value) > 80) {
            $error = 'Category names must contain 1-80 characters.';
        } elseif ($action === 'add' && $repository->addCategory($value)) {
            header('Location: /categories.php?saved=1');
            exit;
        } elseif ($action === 'edit' && $id !== false && $id > 0 && $repository->updateCategory($id, $value)) {
            header('Location: /categories.php?edited=1');
            exit;
        } else {
            $error = 'That category name already exists or the selected category is no longer available.';
        }
    } else {
        http_response_code(400);
        $error = 'Unsupported category action.';
    }
}

$categories = $repository->categories();
if (isset($_GET['saved'])) {
    $success = 'Category added.';
} elseif (isset($_GET['edited'])) {
    $success = 'Category updated; assigned products were updated safely.';
} elseif (isset($_GET['deleted'])) {
    $success = 'Unused category deleted.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Categories | AgroStock</title>
    <link rel="stylesheet" href="/styles.css">
</head>
<body>
<?php renderHeader('categories'); ?>
<main class="layout">
    <section class="intro"><div><p class="eyebrow">PRODUCT CLASSIFICATION</p><h1>Categories</h1>
        <p class="muted">Group products by agricultural supply type.</p></div></section>
    <?php if (isReadOnlyDemo()): ?><p class="demo-banner" role="status">Trainer access is read-only. You can review categories; changes are disabled.</p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert" role="alert"><?= escape($error) ?></p><?php endif; ?>
    <?php if ($success !== ''): ?><p class="success" role="status"><?= escape($success) ?></p><?php endif; ?>
    <?php if (isAdmin()): ?>
        <section class="panel category-create-panel"><div class="panel-heading"><div><p class="eyebrow">CATALOG SETTINGS</p><h2>Add category</h2></div></div>
            <form method="post" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                <input type="hidden" name="action" value="add">
                <label>Category name <input name="name" maxlength="80" value="<?= escape($value) ?>" required></label>
                <button type="submit">Add category</button>
            </form>
        </section>
    <?php endif; ?>
    <section class="panel recent-panel"><div class="panel-heading"><div><p class="eyebrow">CURRENT SETUP</p><h2>Product categories</h2></div></div>
        <div class="table-wrap"><table><thead><tr><th>Category</th><th>Products</th><?php if (isAdmin()): ?><th>Actions</th><?php endif; ?></tr></thead>
            <tbody><?php foreach ($categories as $category): ?>
                <tr data-category-id="<?= (int) $category['id'] ?>"><td class="item-name"><?= escape($category['name']) ?></td><td><?= (int) $category['product_count'] ?></td>
                    <?php if (isAdmin()): ?><td class="action-cell">
                        <details class="inline-edit"><summary>Edit</summary>
                            <form method="post" class="inline-form">
                                <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                                <input type="hidden" name="action" value="edit">
                                <input type="hidden" name="id" value="<?= (int) $category['id'] ?>">
                                <label class="sr-only">Category name <input name="name" maxlength="80" value="<?= escape($category['name']) ?>" required></label>
                                <button class="button-secondary" type="submit">Save</button>
                            </form>
                        </details>
                        <?php if ((int) $category['product_count'] === 0): ?>
                            <form method="post" onsubmit="return confirm('Delete this unused category?')">
                                <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $category['id'] ?>">
                                <button class="button-danger small-action" type="submit">Delete</button>
                            </form>
                        <?php endif; ?>
                    </td><?php endif; ?>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>
</main>
</body>
</html>

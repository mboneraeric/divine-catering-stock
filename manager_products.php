<?php
require_once __DIR__ . '/auth.php';
requireRole('stock_manager');

$pdo->exec("SET time_zone = 'SYSTEM'");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name     = trim($_POST['name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $unit     = trim($_POST['unit'] ?? 'pcs') ?: 'pcs';
        $qty      = max(1, (int)($_POST['quantity'] ?? 0));

        if ($name === '') {
            flash('error', 'Product name is required.');
        } else {
            $pdo->prepare("INSERT INTO products (name, category, quantity, initial_quantity, unit)
                VALUES (?,?,?,?,?)")
                ->execute([$name, $category, $qty, $qty, $unit]);
            $newId = (int)$pdo->lastInsertId();

            $pdo->prepare("INSERT INTO stock_movements (product_id, change_qty, type, reason, ref_type, ref_id, user_id)
                VALUES (?, ?, 'IN', 'Initial stock added', 'manual_add', ?, ?)")
                ->execute([$newId, $qty, $newId, $currentUser['id']]);

            notifyAdmins($pdo, "Stock Manager added new product '$name' with $qty $unit.");
            flash('success', "Product '$name' added with $qty $unit.");
        }
    } elseif ($action === 'restock') {
        $id  = (int)($_POST['id'] ?? 0);
        $qty = max(1, (int)($_POST['quantity'] ?? 0));

        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $p = $stmt->fetch();

        if ($p) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE products
                               SET quantity = quantity + ?,
                                   initial_quantity = GREATEST(initial_quantity, quantity + ?)
                               WHERE id = ?")
                    ->execute([$qty, $qty, $id]);

                $pdo->prepare("INSERT INTO stock_movements (product_id, change_qty, type, reason, ref_type, ref_id, user_id)
                    VALUES (?, ?, 'IN', 'Manual restock', 'manual_restock', ?, ?)")
                    ->execute([$id, $qty, $id, $currentUser['id']]);

                $pdo->commit();
                flash('success', "Added $qty {$p['unit']} to {$p['name']}.");
            } catch (Exception $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash('error', 'Restock failed: ' . $ex->getMessage());
            }
        } else {
            flash('error', 'Product not found.');
        }
    } elseif ($action === 'delete') {
        $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([(int)$_POST['id']]);
        flash('success', 'Product deleted.');
    }

    redirect('manager_products.php');
}

$products = $pdo->query("SELECT * FROM products ORDER BY name")->fetchAll();

$movements = $pdo->query("SELECT sm.*, p.name AS product, u.full_name AS user_name
    FROM stock_movements sm
    JOIN products p ON p.id = sm.product_id
    LEFT JOIN users u ON u.id = sm.user_id
    ORDER BY sm.created_at DESC LIMIT 15")->fetchAll();

$lowStockCount = 0;
foreach ($products as $p) {
    if (isLowStock((int)$p['quantity'], (int)$p['initial_quantity'])) $lowStockCount++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Products &amp; Stock — StockHub</title>
<?= pageCss() ?>
</head>
<body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar">
      <h1>Products &amp; Stock</h1>
      <div class="user-chip">👤 <?= e($currentUser['full_name']) ?></div>
    </div>

    <?php if ($m = flash('success')): ?><div class="alert alert-success">✅ <?= e($m) ?></div><?php endif; ?>
    <?php while ($m = flash('error')): ?><div class="alert alert-error">⚠️ <?= e($m) ?></div><?php endwhile; ?>

    <div class="alert alert-info">
      🔴 Products highlighted in <strong>red</strong> have reached half their initial quantity.
      <?php if ($lowStockCount > 0): ?>
        &nbsp;·&nbsp; <strong><?= $lowStockCount ?></strong> item(s) need restocking.
      <?php endif; ?>
    </div>

    <div class="panel">
      <h2>Add New Product</h2>
      <form method="POST" autocomplete="off">
        <input type="hidden" name="action" value="add">
        <div class="form-row">
          <div class="form-group"><label>Product Name *</label><input name="name" required placeholder="e.g. A4 Paper"></div>
          <div class="form-group"><label>Category</label><input name="category" placeholder="e.g. Office"></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label>Initial Quantity *</label><input type="number" name="quantity" min="1" required></div>
          <div class="form-group"><label>Unit</label><input name="unit" placeholder="pcs / kg / box"></div>
        </div>
        <button class="btn btn-primary">Add Product</button>
      </form>
    </div>

    <div class="panel">
      <h2>Stock List (<?= count($products) ?>)</h2>
      <table>
        <thead>
          <tr><th>Product</th><th>Category</th><th>Qty</th><th>Initial</th><th>Unit</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($products as $p):
          $low = isLowStock((int)$p['quantity'], (int)$p['initial_quantity']); ?>
          <tr class="<?= $low ? 'row-danger' : '' ?>">
            <td><strong><?= e($p['name']) ?></strong></td>
            <td><?= e($p['category'] ?: '—') ?></td>
            <td><?= (int)$p['quantity'] ?></td>
            <td><?= (int)$p['initial_quantity'] ?></td>
            <td><?= e($p['unit']) ?></td>
            <td><?= $low ? '⚠️ LOW STOCK' : '✅ OK' ?></td>
            <td>
              <form method="POST" style="display:inline;gap:4px">
                <input type="hidden" name="action" value="restock">
                <input type="hidden" name="id" value="<?= $p['id'] ?>">
                <input type="number" name="quantity" min="1" placeholder="Qty"
                       style="width:70px;padding:5px;border:1px solid #cbd5e1;border-radius:6px" required>
                <button class="btn btn-sm btn-success">Restock</button>
              </form>
              <form method="POST" style="display:inline" onsubmit="return confirm('Delete product <?= e(addslashes($p['name'])) ?>?')">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $p['id'] ?>">
                <button class="btn btn-sm btn-danger">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; if (!$products): ?>
          <tr><td colspan="7" style="text-align:center;color:#94a3b8">No products yet. Add your first product above.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="panel">
      <h2>Recent Stock Movements</h2>
      <table>
        <thead>
          <tr><th>Date</th><th>Product</th><th>Change</th><th>Type</th><th>Reason</th><th>By</th></tr>
        </thead>
        <tbody>
        <?php foreach ($movements as $mv): ?>
          <tr>
            <td><?= e(substr($mv['created_at'], 0, 16)) ?></td>
            <td><?= e($mv['product']) ?></td>
            <td style="font-weight:700;color:<?= $mv['change_qty'] >= 0 ? '#059669' : '#dc2626' ?>">
              <?= $mv['change_qty'] >= 0 ? '+' : '' ?><?= (int)$mv['change_qty'] ?>
            </td>
            <td>
              <span class="badge badge-<?= $mv['type'] === 'IN' ? 'approved' : 'rejected' ?>">
                <?= e($mv['type']) ?>
              </span>
            </td>
            <td><?= e($mv['reason']) ?></td>
            <td><?= e($mv['user_name'] ?? '—') ?></td>
          </tr>
        <?php endforeach; if (!$movements): ?>
          <tr><td colspan="6" style="text-align:center;color:#94a3b8">No movements yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body>
</html>
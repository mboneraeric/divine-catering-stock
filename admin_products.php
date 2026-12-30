<?php
require_once __DIR__ . '/auth.php';
requireRole('admin');
$products = $pdo->query("SELECT * FROM products ORDER BY name")->fetchAll();
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Products</title>
<?= pageCss() ?></head><body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar"><h1>Products & Stock</h1></div>
    <div class="alert alert-info">
      🔴 Products highlighted in <strong>red</strong> have reached half their initial quantity and need reordering.
      <br><small>Stock management is handled by the Stock Manager.</small>
    </div>
    <div class="panel">
      <h2>Available Stock List (<?= count($products) ?>)</h2>
      <table>
        <thead>
          <tr><th>Product</th><th>Category</th><th>Quantity</th><th>Initial</th><th>Unit</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php foreach ($products as $p):
          $low = isLowStock($p['quantity'], $p['initial_quantity']); ?>
          <tr class="<?= $low ? 'row-danger' : '' ?>">
            <td><strong><?= e($p['name']) ?></strong></td>
            <td><?= e($p['category']) ?></td>
            <td><?= $p['quantity'] ?></td>
            <td><?= $p['initial_quantity'] ?></td>
            <td><?= e($p['unit']) ?></td>
            <td><?= $low ? '⚠️ LOW STOCK' : '✅ OK' ?></td>
          </tr>
        <?php endforeach; if (!$products): ?>
          <tr><td colspan="6">No products yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body></html>
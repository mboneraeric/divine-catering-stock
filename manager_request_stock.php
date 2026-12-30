<?php
require_once __DIR__ . '/auth.php';
requireRole('stock_manager');

$pdo->exec("SET time_zone = 'SYSTEM'");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $productId   = (int)($_POST['product_id'] ?? 0);
    $newName     = trim($_POST['product_name'] ?? '');
    $newCategory = trim($_POST['category'] ?? '');
    $newUnit     = trim($_POST['unit'] ?? 'pcs');
    $quantity    = (int)($_POST['quantity'] ?? 0);
    $note        = trim($_POST['note'] ?? '');

    $errors = [];

    if ($quantity < 1) $errors[] = 'Quantity must be at least 1.';

    $productName = '';
    $unit        = $newUnit ?: 'pcs';

    if ($productId > 0) {
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$productId]);
        $p = $stmt->fetch();
        if (!$p) {
            $errors[] = 'Selected product was not found.';
        } else {
            $productName = $p['name'];
            $unit        = $p['unit'] ?: 'pcs';
        }
    } else {
        if ($newName === '') {
            $errors[] = 'Please select an existing product or enter a new product name.';
        } else {
            $productName = $newName;
        }
    }

    if ($errors) {
        foreach ($errors as $err) flash('error', $err);
    } else {
        $stmt = $pdo->prepare("INSERT INTO stock_requests
            (manager_id, product_id, product_name, quantity, unit, note, status)
            VALUES (?, ?, ?, ?, ?, ?, 'pending')");
        $stmt->execute([
            $currentUser['id'],
            $productId > 0 ? $productId : null,
            $productName,
            $quantity,
            $unit,
            $note ?: null
        ]);
        $reqId = (int)$pdo->lastInsertId();

        notifyAdmins($pdo,
            "Stock Manager {$currentUser['full_name']} requested $quantity $unit of $productName (restock request #$reqId)."
        );

        flash('success', "Restock request #$reqId sent to Admin for approval.");
    }

    redirect('manager_request_stock.php');
}

/* Products for dropdown */
$products = $pdo->query("SELECT * FROM products ORDER BY name")->fetchAll();

/* My restock requests */
$myRequests = $pdo->query("SELECT * FROM stock_requests
    WHERE manager_id = " . (int)$currentUser['id'] . "
    ORDER BY created_at DESC LIMIT 20")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Request New Stock — StockHub</title>
<?= pageCss() ?>
</head>
<body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar">
      <h1>Request New Stock</h1>
      <div class="user-chip">👤 <?= e($currentUser['full_name']) ?></div>
    </div>

    <?php if ($m = flash('success')): ?><div class="alert alert-success">✅ <?= e($m) ?></div><?php endif; ?>
    <?php while ($m = flash('error')): ?><div class="alert alert-error">⚠️ <?= e($m) ?></div><?php endwhile; ?>

    <div class="panel">
      <h2>Send Restock Request to Admin</h2>
      <form method="POST" autocomplete="off">
        <div class="form-group">
          <label>Choose existing product</label>
          <select name="product_id" id="productSelect" onchange="toggleNewProduct()">
            <option value="0">— New product (not in stock list) —</option>
            <?php foreach ($products as $p): ?>
              <option value="<?= $p['id'] ?>">
                <?= e($p['name']) ?> (current: <?= (int)$p['quantity'] ?> <?= e($p['unit']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div id="newProductFields" style="display:grid;grid-template-columns:2fr 1.2fr 1fr;gap:12px">
          <div class="form-group">
            <label>New product name</label>
            <input name="product_name" placeholder="e.g. Sugar 1kg">
          </div>
          <div class="form-group">
            <label>Category</label>
            <input name="category" placeholder="e.g. Groceries">
          </div>
          <div class="form-group">
            <label>Unit</label>
            <input name="unit" placeholder="pcs / kg / box" value="pcs">
          </div>
        </div>

        <div class="form-group">
          <label>Quantity to add</label>
          <input type="number" name="quantity" min="1" required placeholder="Type quantity">
        </div>
        <button class="btn btn-primary">Send Restock Request</button>
      </form>
    </div>

    <div class="panel">
      <h2>My Restock Requests</h2>
      <table>
        <thead>
          <tr><th>#</th><th>Date</th><th>Product</th><th>Qty</th><th>Status</th><th>Approved</th><th>Received</th></tr>
        </thead>
        <tbody>
        <?php foreach ($myRequests as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td><?= substr($r['created_at'], 0, 16) ?></td>
            <td><?= e($r['product_name']) ?></td>
            <td><?= (int)$r['quantity'] ?> <?= e($r['unit']) ?></td>
            <td><span class="badge badge-<?= $r['status'] === 'received' ? 'approved' : $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
            <td><?= $r['approved_at'] ? substr($r['approved_at'], 0, 16) : '—' ?></td>
            <td><?= $r['received_at'] ? substr($r['received_at'], 0, 16) : '—' ?></td>
          </tr>
        <?php endforeach; if (!$myRequests): ?>
          <tr><td colspan="7" style="text-align:center;color:#94a3b8">No restock requests yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
<script>
  function toggleNewProduct() {
    const sel = document.getElementById('productSelect').value;
    document.getElementById('newProductFields').style.display = (sel === '0') ? 'grid' : 'none';
  }
  toggleNewProduct();
</script>
</body>
</html>
<?php
require_once __DIR__ . '/auth.php';
requireRole('stock_manager');

$pdo->exec("SET time_zone = 'SYSTEM'");

/* ---------- Receive an approved restock ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'receive') {
    $id = (int)($_POST['id'] ?? 0);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT * FROM stock_requests WHERE id = ? AND status = 'approved' FOR UPDATE");
        $stmt->execute([$id]);
        $req = $stmt->fetch();

        if (!$req) throw new Exception('Restock request not found or not approved.');

        $productId = (int)$req['product_id'];
        $qty       = (int)$req['quantity'];
        $unit      = $req['unit'] ?: 'pcs';

        /* If no product_id, create the new product */
        if ($productId <= 0) {
            $pdo->prepare("INSERT INTO products (name, category, quantity, initial_quantity, unit)
                           VALUES (?, ?, ?, ?, ?)")
                ->execute([
                    $req['product_name'],
                    $_POST['category'] ?? 'Uncategorized',
                    $qty, $qty, $unit
                ]);
            $productId = (int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE stock_requests SET product_id = ? WHERE id = ?")
                ->execute([$productId, $id]);
        } else {
            $pdo->prepare("UPDATE products SET quantity = quantity + ?, initial_quantity = GREATEST(initial_quantity, quantity + ?) WHERE id = ?")
                ->execute([$qty, $qty, $productId]);
        }

        /* Record stock movement IN */
        $pdo->prepare("INSERT INTO stock_movements (product_id, change_qty, type, reason, ref_type, ref_id, user_id)
                       VALUES (?, ?, 'IN', ?, 'stock_request', ?, ?)")
            ->execute([$productId, $qty, "Restock request #$id received", $id, $currentUser['id']]);

        /* Mark received */
        $pdo->prepare("UPDATE stock_requests SET status='received', received_at=NOW() WHERE id=?")
            ->execute([$id]);

        $pdo->commit();

        notifyAdmins($pdo, "Stock Manager received $qty $unit of {$req['product_name']} (restock #$id). Stock updated.");
        flash('success', "Received $qty $unit of {$req['product_name']}. Stock updated.");
    } catch (Exception $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', 'Could not receive stock: ' . $ex->getMessage());
    }

    redirect('manager_receive_stock.php');
}

/* Approved-but-not-received restocks */
$pendingReceipts = $pdo->query("SELECT sr.*, u.full_name AS approved_by_name
    FROM stock_requests sr
    LEFT JOIN users u ON u.id = sr.approved_by
    WHERE sr.status = 'approved'
    ORDER BY sr.approved_at DESC")->fetchAll();

/* Received history */
$received = $pdo->query("SELECT sr.*, u.full_name AS approved_by_name
    FROM stock_requests sr
    LEFT JOIN users u ON u.id = sr.approved_by
    WHERE sr.status = 'received'
    ORDER BY sr.received_at DESC LIMIT 20")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Receive Stock — StockHub</title>
<?= pageCss() ?>
</head>
<body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar">
      <h1>Receive New Stock</h1>
      <div class="user-chip">👤 <?= e($currentUser['full_name']) ?></div>
    </div>

    <?php if ($m = flash('success')): ?><div class="alert alert-success">✅ <?= e($m) ?></div><?php endif; ?>
    <?php while ($m = flash('error')): ?><div class="alert alert-error">⚠️ <?= e($m) ?></div><?php endwhile; ?>

    <div class="panel">
      <h2>Approved Restock Requests — Ready to Receive</h2>
      <table>
        <thead>
          <tr><th>#</th><th>Product</th><th>Qty</th><th>Approved By</th><th>Approved At</th><th>Action</th></tr>
        </thead>
        <tbody>
        <?php foreach ($pendingReceipts as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td>
              <strong><?= e($r['product_name']) ?></strong>
              <?php if ($r['product_id']): ?>
                <small style="color:#64748b">(existing product #<?= $r['product_id'] ?>)</small>
              <?php else: ?>
                <small style="color:#f59e0b">(new product will be created)</small>
              <?php endif; ?>
            </td>
            <td><?= (int)$r['quantity'] ?> <?= e($r['unit']) ?></td>
            <td><?= e($r['approved_by_name'] ?? '—') ?></td>
            <td><?= $r['approved_at'] ? substr($r['approved_at'], 0, 16) : '—' ?></td>
            <td>
              <form method="POST" style="display:inline"
                    onsubmit="return confirm('Confirm you received <?= (int)$r['quantity'] ?> <?= e($r['unit']) ?> of <?= e($r['product_name']) ?>?')">
                <input type="hidden" name="action" value="receive">
                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                <button class="btn btn-sm btn-success">✅ Receive Stock</button>
              </form>
            </td>
          </tr>
        <?php endforeach; if (!$pendingReceipts): ?>
          <tr><td colspan="6" style="text-align:center;color:#94a3b8">No approved restock requests pending receipt.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="panel">
      <h2>Received Stock History</h2>
      <table>
        <thead>
          <tr><th>#</th><th>Product</th><th>Qty</th><th>Received At</th></tr>
        </thead>
        <tbody>
        <?php foreach ($received as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td><?= e($r['product_name']) ?></td>
            <td><?= (int)$r['quantity'] ?> <?= e($r['unit']) ?></td>
            <td><?= substr($r['received_at'], 0, 16) ?></td>
          </tr>
        <?php endforeach; if (!$received): ?>
          <tr><td colspan="4" style="text-align:center;color:#94a3b8">No stock received yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body>
</html>
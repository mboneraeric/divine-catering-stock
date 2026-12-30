<?php
require_once __DIR__ . '/auth.php';
requireRole('admin');

$pdo->exec("SET time_zone = 'SYSTEM'");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);

    if ($action === 'approve') {
        $stmt = $pdo->prepare("SELECT * FROM stock_requests WHERE id=? AND status='pending'");
        $stmt->execute([$id]);
        $req = $stmt->fetch();
        if ($req) {
            $pdo->prepare("UPDATE stock_requests SET status='approved', approved_by=?, approved_at=NOW() WHERE id=?")
                ->execute([$currentUser['id'], $id]);

            /* Notify the stock manager */
            notify($pdo, $req['manager_id'],
                "✅ Restock request #$id for {$req['quantity']} {$req['unit']} of {$req['product_name']} was APPROVED by Admin. Please receive the stock.");
            flash('success', "Restock request #$id approved. Stock Manager notified to receive.");
        }
    } elseif ($action === 'reject') {
        $stmt = $pdo->prepare("SELECT * FROM stock_requests WHERE id=? AND status='pending'");
        $stmt->execute([$id]);
        $req = $stmt->fetch();
        if ($req) {
            $pdo->prepare("UPDATE stock_requests SET status='rejected', approved_by=?, approved_at=NOW() WHERE id=?")
                ->execute([$currentUser['id'], $id]);
            notify($pdo, $req['manager_id'], "❌ Restock request #$id was rejected.");
            flash('success', "Restock request #$id rejected.");
        }
    }

    redirect('admin_restock.php');
}

$pending = $pdo->query("SELECT sr.*, u.full_name AS manager_name
    FROM stock_requests sr
    JOIN users u ON u.id = sr.manager_id
    WHERE sr.status = 'pending'
    ORDER BY sr.created_at DESC")->fetchAll();

$history = $pdo->query("SELECT sr.*, u.full_name AS manager_name, a.full_name AS approved_by_name
    FROM stock_requests sr
    JOIN users u ON u.id = sr.manager_id
    LEFT JOIN users a ON a.id = sr.approved_by
    WHERE sr.status != 'pending'
    ORDER BY sr.approved_at DESC LIMIT 30")->fetchAll();

$movements = $pdo->query("SELECT sm.*, p.name AS product, u.full_name AS user_name
    FROM stock_movements sm
    JOIN products p ON p.id = sm.product_id
    LEFT JOIN users u ON u.id = sm.user_id
    ORDER BY sm.created_at DESC LIMIT 30")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Restock Requests — StockHub</title>
<?= pageCss() ?>
</head>
<body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar">
      <h1>Restock Requests &amp; Stock Movements</h1>
      <div class="user-chip">👤 <?= e($currentUser['full_name']) ?></div>
    </div>

    <?php if ($m = flash('success')): ?><div class="alert alert-success">✅ <?= e($m) ?></div><?php endif; ?>
    <?php while ($m = flash('error')): ?><div class="alert alert-error">⚠️ <?= e($m) ?></div><?php endwhile; ?>

    <div class="panel">
      <h2>Pending Restock Requests (<?= count($pending) ?>)</h2>
      <table>
        <thead>
          <tr><th>#</th><th>Date</th><th>Requested By</th><th>Product</th><th>Qty</th><th>Note</th><th>Action</th></tr>
        </thead>
        <tbody>
        <?php foreach ($pending as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td><?= substr($r['created_at'], 0, 16) ?></td>
            <td><?= e($r['manager_name']) ?></td>
            <td>
              <strong><?= e($r['product_name']) ?></strong>
              <?php if (!$r['product_id']): ?>
                <small style="color:#f59e0b">(new product)</small>
              <?php endif; ?>
            </td>
            <td><?= (int)$r['quantity'] ?> <?= e($r['unit']) ?></td>
            <td><?= e($r['note'] ?? '—') ?></td>
            <td>
              <form method="POST" style="display:inline">
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                <button class="btn btn-sm btn-success">✅ Approve</button>
              </form>
              <form method="POST" style="display:inline" onsubmit="return confirm('Reject restock request #<?= $r['id'] ?>?')">
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                <button class="btn btn-sm btn-danger">❌ Reject</button>
              </form>
            </td>
          </tr>
        <?php endforeach; if (!$pending): ?>
          <tr><td colspan="7" style="text-align:center;color:#94a3b8">No pending restock requests.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="panel">
      <h2>Restock History</h2>
      <table>
        <thead>
          <tr><th>#</th><th>Product</th><th>Qty</th><th>Manager</th><th>Approved By</th><th>Status</th><th>Received At</th></tr>
        </thead>
        <tbody>
        <?php foreach ($history as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td><?= e($r['product_name']) ?></td>
            <td><?= (int)$r['quantity'] ?> <?= e($r['unit']) ?></td>
            <td><?= e($r['manager_name']) ?></td>
            <td><?= e($r['approved_by_name'] ?? '—') ?></td>
            <td><span class="badge badge-<?= $r['status'] === 'received' ? 'approved' : $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
            <td><?= $r['received_at'] ? substr($r['received_at'], 0, 16) : '—' ?></td>
          </tr>
        <?php endforeach; if (!$history): ?>
          <tr><td colspan="7" style="text-align:center;color:#94a3b8">No history yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="panel">
      <h2>Stock Movement Log (Latest 30)</h2>
      <table>
        <thead>
          <tr><th>Date</th><th>Product</th><th>Change</th><th>Type</th><th>Reason</th><th>By</th></tr>
        </thead>
        <tbody>
        <?php foreach ($movements as $mv): ?>
          <tr>
            <td><?= substr($mv['created_at'], 0, 16) ?></td>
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
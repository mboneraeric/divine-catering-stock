<?php
require_once __DIR__ . '/auth.php';
requireRole('stock_manager');

$pdo->exec("SET time_zone = 'SYSTEM'");

$pending       = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE status='pending'")->fetchColumn();
$approved      = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE status='approved'")->fetchColumn();
$totalProducts = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$lowStock      = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE initial_quantity>0 AND quantity <= initial_quantity/2")->fetchColumn();
$notifs        = unreadNotifications($pdo, $currentUser['id']);

/* Approved restocks waiting to be received */
$pendingReceipts = 0;
try {
    $pendingReceipts = (int)$pdo->query("SELECT COUNT(*) FROM stock_requests WHERE status='approved'")->fetchColumn();
} catch (Exception $e) { $pendingReceipts = 0; }

/* Recent staff requests */
$recent = $pdo->query("SELECT r.*, u.full_name FROM requests r
    JOIN users u ON u.id = r.staff_id
    ORDER BY r.created_at DESC LIMIT 8")->fetchAll();

$recentItems = [];
if ($recent) {
    $ids = array_column($recent, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT ri.*, p.name AS product
                          FROM request_items ri
                          JOIN products p ON p.id = ri.product_id
                          WHERE ri.request_id IN ($in)");
    $st->execute($ids);
    foreach ($st->fetchAll() as $row) {
        $recentItems[$row['request_id']][] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Stock Manager Dashboard — StockHub</title>
<?= pageCss() ?>
</head>
<body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar">
      <h1>Stock Manager Dashboard</h1>
      <div class="user-chip">👤 <?= e($currentUser['full_name']) ?></div>
    </div>

    <?php if ($notifs): ?>
    <div class="panel">
      <h2>🔔 Notifications</h2>
      <ul class="notif-list">
        <?php foreach ($notifs as $n): ?>
          <li>
            <?= e($n['message']) ?>
            <small style="color:#94a3b8">— <?= e(substr($n['created_at'], 0, 16)) ?></small>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php markNotificationsRead($pdo, $currentUser['id']); endif; ?>

    <?php if ($pendingReceipts > 0): ?>
    <div class="alert alert-info">
      📥 You have <strong><?= $pendingReceipts ?></strong> approved restock request(s) waiting to be received.
      <a href="manager_receive_stock.php" style="color:#1e40af;font-weight:700;margin-left:8px">
        Go receive stock →
      </a>
    </div>
    <?php endif; ?>

    <div class="cards">
      <div class="card orange"><h3>Pending Requests</h3><div class="value"><?= $pending ?></div></div>
      <div class="card green"><h3>Approved Requests</h3><div class="value"><?= $approved ?></div></div>
      <div class="card blue"><h3>Total Products</h3><div class="value"><?= $totalProducts ?></div></div>
      <div class="card red"><h3>Low Stock Items</h3><div class="value"><?= $lowStock ?></div></div>
    </div>

    <div class="panel">
      <h2>Recent Requests</h2>
      <table>
        <thead>
          <tr><th>#</th><th>Date</th><th>Staff</th><th>Items</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php foreach ($recent as $r): ?>
          <tr>
            <td>#<?= (int)$r['id'] ?></td>
            <td><?= e(substr($r['created_at'], 0, 16)) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td>
              <?php if (!empty($recentItems[$r['id']])): ?>
                <?php
                  $parts = [];
                  foreach ($recentItems[$r['id']] as $it) {
                      $parts[] = e($it['product']) . ' x' . (int)$it['quantity'];
                  }
                  echo implode(', ', $parts);
                ?>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td><span class="badge badge-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
          </tr>
        <?php endforeach; if (!$recent): ?>
          <tr><td colspan="5" style="text-align:center;color:#94a3b8">No requests yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body>
</html>
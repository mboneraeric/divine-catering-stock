<?php
require_once __DIR__ . '/auth.php';
requireRole('admin');

$totalUsers    = $pdo->query("SELECT COUNT(*) FROM users WHERE role!='admin'")->fetchColumn();
$totalProducts = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$pendingReq    = $pdo->query("SELECT COUNT(*) FROM requests WHERE status='pending'")->fetchColumn();
$approvedReq   = $pdo->query("SELECT COUNT(*) FROM requests WHERE status='approved'")->fetchColumn();
$lowStockCount = $pdo->query("SELECT COUNT(*) FROM products WHERE initial_quantity>0 AND quantity <= initial_quantity/2")->fetchColumn();

$recentReq = $pdo->query("SELECT r.*, u.full_name FROM requests r
    JOIN users u ON u.id = r.staff_id
    ORDER BY r.created_at DESC LIMIT 8")->fetchAll();

$recentItems = [];
if ($recentReq) {
    $ids = array_column($recentReq, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT ri.*, p.name AS product FROM request_items ri
                          JOIN products p ON p.id=ri.product_id
                          WHERE ri.request_id IN ($in)");
    $st->execute($ids);
    foreach ($st->fetchAll() as $row) $recentItems[$row['request_id']][] = $row;
}

$notifs = unreadNotifications($pdo, $currentUser['id']);
?>
<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Admin Dashboard</title>
<?= pageCss() ?>
</head><body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar"><h1>Admin Dashboard</h1>
      <div class="user-chip">👤 <?= e($currentUser['full_name']) ?></div></div>

    <?php if ($notifs): ?>
    <div class="panel"><h2>🔔 Notifications</h2>
      <ul class="notif-list">
        <?php foreach ($notifs as $n): ?>
          <li><?= e($n['message']) ?> <small style="color:#94a3b8">— <?= date('M d, H:i', strtotime($n['created_at'])) ?></small></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php markNotificationsRead($pdo, $currentUser['id']); endif; ?>

    <div class="cards">
      <div class="card blue"><h3>Total Users</h3><div class="value"><?= $totalUsers ?></div></div>
      <div class="card green"><h3>Total Products</h3><div class="value"><?= $totalProducts ?></div></div>
      <div class="card orange"><h3>Pending Requests</h3><div class="value"><?= $pendingReq ?></div></div>
      <div class="card green"><h3>Approved</h3><div class="value"><?= $approvedReq ?></div></div>
      <div class="card red"><h3>Low Stock Items</h3><div class="value"><?= $lowStockCount ?></div></div>
    </div>

    <div class="panel"><h2>Recent Requests (All Staff)</h2>
      <table>
        <thead><tr><th>#</th><th>Date</th><th>Staff</th><th>Items</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($recentReq as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td><?= date('Y-m-d H:i', strtotime($r['created_at'])) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td>
              <?php if (!empty($recentItems[$r['id']])): ?>
                <?php
                  $parts = [];
                  foreach ($recentItems[$r['id']] as $it) $parts[] = e($it['product']) . ' x' . (int)$it['quantity'];
                  echo implode(', ', $parts);
                ?>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td><span class="badge badge-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
          </tr>
        <?php endforeach; if (!$recentReq): ?>
          <tr><td colspan="5">No requests yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body></html>
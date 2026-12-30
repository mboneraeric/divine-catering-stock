<?php
require_once __DIR__ . '/auth.php';
requireRole('staff');

/* Count pending & approved requests for this staff */
$stmt = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE staff_id = ? AND status = 'pending'");
$stmt->execute([$currentUser['id']]);
$myPending = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE staff_id = ? AND status = 'approved'");
$stmt->execute([$currentUser['id']]);
$myApproved = (int)$stmt->fetchColumn();

/* Today's attendance */
$stmt = $pdo->prepare("SELECT * FROM attendance WHERE user_id = ? AND date = CURDATE()");
$stmt->execute([$currentUser['id']]);
$todayAtt = $stmt->fetch();

/* Unread notifications */
$notifs = unreadNotifications($pdo, $currentUser['id']);

/* Check if request_items table exists (multi-item support) */
$hasItemsTable = false;
try {
    $pdo->query("SELECT 1 FROM request_items LIMIT 1");
    $hasItemsTable = true;
} catch (Exception $e) {
    $hasItemsTable = false;
}

/* Recent requests (last 5) */
$stmt = $pdo->prepare("SELECT * FROM requests WHERE staff_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$currentUser['id']]);
$myRecent = $stmt->fetchAll();

$recentItems = [];
if ($myRecent && $hasItemsTable) {
    $ids = array_column($myRecent, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT ri.*, p.name AS product, p.unit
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
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Staff Dashboard — StockHub</title>
<?= pageCss() ?>
</head>
<body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar">
      <h1>Staff Dashboard</h1>
      <div class="user-chip">👤 <?= e($currentUser['full_name']) ?> · <?= e($currentUser['department'] ?? '—') ?></div>
    </div>

    <?php if (!$hasItemsTable): ?>
      <div class="alert alert-error">
        ⚠️ Database update required: the <strong>request_items</strong> table is missing.
        Run the SQL migration in phpMyAdmin (database <code>stock</code>) to enable multi-item requests.
      </div>
    <?php endif; ?>

    <?php if ($notifs): ?>
    <div class="panel">
      <h2>🔔 Notifications</h2>
      <ul class="notif-list">
        <?php foreach ($notifs as $n): ?>
          <li>
            <?= e($n['message']) ?>
            <small style="color:#94a3b8">— <?= date('M d, H:i', strtotime($n['created_at'])) ?></small>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php markNotificationsRead($pdo, $currentUser['id']); endif; ?>

    <div class="cards">
      <div class="card orange">
        <h3>My Pending Requests</h3>
        <div class="value"><?= $myPending ?></div>
      </div>
      <div class="card green">
        <h3>My Approved Requests</h3>
        <div class="value"><?= $myApproved ?></div>
      </div>
      <div class="card blue">
        <h3>Attendance Today</h3>
        <div class="value" style="font-size:16px">
          <?= $todayAtt
              ? ($todayAtt['check_out'] ? '✅ Checked out' : '🟢 Checked in')
              : '⚪ Not checked in' ?>
        </div>
      </div>
    </div>

    <div class="panel">
      <h2>My Recent Requests</h2>
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Date</th>
            <th>Requested Items</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($myRecent as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td><?= date('Y-m-d H:i', strtotime($r['created_at'])) ?></td>
            <td>
              <?php if (!empty($recentItems[$r['id']])): ?>
                <ul style="margin:0;padding-left:18px">
                  <?php foreach ($recentItems[$r['id']] as $it): ?>
                    <li>
                      <strong><?= e($it['product']) ?></strong> —
                      <?= (int)$it['quantity'] ?> <?= e($it['unit']) ?>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php elseif (!empty($r['product_id']) && !empty($r['quantity'])): ?>
                <em>Legacy single-item request</em>
              <?php else: ?>
                —
              <?php endif; ?>
            </td>
            <td>
              <span class="badge badge-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span>
            </td>
          </tr>
        <?php endforeach; if (!$myRecent): ?>
          <tr>
            <td colspan="4">
              No requests yet.
              <a href="/stock/staff_request.php" style="color:#2a5298;font-weight:600">
                Make your first request →
              </a>
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body>
</html>
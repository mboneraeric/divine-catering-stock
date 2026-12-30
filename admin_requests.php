<?php
require_once __DIR__ . '/auth.php';
requireRole('admin');

$filter = $_GET['status'] ?? 'all';
$sql = "SELECT r.*, u.full_name, u.email, d.name AS dept
        FROM requests r
        JOIN users u ON u.id = r.staff_id
        LEFT JOIN departments d ON d.id = u.department_id";
if (in_array($filter, ['pending', 'approved', 'rejected'])) {
    $sql .= " WHERE r.status = " . $pdo->quote($filter);
}
$sql .= " ORDER BY r.created_at DESC";
$requests = $pdo->query($sql)->fetchAll();

$itemsByReq = [];
if ($requests) {
    $ids = array_column($requests, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT ri.*, p.name AS product, p.unit
                          FROM request_items ri
                          JOIN products p ON p.id=ri.product_id
                          WHERE ri.request_id IN ($in)");
    $st->execute($ids);
    foreach ($st->fetchAll() as $row) $itemsByReq[$row['request_id']][] = $row;
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>All Requests</title>
<?= pageCss() ?></head><body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar"><h1>All Requests (All Staff)</h1></div>

    <div class="panel">
      <div style="margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn btn-sm <?= $filter === 'all'      ? 'btn-primary' : '' ?>" href="?status=all">All</a>
        <a class="btn btn-sm <?= $filter === 'pending'  ? 'btn-primary' : '' ?>" href="?status=pending">Pending</a>
        <a class="btn btn-sm <?= $filter === 'approved' ? 'btn-primary' : '' ?>" href="?status=approved">Approved</a>
        <a class="btn btn-sm <?= $filter === 'rejected' ? 'btn-primary' : '' ?>" href="?status=rejected">Rejected</a>
      </div>
      <table>
        <thead>
          <tr>
            <th>#</th><th>Date</th><th>Staff</th><th>Department</th>
            <th>Items</th><th>Reason</th><th>Status</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($requests as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td><?= date('Y-m-d H:i', strtotime($r['created_at'])) ?></td>
            <td><?= e($r['full_name']) ?><br><small style="color:#94a3b8"><?= e($r['email']) ?></small></td>
            <td><?= e($r['dept'] ?? '—') ?></td>
            <td>
              <?php if (!empty($itemsByReq[$r['id']])): ?>
                <ul style="margin:0;padding-left:18px">
                  <?php foreach ($itemsByReq[$r['id']] as $it): ?>
                    <li><?= e($it['product']) ?> — <strong><?= (int)$it['quantity'] ?> <?= e($it['unit']) ?></strong></li>
                  <?php endforeach; ?>
                </ul>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td><?= e($r['reason'] ?? '—') ?></td>
            <td><span class="badge badge-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
          </tr>
        <?php endforeach; if (!$requests): ?>
          <tr><td colspan="7">No requests found.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body></html>
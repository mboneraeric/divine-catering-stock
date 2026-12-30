<?php
require_once __DIR__ . '/auth.php';
requireRole('staff');

$stmt = $pdo->prepare("SELECT * FROM requests WHERE staff_id = ? ORDER BY created_at DESC");
$stmt->execute([$currentUser['id']]);
$requests = $stmt->fetchAll();

$itemsByReq = [];
if ($requests) {
    $ids = array_column($requests, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT ri.*, p.name AS product, p.unit
                          FROM request_items ri
                          JOIN products p ON p.id = ri.product_id
                          WHERE ri.request_id IN ($in)");
    $st->execute($ids);
    foreach ($st->fetchAll() as $row) {
        $itemsByReq[$row['request_id']][] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>My Requests</title>
<?= pageCss() ?></head><body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar"><h1>My Requests</h1></div>
    <div class="panel">
      <h2>Request History (<?= count($requests) ?>)</h2>
      <table>
        <thead>
          <tr><th>#</th><th>Date</th><th>Products Requested</th><th>Reason</th><th>Status</th><th>Processed</th></tr>
        </thead>
        <tbody>
        <?php foreach ($requests as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td><?= date('Y-m-d H:i', strtotime($r['created_at'])) ?></td>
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
            <td><?= $r['approved_at'] ? date('Y-m-d H:i', strtotime($r['approved_at'])) : '—' ?></td>
          </tr>
        <?php endforeach; if (!$requests): ?>
          <tr><td colspan="6">You haven't made any requests yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body></html>
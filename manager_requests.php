<?php
require_once __DIR__ . '/auth.php';
requireRole('stock_manager');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id       = (int)($_POST['id'] ?? 0);
    $decision = $_POST['decision'] ?? '';

    if ($decision === 'approve') {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND status = 'pending'");
            $stmt->execute([$id]);
            $req = $stmt->fetch();

            if (!$req) {
                throw new Exception('Request not found or already processed.');
            }

            $itemsStmt = $pdo->prepare("SELECT ri.*, p.name, p.unit, p.quantity AS stock, p.initial_quantity
                                        FROM request_items ri
                                        JOIN products p ON p.id = ri.product_id
                                        WHERE ri.request_id = ?");
            $itemsStmt->execute([$id]);
            $items = $itemsStmt->fetchAll();

            if (!$items) {
                throw new Exception('This request has no items.');
            }

            // Check stock for every item first
            foreach ($items as $it) {
                if ((int)$it['stock'] < (int)$it['quantity']) {
                    throw new Exception("Not enough stock for {$it['name']} (available {$it['stock']}, requested {$it['quantity']}).");
                }
            }

            // Deduct stock
            $updStock = $pdo->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
            $summaryParts = [];
            foreach ($items as $it) {
                $updStock->execute([(int)$it['quantity'], (int)$it['product_id']]);
                $summaryParts[] = "{$it['name']} x{$it['quantity']} {$it['unit']}";
            }

            // Mark approved
            $pdo->prepare("UPDATE requests SET status='approved', approved_at=NOW(), approved_by=? WHERE id=?")
                ->execute([$currentUser['id'], $id]);

            $pdo->commit();

            $summary = implode(', ', $summaryParts);
            notify($pdo, $req['staff_id'], "✅ Your request #$id has been APPROVED: $summary.");
            notifyAdmins($pdo, "Stock Manager approved request #$id by staff #{$req['staff_id']}: $summary.");

            // Low-stock alerts
            foreach ($items as $it) {
                $newQty = (int)$it['stock'] - (int)$it['quantity'];
                if (isLowStock($newQty, (int)$it['initial_quantity'])) {
                    notifyAdmins($pdo, "⚠️ Low stock alert: {$it['name']} is now at $newQty (half or below).");
                }
            }

            flash('success', "Request #$id approved and stock updated.");
        } catch (Exception $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', $ex->getMessage());
        }
    } elseif ($decision === 'reject') {
        $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND status = 'pending'");
        $stmt->execute([$id]);
        $req = $stmt->fetch();
        if ($req) {
            $pdo->prepare("UPDATE requests SET status='rejected', approved_at=NOW(), approved_by=? WHERE id=?")
                ->execute([$currentUser['id'], $id]);
            notify($pdo, $req['staff_id'], "❌ Your request #$id was REJECTED.");
            notifyAdmins($pdo, "Stock Manager rejected request #$id.");
            flash('success', "Request #$id rejected.");
        }
    }
    redirect('manager_requests.php');
}

/* Pending requests */
$pending = $pdo->query("SELECT r.*, u.full_name, d.name AS dept
    FROM requests r
    JOIN users u ON u.id = r.staff_id
    LEFT JOIN departments d ON d.id = u.department_id
    WHERE r.status = 'pending'
    ORDER BY r.created_at ASC")->fetchAll();

$pendingItems = [];
if ($pending) {
    $ids = array_column($pending, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT ri.*, p.name AS product, p.unit, p.quantity AS stock
                          FROM request_items ri
                          JOIN products p ON p.id = ri.product_id
                          WHERE ri.request_id IN ($in)");
    $st->execute($ids);
    foreach ($st->fetchAll() as $row) {
        $pendingItems[$row['request_id']][] = $row;
    }
}

/* History */
$history = $pdo->query("SELECT r.*, u.full_name
    FROM requests r
    JOIN users u ON u.id = r.staff_id
    WHERE r.status != 'pending'
    ORDER BY r.approved_at DESC LIMIT 20")->fetchAll();

$historyItems = [];
if ($history) {
    $ids = array_column($history, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT ri.*, p.name AS product, p.unit
                          FROM request_items ri
                          JOIN products p ON p.id = ri.product_id
                          WHERE ri.request_id IN ($in)");
    $st->execute($ids);
    foreach ($st->fetchAll() as $row) {
        $historyItems[$row['request_id']][] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Manage Requests</title>
<?= pageCss() ?>
</head>
<body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar"><h1>Staff Requests</h1></div>

    <?php if ($m = flash('success')): ?>
      <div class="alert alert-success">✅ <?= e($m) ?></div>
    <?php endif; ?>
    <?php if ($m = flash('error')): ?>
      <div class="alert alert-error">⚠️ <?= e($m) ?></div>
    <?php endif; ?>

    <div class="panel">
      <h2>Pending Requests (<?= count($pending) ?>)</h2>
      <table>
        <thead>
          <tr>
            <th>#</th><th>Date</th><th>Staff</th><th>Department</th>
            <th>Requested Items</th><th>Reason</th><th>Action</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($pending as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td><?= date('Y-m-d H:i', strtotime($r['created_at'])) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td><?= e($r['dept'] ?? '—') ?></td>
            <td>
              <?php if (!empty($pendingItems[$r['id']])): ?>
                <ul style="margin:0;padding-left:18px">
                  <?php foreach ($pendingItems[$r['id']] as $it): ?>
                    <li>
                      <strong><?= e($it['product']) ?></strong>
                      — <?= (int)$it['quantity'] ?> <?= e($it['unit']) ?>
                      <small style="color:#64748b">(stock: <?= (int)$it['stock'] ?>)</small>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php else: ?>
                <span style="color:#94a3b8">No items</span>
              <?php endif; ?>
            </td>
            <td><?= e($r['reason'] ?? '—') ?></td>
            <td style="white-space:nowrap">
              <form method="POST" style="display:inline">
                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                <input type="hidden" name="decision" value="approve">
                <button class="btn btn-sm btn-success">Approve</button>
              </form>
              <form method="POST" style="display:inline" onsubmit="return confirm('Reject request #<?= $r['id'] ?>?')">
                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                <input type="hidden" name="decision" value="reject">
                <button class="btn btn-sm btn-danger">Reject</button>
              </form>
            </td>
          </tr>
        <?php endforeach; if (!$pending): ?>
          <tr><td colspan="7">No pending requests.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="panel">
      <h2>Recent History</h2>
      <table>
        <thead><tr><th>#</th><th>Processed</th><th>Staff</th><th>Items</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($history as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td><?= $r['approved_at'] ? date('Y-m-d H:i', strtotime($r['approved_at'])) : '—' ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td>
              <?php if (!empty($historyItems[$r['id']])): ?>
                <?php
                  $parts = [];
                  foreach ($historyItems[$r['id']] as $it) {
                    $parts[] = e($it['product']) . ' x' . (int)$it['quantity'];
                  }
                  echo implode(', ', $parts);
                ?>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td><span class="badge badge-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
          </tr>
        <?php endforeach; if (!$history): ?>
          <tr><td colspan="5">No processed requests yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body>
</html>
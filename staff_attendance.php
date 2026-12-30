<?php
require_once __DIR__ . '/auth.php';
requireRole('staff');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $stmt = $pdo->prepare("SELECT * FROM attendance WHERE user_id=? AND date=CURDATE()");
    $stmt->execute([$currentUser['id']]);
    $rec = $stmt->fetch();

    if ($_POST['action'] === 'checkin' && !$rec) {
        $pdo->prepare("INSERT INTO attendance (user_id, check_in, date) VALUES (?, NOW(), CURDATE())")
            ->execute([$currentUser['id']]);
        notifyAdmins($pdo, "{$currentUser['full_name']} checked in at " . date('H:i'));
        flash('success', 'Checked in successfully.');
    } elseif ($_POST['action'] === 'checkout' && $rec && !$rec['check_out']) {
        $pdo->prepare("UPDATE attendance SET check_out=NOW() WHERE id=?")->execute([$rec['id']]);
        notifyAdmins($pdo, "{$currentUser['full_name']} checked out at " . date('H:i'));
        flash('success', 'Checked out successfully.');
    }
    redirect('staff_attendance.php');
}

$stmt = $pdo->prepare("SELECT * FROM attendance WHERE user_id=? AND date=CURDATE()");
$stmt->execute([$currentUser['id']]);
$today = $stmt->fetch();

$stmt = $pdo->prepare("SELECT * FROM attendance WHERE user_id=? ORDER BY date DESC LIMIT 30");
$stmt->execute([$currentUser['id']]);
$history = $stmt->fetchAll();
?>
<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Attendance</title>
<?= pageCss() ?></head><body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar"><h1>My Attendance</h1></div>
    <?php if ($m = flash('success')): ?><div class="alert alert-success"><?= e($m) ?></div><?php endif; ?>

    <div class="panel"><h2>Today (<?= date('Y-m-d') ?>)</h2>
      <?php if (!$today): ?>
        <form method="POST">
          <input type="hidden" name="action" value="checkin">
          <button class="btn btn-success">✅ Check In</button>
        </form>
      <?php elseif (!$today['check_out']): ?>
        <p style="margin-bottom:12px">Checked in at <strong><?= date('H:i', strtotime($today['check_in'])) ?></strong></p>
        <form method="POST">
          <input type="hidden" name="action" value="checkout">
          <button class="btn btn-danger">🚪 Check Out</button>
        </form>
      <?php else: ?>
        <p>✅ Checked in at <strong><?= date('H:i', strtotime($today['check_in'])) ?></strong> ·
           Checked out at <strong><?= date('H:i', strtotime($today['check_out'])) ?></strong></p>
      <?php endif; ?>
    </div>

    <div class="panel"><h2>Recent Attendance</h2>
      <table>
        <thead><tr><th>Date</th><th>Check-In</th><th>Check-Out</th><th>Duration</th></tr></thead>
        <tbody>
        <?php foreach ($history as $h):
          $dur = $h['check_out'] ? round((strtotime($h['check_out']) - strtotime($h['check_in'])) / 3600, 2) . ' hrs' : '—'; ?>
          <tr>
            <td><?= e($h['date']) ?></td>
            <td><?= date('H:i', strtotime($h['check_in'])) ?></td>
            <td><?= $h['check_out'] ? date('H:i', strtotime($h['check_out'])) : '—' ?></td>
            <td><?= $dur ?></td>
          </tr>
        <?php endforeach; if (!$history): ?>
          <tr><td colspan="4">No attendance records yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body></html>
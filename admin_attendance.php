<?php
require_once __DIR__ . '/auth.php';
requireRole('admin');

$date = $_GET['date'] ?? date('Y-m-d');
$stmt = $pdo->prepare("SELECT a.*, u.full_name, d.name AS dept
    FROM attendance a
    JOIN users u ON u.id = a.user_id
    LEFT JOIN departments d ON d.id = u.department_id
    WHERE a.date = ?
    ORDER BY a.check_in DESC");
$stmt->execute([$date]);
$records = $stmt->fetchAll();
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Attendance</title>
<?= pageCss() ?></head><body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar"><h1>Attendance Records</h1></div>

    <div class="panel">
      <form method="GET" style="display:flex;gap:12px;flex-wrap:wrap">
        <input type="date" name="date" value="<?= e($date) ?>"
               style="padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px">
        <button class="btn btn-primary">Show</button>
        <a class="btn" href="admin_attendance.php" style="background:#e2e8f0;color:#334155">Today</a>
      </form>
    </div>

    <div class="panel">
      <h2>Records for <?= e($date) ?> (<?= count($records) ?>)</h2>
      <table>
        <thead>
          <tr><th>Staff</th><th>Department</th><th>Check-In</th><th>Check-Out</th><th>Duration</th></tr>
        </thead>
        <tbody>
        <?php foreach ($records as $r):
          $dur = $r['check_out']
              ? round((strtotime($r['check_out']) - strtotime($r['check_in'])) / 3600, 2) . ' hrs'
              : '—'; ?>
          <tr>
            <td><strong><?= e($r['full_name']) ?></strong></td>
            <td><?= e($r['dept'] ?? '—') ?></td>
            <td><?= date('H:i', strtotime($r['check_in'])) ?></td>
            <td><?= $r['check_out'] ? date('H:i', strtotime($r['check_out'])) : 'Not checked out' ?></td>
            <td><?= $dur ?></td>
          </tr>
        <?php endforeach; if (!$records): ?>
          <tr><td colspan="5">No attendance records for <?= e($date) ?>.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body></html>
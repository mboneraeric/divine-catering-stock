<?php
require_once __DIR__ . '/auth.php';
requireRole('admin');

/* Match MySQL session timezone to the system clock */
$pdo->exec("SET time_zone = 'SYSTEM'");

/* Today's date comes directly from MySQL so it matches stored requests */
$today = $pdo->query("SELECT CURDATE()")->fetchColumn();

/* Validate & default date — allows ANY past date */
$date = $_GET['date'] ?? $today;
$dObj = DateTime::createFromFormat('Y-m-d', $date);
if (!$dObj || $dObj->format('Y-m-d') !== $date) {
    $date = $today;
}

/* Helper: extract HH:MM directly from MySQL datetime string (no timezone shift) */
function fmtTime($dt) {
    return $dt ? substr($dt, 11, 5) : '—';
}

/* ---------- Summary stats ---------- */
$stmt = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE DATE(created_at) = ?");
$stmt->execute([$date]);
$dailyTotal = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE status='approved' AND DATE(approved_at) = ?");
$stmt->execute([$date]);
$dailyApproved = (int)$stmt->fetchColumn();

/* ---------- Daily requests ---------- */
$stmt = $pdo->prepare("SELECT r.*, u.full_name FROM requests r
    JOIN users u ON u.id = r.staff_id
    WHERE DATE(r.created_at) = ?
    ORDER BY r.created_at DESC");
$stmt->execute([$date]);
$dailyRequests = $stmt->fetchAll();

/* ---------- Daily approved requests ---------- */
$stmt = $pdo->prepare("SELECT r.*, u.full_name FROM requests r
    JOIN users u ON u.id = r.staff_id
    WHERE r.status='approved' AND DATE(r.approved_at) = ?
    ORDER BY r.approved_at DESC");
$stmt->execute([$date]);
$dailyApprovedList = $stmt->fetchAll();

/* ---------- Fetch items for all relevant requests ---------- */
$allIds = array_merge(
    array_column($dailyRequests, 'id'),
    array_column($dailyApprovedList, 'id')
);
$itemsByReq = [];
if ($allIds) {
    $allIds = array_values(array_unique($allIds));
    $in = implode(',', array_fill(0, count($allIds), '?'));
    $st = $pdo->prepare("SELECT ri.*, p.name AS product, p.unit
                         FROM request_items ri
                         JOIN products p ON p.id = ri.product_id
                         WHERE ri.request_id IN ($in)");
    $st->execute($allIds);
    foreach ($st->fetchAll() as $row) {
        $itemsByReq[$row['request_id']][] = $row;
    }
}

/* ---------- Status breakdown ---------- */
$pendingCount  = 0;
$rejectedCount = 0;
foreach ($dailyRequests as $r) {
    if ($r['status'] === 'pending')  $pendingCount++;
    if ($r['status'] === 'rejected') $rejectedCount++;
}

/* =========================================================
   CSV DOWNLOAD HANDLER (must run before HTML output)
   ========================================================= */
if (isset($_GET['download']) && $_GET['download'] === 'csv') {
    $filename = 'admin-stock-report-' . $date . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');

    /* UTF-8 BOM for Excel compatibility */
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [
        'Request #',
        'Created Date & Time',
        'Approved At',
        'Staff',
        'Status',
        'Items',
        'Reason'
    ]);

    foreach ($dailyRequests as $r) {
        $itemParts = [];
        if (!empty($itemsByReq[$r['id']])) {
            foreach ($itemsByReq[$r['id']] as $it) {
                $unit = $it['unit'] ?? 'pcs';
                $itemParts[] = $it['product'] . ' x' . (int)$it['quantity'] . ' ' . $unit;
            }
        }

        fputcsv($out, [
            '#' . $r['id'],
            $r['created_at'] ? substr($r['created_at'], 0, 16) : '',
            $r['approved_at'] ? substr($r['approved_at'], 0, 16) : '',
            $r['full_name'],
            ucfirst($r['status']),
            implode('; ', $itemParts),
            $r['reason'] ?? ''
        ]);
    }

    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Daily Reports — StockHub</title>
<?= pageCss() ?>
<style>
  .report-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
  }
  .report-toolbar .spacer { flex: 1; }

  .btn-print { background: #475569; color: #fff; }
  .btn-print:hover { background: #334155; }

  .btn-download { background: #0ea5e9; color: #fff; }
  .btn-download:hover { background: #0284c7; }

  .btn-today { background: #e2e8f0; color: #334155; }
  .btn-today:hover { background: #cbd5e1; }

  .today-note {
    font-size: 12px;
    color: #64748b;
    margin-top: 8px;
  }

  .print-only { display: none; }

  .print-header {
    text-align: center;
    border-bottom: 2px solid #1e293b;
    padding-bottom: 12px;
    margin-bottom: 18px;
  }
  .print-header h1 {
    font-size: 20px;
    color: #1e293b;
    margin-bottom: 4px;
  }
  .print-header p {
    font-size: 12px;
    color: #475569;
  }

  @media print {
    @page { margin: 15mm; }

    body {
      background: #fff !important;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }

    .sidebar,
    .no-print,
    .user-chip,
    .report-toolbar,
    .alert {
      display: none !important;
    }

    .layout { display: block !important; }

    .main {
      margin-left: 0 !important;
      padding: 0 !important;
    }

    .topbar { margin-bottom: 12px !important; }
    .topbar h1 { font-size: 20px !important; }

    .print-only { display: block !important; }

    .panel {
      box-shadow: none !important;
      border: none !important;
      padding: 0 !important;
      margin-bottom: 16px !important;
    }
    .panel h2 {
      font-size: 15px !important;
      margin-bottom: 10px !important;
      padding-bottom: 6px !important;
      border-bottom: 1px solid #1e293b !important;
    }

    .cards {
      display: flex !important;
      gap: 10px !important;
      margin-bottom: 14px !important;
    }
    .card {
      box-shadow: none !important;
      border: 1px solid #cbd5e1 !important;
      padding: 10px 12px !important;
      flex: 1 !important;
      border-radius: 6px !important;
    }
    .card h3 { font-size: 11px !important; }
    .card .value { font-size: 20px !important; }

    table {
      font-size: 11.5px !important;
      width: 100% !important;
      border-collapse: collapse !important;
    }
    th, td {
      padding: 6px 8px !important;
      border: 1px solid #cbd5e1 !important;
      text-align: left !important;
    }
    th {
      background: #f1f5f9 !important;
      font-size: 10.5px !important;
    }
    tr { page-break-inside: avoid; }

    .badge {
      border: 1px solid #94a3b8 !important;
      font-size: 10.5px !important;
      padding: 2px 6px !important;
    }
    .badge-pending  { background: #fef3c7 !important; color: #92400e !important; }
    .badge-approved { background: #d1fae5 !important; color: #065f46 !important; }
    .badge-rejected { background: #fee2e2 !important; color: #991b1b !important; }

    a { text-decoration: none !important; color: inherit !important; }
  }
</style>
</head>
<body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>

  <main class="main">

    <div class="topbar">
      <h1>Daily Reports</h1>
      <div class="user-chip">👤 <?= e($currentUser['full_name']) ?></div>
    </div>

    <!-- Filter + Print + Download Toolbar -->
    <div class="panel no-print">
      <div class="report-toolbar">
        <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
          <input type="date" name="date" value="<?= e($date) ?>"
                 style="padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px">
          <button class="btn btn-primary">View</button>
          <a class="btn btn-today" href="admin_reports.php">Today</a>
        </form>

        <div class="spacer"></div>

        <button type="button" class="btn btn-print" onclick="window.print()">
          🖨️ Print Report
        </button>

        <a class="btn btn-download"
           href="?date=<?= urlencode($date) ?>&download=csv">
          ⬇️ Download CSV
        </a>
      </div>
      <div class="today-note">
        🕒 Today: <strong><?= e($today) ?></strong>
        &nbsp;·&nbsp; Viewing: <strong><?= e($date) ?></strong>
      </div>
    </div>

    <!-- Print-only header -->
    <div class="print-only print-header">
      <h1>📦 StockHub — Daily Stock Request Report</h1>
      <p>
        Date: <strong><?= e($date) ?></strong>
        &nbsp;·&nbsp;
        Generated: <?= e(date('Y-m-d H:i')) ?>
        &nbsp;·&nbsp;
        Prepared by: <?= e($currentUser['full_name']) ?> (Admin)
      </p>
    </div>

    <!-- Summary cards -->
    <div class="cards">
      <div class="card blue">
        <h3>Requests on <?= e($date) ?></h3>
        <div class="value"><?= $dailyTotal ?></div>
      </div>
      <div class="card green">
        <h3>Approved on <?= e($date) ?></h3>
        <div class="value"><?= $dailyApproved ?></div>
      </div>
      <div class="card orange">
        <h3>Pending</h3>
        <div class="value"><?= $pendingCount ?></div>
      </div>
      <div class="card red">
        <h3>Rejected</h3>
        <div class="value"><?= $rejectedCount ?></div>
      </div>
    </div>

    <!-- Requests sent table -->
    <div class="panel">
      <h2>Requests Sent (<?= e($date) ?>)</h2>
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Time</th>
            <th>Staff</th>
            <th>Items</th>
            <th>Reason</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($dailyRequests as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td><?= e(fmtTime($r['created_at'])) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td>
              <?php if (!empty($itemsByReq[$r['id']])): ?>
                <?php
                  $parts = [];
                  foreach ($itemsByReq[$r['id']] as $it) {
                      $unit = $it['unit'] ?? 'pcs';
                      $parts[] = e($it['product']) . ' x' . (int)$it['quantity'] . ' ' . e($unit);
                  }
                  echo implode(', ', $parts);
                ?>
              <?php else: ?>
                —
              <?php endif; ?>
            </td>
            <td><?= e($r['reason'] ?? '—') ?></td>
            <td>
              <span class="badge badge-<?= $r['status'] ?>">
                <?= ucfirst($r['status']) ?>
              </span>
            </td>
          </tr>
        <?php endforeach; if (!$dailyRequests): ?>
          <tr>
            <td colspan="6" style="text-align:center;color:#94a3b8">
              No requests on this date.
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Approved requests table -->
    <div class="panel">
      <h2>Approved Requests (<?= e($date) ?>)</h2>
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Approved At</th>
            <th>Staff</th>
            <th>Items</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($dailyApprovedList as $r): ?>
          <tr>
            <td>#<?= $r['id'] ?></td>
            <td><?= e(fmtTime($r['approved_at'])) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td>
              <?php if (!empty($itemsByReq[$r['id']])): ?>
                <?php
                  $parts = [];
                  foreach ($itemsByReq[$r['id']] as $it) {
                      $unit = $it['unit'] ?? 'pcs';
                      $parts[] = e($it['product']) . ' x' . (int)$it['quantity'] . ' ' . e($unit);
                  }
                  echo implode(', ', $parts);
                ?>
              <?php else: ?>
                —
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; if (!$dailyApprovedList): ?>
          <tr>
            <td colspan="4" style="text-align:center;color:#94a3b8">
              No approved requests on this date.
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Print-only footer -->
    <div class="print-only"
         style="margin-top:20px;font-size:11px;color:#64748b;text-align:center;border-top:1px solid #cbd5e1;padding-top:8px">
      StockHub Stock Management System — Official Daily Request Report
    </div>

  </main>
</div>
</body>
</html>
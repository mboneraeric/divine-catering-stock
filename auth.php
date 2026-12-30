<?php
/* ============================================================
   StockHub — Auth guard + Shared CSS + Shared Sidebar
   File: C:/xampp/htdocs/stock/auth.php
   ============================================================ */
require_once __DIR__ . '/functions.php';

if (!isLoggedIn()) {
    header('Location: /stock/login.php');
    exit;
}

$stmt = $pdo->prepare("SELECT u.*, d.name AS department
                       FROM users u
                       LEFT JOIN departments d ON d.id = u.department_id
                       WHERE u.id = ?");
$stmt->execute([$_SESSION['user_id']]);
$currentUser = $stmt->fetch();

if (!$currentUser) {
    session_destroy();
    header('Location: /stock/login.php');
    exit;
}

/* ============================================================
   Shared CSS (embedded so every page is self-contained)
   ============================================================ */
if (!function_exists('pageCss')) {
function pageCss() {
return <<<CSS
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:'Segoe UI',Tahoma,sans-serif;}
body{background:#f4f6f9;color:#333;}
a{text-decoration:none;color:inherit;}

.layout{display:flex;min-height:100vh;}
.sidebar{width:250px;background:#1e293b;color:#cbd5e1;padding:20px 0;
  position:fixed;height:100vh;overflow-y:auto;top:0;left:0;}
.brand{display:flex;align-items:center;gap:10px;padding:0 24px 24px;border-bottom:1px solid #334155;}
.logo{font-size:28px;}
.brand-name{font-size:20px;font-weight:700;color:#fff;}
.nav{display:flex;flex-direction:column;padding:16px 12px;gap:4px;}
.nav-item{padding:12px 16px;border-radius:8px;font-size:14px;transition:.2s;color:#cbd5e1;}
.nav-item:hover{background:#334155;color:#fff;}
.nav-item.active{background:#2a5298;color:#fff;}
.nav-item.logout{margin-top:24px;color:#f87171;}
.nav-item.logout:hover{background:#7f1d1d;color:#fff;}

.main{flex:1;margin-left:250px;padding:28px 32px;}
.topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;}
.topbar h1{font-size:24px;color:#1e293b;}
.user-chip{background:#fff;padding:8px 16px;border-radius:20px;font-size:14px;
  box-shadow:0 2px 6px rgba(0,0,0,.08);}

.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:20px;margin-bottom:24px;}
.card{background:#fff;padding:22px;border-radius:12px;box-shadow:0 2px 10px rgba(0,0,0,.06);}
.card h3{font-size:13px;color:#64748b;text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px;}
.card .value{font-size:30px;font-weight:700;color:#1e293b;}
.card.blue{border-left:4px solid #2a5298;}
.card.green{border-left:4px solid #10b981;}
.card.orange{border-left:4px solid #f59e0b;}
.card.red{border-left:4px solid #ef4444;}

.panel{background:#fff;border-radius:12px;box-shadow:0 2px 10px rgba(0,0,0,.06);padding:22px;margin-bottom:24px;}
.panel h2{font-size:17px;margin-bottom:16px;color:#1e293b;padding-bottom:12px;border-bottom:1px solid #eee;}

table{width:100%;border-collapse:collapse;font-size:14px;}
th{text-align:left;padding:12px;background:#f8fafc;color:#475569;font-weight:600;
  text-transform:uppercase;font-size:12px;letter-spacing:.5px;}
td{padding:12px;border-bottom:1px solid #f1f5f9;}
tr:hover td{background:#f8fafc;}
.row-danger td{background:#fee2e2 !important;color:#991b1b;font-weight:600;}
.row-danger:hover td{background:#fecaca !important;}

.badge{display:inline-block;padding:4px 10px;border-radius:20px;font-size:12px;font-weight:600;}
.badge-pending{background:#fef3c7;color:#92400e;}
.badge-approved{background:#d1fae5;color:#065f46;}
.badge-rejected{background:#fee2e2;color:#991b1b;}
.badge-role{background:#e0e7ff;color:#3730a3;}

.btn{padding:9px 16px;border:none;border-radius:8px;cursor:pointer;font-size:13px;
  font-weight:600;transition:.2s;display:inline-block;}
.btn-primary{background:#2a5298;color:#fff;}
.btn-primary:hover{background:#1e3c72;}
.btn-success{background:#10b981;color:#fff;}
.btn-success:hover{background:#059669;}
.btn-danger{background:#ef4444;color:#fff;}
.btn-danger:hover{background:#dc2626;}
.btn-sm{padding:6px 12px;font-size:12px;}

.form-group{margin-bottom:16px;}
.form-group label{display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:#475569;}
.form-group input,.form-group select,.form-group textarea{
  width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{
  outline:none;border-color:#2a5298;}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px;}

.alert{padding:12px 16px;border-radius:8px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#d1fae5;color:#065f46;border-left:4px solid #10b981;}
.alert-error{background:#fee2e2;color:#991b1b;border-left:4px solid #ef4444;}
.alert-info{background:#dbeafe;color:#1e40af;border-left:4px solid #3b82f6;}

.notif-list{list-style:none;}
.notif-list li{padding:10px;border-bottom:1px solid #f1f5f9;font-size:13px;}
</style>
CSS;
}
}

/* ============================================================
   Shared Sidebar — single-name links + restock shortcuts
   ============================================================ */
if (!function_exists('renderSidebar')) {
function renderSidebar($currentUser) {
    $role    = $currentUser['role'];
    $current = basename($_SERVER['PHP_SELF']);
    $base    = '/stock/';

    echo '<aside class="sidebar">';
    echo '<div class="brand"><span class="logo">📦</span><span class="brand-name">StockHub</span></div>';
    echo '<nav class="nav">';

    if ($role === 'admin') {
        $items = [
            ['admin_dashboard.php',    '📊 Dashboard'],
            ['admin_users.php',        '👥 Staff & Users'],
            ['admin_departments.php',  '🏢 Departments'],
            ['admin_products.php',     '📦 Products'],
            ['admin_requests.php',     '📝 Requests'],
            ['admin_restock.php',      '🔄 Restock Requests'],
            ['admin_attendance.php',   '⏰ Attendance'],
            ['admin_reports.php',      '📈 Reports'],
        ];
    } elseif ($role === 'stock_manager') {
        $items = [
            ['manager_dashboard.php',      '📊 Dashboard'],
            ['manager_requests.php',       '📝 Requests'],
            ['manager_products.php',       '📦 Products'],
            ['manager_request_stock.php',  '➕ Request New Stock'],
            ['manager_receive_stock.php',  '📥 Receive Stock'],
            ['manager_reports.php',        '📈 Reports'],
        ];
    } else {
        $items = [
            ['staff_dashboard.php',   '📊 Dashboard'],
            ['staff_request.php',     '➕ New Request'],
            ['staff_my_requests.php', '📝 My Requests'],
            ['staff_attendance.php',  '⏰ Attendance'],
        ];
    }

    foreach ($items as $it) {
        $cls = ($current === $it[0]) ? 'active' : '';
        echo '<a class="nav-item ' . $cls . '" href="' . $base . $it[0] . '">' . $it[1] . '</a>';
    }

    /* Cache-buster logout link — always redirects cleanly to /stock/login.php */
    echo '<a class="nav-item logout" href="/stock/logout.php?bye=' . time() . '">🚪 Logout</a>';
    echo '</nav></aside>';
}
}
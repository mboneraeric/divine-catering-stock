/* ---------- SHARED SIDEBAR ---------- */
function renderSidebar($currentUser) {
    $role = $currentUser['role'];
    $current = basename($_SERVER['PHP_SELF']);
    $base = BASE_URL;
    echo '<aside class="sidebar">';
    echo '<div class="brand"><span class="logo">📦</span><span class="brand-name">StockHub</span></div>';
    echo '<nav class="nav">';
    if ($role === 'admin') {
        $items = [
            ['admin_dashboard.php','📊 Dashboard'],
            ['admin_users.php','👥 Staff & Users'],
            ['admin_departments.php','🏢 Departments'],
            ['admin_products.php','📦 Products / Stock'],
            ['admin_requests.php','📝 All Requests'],
            ['admin_attendance.php','⏰ Attendance'],
            ['admin_reports.php','📈 Reports'],
        ];
    } elseif ($role === 'stock_manager') {
        $items = [
            ['manager_dashboard.php','📊 Dashboard'],
            ['manager_requests.php','📝 Requests'],
            ['manager_products.php','📦 Products'],
            ['manager_reports.php','📈 Reports'],
        ];
    } else {
        $items = [
            ['staff_dashboard.php','📊 Dashboard'],
            ['staff_request.php','➕ New Request'],
            ['staff_my_requests.php','📝 My Requests'],
            ['staff_attendance.php','⏰ Attendance'],
        ];
    }
    foreach ($items as $it) {
        $cls = $current === $it[0] ? 'active' : '';
        echo '<a class="nav-item ' . $cls . '" href="' . $base . $it[0] . '">' . $it[1] . '</a>';
    }
    echo '<a class="nav-item logout" href="' . $base . 'logout.php">🚪 Logout</a>';
    echo '</nav></aside>';
}
<?php
require_once __DIR__ . '/auth.php';
requireRole('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $role     = $_POST['role'] ?? 'staff';
        $deptId   = $_POST['department_id'] ?: null;
        $phone    = trim($_POST['phone'] ?? '');

        if ($fullName === '' || $email === '' || $password === '') {
            flash('error', 'Full name, email and password are required.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Please enter a valid email address.');
        } elseif (strlen($password) < 6) {
            flash('error', 'Password must be at least 6 characters.');
        } elseif (in_array($role, ['staff', 'stock_manager']) && !$deptId) {
            flash('error', 'Staff and Stock Managers must be assigned to a department.');
        } else {
            $chk = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $chk->execute([$email]);
            if ($chk->fetch()) {
                flash('error', 'This email is already registered.');
            } else {
                $stmt = $pdo->prepare("INSERT INTO users
                    (full_name, email, password, role, department_id, phone, status)
                    VALUES (?, ?, ?, ?, ?, ?, 'active')");
                $stmt->execute([
                    $fullName, $email,
                    password_hash($password, PASSWORD_DEFAULT),
                    $role, $deptId, $phone ?: null
                ]);
                $newId = (int)$pdo->lastInsertId();
                notify($pdo, $newId, "Welcome to StockHub! Your account has been created. Role: $role");
                flash('success', "User '$fullName' registered successfully as " . ucfirst(str_replace('_', ' ', $role)) . '.');
            }
        }
    } elseif ($action === 'toggle') {
        $id = (int)$_POST['id'];
        if ($id !== (int)$currentUser['id']) {
            $pdo->prepare("UPDATE users SET status = IF(status='active','inactive','active') WHERE id = ?")
                ->execute([$id]);
            flash('success', 'User status updated.');
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        if ($id !== (int)$currentUser['id']) {
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            flash('success', 'User deleted.');
        }
    }
    redirect('admin_users.php');
}

$departments = $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll();
$users = $pdo->query("SELECT u.*, d.name AS dept FROM users u
    LEFT JOIN departments d ON d.id = u.department_id
    ORDER BY u.created_at DESC")->fetchAll();
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Staff & Users</title>
<?= pageCss() ?></head><body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar"><h1>Staff & Users</h1></div>

    <?php if ($m = flash('success')): ?>
      <div class="alert alert-success">✅ <?= e($m) ?></div>
    <?php endif; ?>
    <?php if ($m = flash('error')): ?>
      <div class="alert alert-error">⚠️ <?= e($m) ?></div>
    <?php endif; ?>

    <?php if (count($departments) === 0): ?>
      <div class="alert alert-info">
        ⚠️ You haven't created any departments yet.
        <a href="admin_departments.php" style="color:#1e40af;font-weight:700">Create a department first →</a>
      </div>
    <?php endif; ?>

    <div class="panel">
      <h2>Register New User</h2>
      <form method="POST" autocomplete="off">
        <input type="hidden" name="action" value="create">
        <div class="form-row">
          <div class="form-group">
            <label>Full Name *</label>
            <input name="full_name" placeholder="e.g. Jane Doe" required
                   value="<?= e($_POST['full_name'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>Email *</label>
            <input type="email" name="email" placeholder="jane@company.com" required
                   value="<?= e($_POST['email'] ?? '') ?>">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Password *</label>
            <input type="password" name="password" placeholder="Min 6 characters" required minlength="6">
          </div>
          <div class="form-group">
            <label>Phone</label>
            <input name="phone" placeholder="+250 7XX XXX XXX"
                   value="<?= e($_POST['phone'] ?? '') ?>">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Role *</label>
            <select name="role" required>
              <option value="staff"          <?= (($_POST['role'] ?? '') === 'staff')          ? 'selected' : '' ?>>Staff</option>
              <option value="stock_manager"  <?= (($_POST['role'] ?? '') === 'stock_manager')  ? 'selected' : '' ?>>Stock Manager</option>
              <option value="admin"          <?= (($_POST['role'] ?? '') === 'admin')          ? 'selected' : '' ?>>Admin</option>
            </select>
          </div>
          <div class="form-group">
            <label>Department *</label>
            <select name="department_id">
              <option value="">— Select department —</option>
              <?php foreach ($departments as $d): ?>
                <option value="<?= $d['id'] ?>"
                    <?= (($_POST['department_id'] ?? '') == $d['id']) ? 'selected' : '' ?>>
                  <?= e($d['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <button class="btn btn-primary">Create User</button>
      </form>
    </div>

    <div class="panel">
      <h2>All Users (<?= count($users) ?>)</h2>
      <table>
        <thead>
          <tr>
            <th>Name</th><th>Email</th><th>Role</th><th>Department</th>
            <th>Phone</th><th>Status</th><th>Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td><strong><?= e($u['full_name']) ?></strong>
              <?php if ($u['id'] == $currentUser['id']): ?>
                <span style="font-size:11px;color:#94a3b8">(you)</span>
              <?php endif; ?>
            </td>
            <td><?= e($u['email']) ?></td>
            <td><span class="badge badge-role"><?= e(ucfirst(str_replace('_', ' ', $u['role']))) ?></span></td>
            <td><?= e($u['dept'] ?? '—') ?></td>
            <td><?= e($u['phone'] ?? '—') ?></td>
            <td>
              <?php if ($u['status'] === 'active'): ?>
                <span class="badge badge-approved">Active</span>
              <?php else: ?>
                <span class="badge badge-rejected">Inactive</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($u['id'] != $currentUser['id']): ?>
                <form method="POST" style="display:inline">
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="id" value="<?= $u['id'] ?>">
                  <button class="btn btn-sm btn-primary">
                    <?= $u['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                  </button>
                </form>
                <form method="POST" style="display:inline"
                      onsubmit="return confirm('Delete this user permanently?')">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= $u['id'] ?>">
                  <button class="btn btn-sm btn-danger">Delete</button>
                </form>
              <?php else: ?>
                <small style="color:#94a3b8">—</small>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; if (!$users): ?>
          <tr><td colspan="7">No users yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body></html>
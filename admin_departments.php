<?php
require_once __DIR__ . '/auth.php';
requireRole('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            flash('error', 'Department name is required.');
        } else {
            $chk = $pdo->prepare("SELECT id FROM departments WHERE name = ?");
            $chk->execute([$name]);
            if ($chk->fetch()) {
                flash('error', 'Department already exists.');
            } else {
                $pdo->prepare("INSERT INTO departments (name) VALUES (?)")->execute([$name]);
                flash('success', 'Department "' . $name . '" created successfully.');
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        $pdo->prepare("DELETE FROM departments WHERE id = ?")->execute([$id]);
        flash('success', 'Department deleted.');
    }
    redirect('admin_departments.php');
}

$departments = $pdo->query("SELECT d.*,
    (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id) AS staff_count
    FROM departments d ORDER BY d.name")->fetchAll();
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Departments</title>
<?= pageCss() ?></head><body>
<div class="layout">
  <?php renderSidebar($currentUser); ?>
  <main class="main">
    <div class="topbar"><h1>Departments</h1></div>

    <?php if ($m = flash('success')): ?>
      <div class="alert alert-success">✅ <?= e($m) ?></div>
    <?php endif; ?>
    <?php if ($m = flash('error')): ?>
      <div class="alert alert-error">⚠️ <?= e($m) ?></div>
    <?php endif; ?>

    <div class="panel">
      <h2>Create New Department</h2>
      <form method="POST" style="display:flex;gap:12px;flex-wrap:wrap">
        <input type="hidden" name="action" value="create">
        <input name="name" placeholder="e.g. Delighted Department" required
               style="flex:1;min-width:220px;padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px">
        <button class="btn btn-primary">Add Department</button>
      </form>
      <p style="margin-top:10px;font-size:12px;color:#94a3b8">
        Tip: After creating a department, go to <strong>Staff &amp; Users</strong> to register staff into it.
      </p>
    </div>

    <div class="panel">
      <h2>All Departments</h2>
      <table>
        <thead><tr><th>#</th><th>Department Name</th><th>Staff Count</th><th>Created</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($departments as $i => $d): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><strong><?= e($d['name']) ?></strong></td>
            <td><?= $d['staff_count'] ?></td>
            <td><?= date('Y-m-d', strtotime($d['created_at'])) ?></td>
            <td>
              <form method="POST" style="display:inline"
                    onsubmit="return confirm('Delete this department? Staff in it will be unassigned.')">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $d['id'] ?>">
                <button class="btn btn-sm btn-danger">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; if (!$departments): ?>
          <tr><td colspan="5">No departments yet. Create the first one above.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body></html>
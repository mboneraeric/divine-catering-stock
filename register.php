<?php
require_once __DIR__ . '/functions.php';

$error = '';
$success = '';

$adminCount = 0;
try {
    $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
} catch (Exception $e) { $adminCount = 0; }

$isAdminLoggedIn = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($adminCount > 0 && !$isAdminLoggedIn) {
        $error = 'An administrator already exists. Only the logged-in admin can register new accounts.';
    } else {
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['confirm'] ?? '';

        if ($fullName === '' || $email === '' || $password === '') {
            $error = 'Please fill in all required fields.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $chk = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $chk->execute([$email]);
            if ($chk->fetch()) {
                $error = 'This email is already registered.';
            } else {
                $stmt = $pdo->prepare("INSERT INTO users (full_name, email, password, role, phone, status)
                                       VALUES (?, ?, ?, 'admin', ?, 'active')");
                $stmt->execute([
                    $fullName,
                    $email,
                    password_hash($password, PASSWORD_DEFAULT),
                    $phone ?: null
                ]);
                $success = 'Administrator account created successfully. You can now sign in.';
                $adminCount++;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register Admin — StockHub</title>
<style>
  *{margin:0;padding:0;box-sizing:border-box;font-family:'Segoe UI',Tahoma,sans-serif;}
  body{min-height:100vh;display:flex;align-items:center;justify-content:center;
    padding:20px;background:linear-gradient(135deg,#1e3c72 0%,#2a5298 100%);
    position:relative;overflow:hidden;}
  body::before,body::after{content:'';position:absolute;border-radius:50%;
    background:rgba(255,255,255,0.06);}
  body::before{width:400px;height:400px;top:-120px;left:-120px;}
  body::after{width:500px;height:500px;bottom:-180px;right:-180px;}
  .card{position:relative;z-index:2;background:#fff;width:100%;max-width:460px;
    padding:40px 36px 32px;border-radius:18px;box-shadow:0 25px 70px rgba(0,0,0,.35);}
  .logo{text-align:center;margin-bottom:22px;}
  .logo .icon{display:inline-flex;align-items:center;justify-content:center;
    width:64px;height:64px;border-radius:16px;
    background:linear-gradient(135deg,#2a5298,#1e3c72);font-size:30px;
    margin-bottom:10px;box-shadow:0 8px 20px rgba(42,82,152,.35);}
  .logo h1{font-size:22px;color:#1e293b;font-weight:700;}
  .logo p{font-size:13px;color:#94a3b8;margin-top:4px;}
  .alert-error{background:#fee2e2;color:#991b1b;border-left:4px solid #ef4444;
    padding:11px 14px;border-radius:8px;font-size:13px;margin-bottom:16px;}
  .alert-success{background:#d1fae5;color:#065f46;border-left:4px solid #10b981;
    padding:11px 14px;border-radius:8px;font-size:13px;margin-bottom:16px;}
  .alert-info{background:#dbeafe;color:#1e40af;border-left:4px solid #3b82f6;
    padding:11px 14px;border-radius:8px;font-size:13px;margin-bottom:16px;line-height:1.5;}
  .field{margin-bottom:14px;}
  .field label{display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;}
  .req{color:#ef4444;}
  .field input{width:100%;padding:11px 14px;border:1.5px solid #e2e8f0;
    border-radius:9px;font-size:14px;color:#1e293b;background:#f8fafc;transition:.2s;}
  .field input:focus{outline:none;border-color:#2a5298;background:#fff;
    box-shadow:0 0 0 3px rgba(42,82,152,.12);}
  .field small{display:block;margin-top:4px;font-size:11px;color:#94a3b8;}
  .btn-primary{width:100%;padding:13px;background:linear-gradient(135deg,#2a5298,#1e3c72);
    color:#fff;border:none;border-radius:9px;font-size:15px;font-weight:600;
    cursor:pointer;transition:.2s;margin-top:8px;box-shadow:0 6px 18px rgba(42,82,152,.3);}
  .btn-primary:hover{transform:translateY(-1px);box-shadow:0 10px 24px rgba(42,82,152,.4);}
  .btn-secondary{display:block;width:100%;padding:12px;background:#fff;color:#2a5298;
    border:2px solid #2a5298;border-radius:9px;font-size:14px;font-weight:600;
    text-align:center;text-decoration:none;transition:.2s;margin-top:10px;}
  .btn-secondary:hover{background:#2a5298;color:#fff;}
</style>
</head>
<body>
<div class="card">
  <div class="logo">
    <div class="icon">🔐</div>
    <h1>Administrator Registration</h1>
    <p>StockHub — First-time setup</p>
  </div>

  <?php if ($error): ?>
    <div class="alert-error">⚠️ <?= e($error) ?></div>
  <?php endif; ?>

  <?php if ($success): ?>
    <div class="alert-success">✅ <?= e($success) ?></div>
    <a href="login.php" class="btn-secondary">→ Go to Sign In</a>

  <?php elseif ($adminCount > 0 && !$isAdminLoggedIn): ?>
    <div class="alert-info">
      🔒 An administrator already exists.<br>
      New admins and staff must be registered by the existing admin after signing in.
    </div>
    <a href="login.php" class="btn-secondary">← Back to Sign In</a>

  <?php else: ?>
    <form method="POST" autocomplete="off">
      <div class="field">
        <label>Full Name <span class="req">*</span></label>
        <input type="text" name="full_name" placeholder="e.g. John Doe" required
               value="<?= e($_POST['full_name'] ?? '') ?>">
      </div>
      <div class="field">
        <label>Email Address <span class="req">*</span></label>
        <input type="email" name="email" placeholder="admin@company.com" required
               value="<?= e($_POST['email'] ?? '') ?>">
      </div>
      <div class="field">
        <label>Phone Number</label>
        <input type="text" name="phone" placeholder="+250 7XX XXX XXX"
               value="<?= e($_POST['phone'] ?? '') ?>">
      </div>
      <div class="field">
        <label>Password <span class="req">*</span></label>
        <input type="password" name="password" placeholder="Minimum 6 characters"
               required minlength="6">
        <small>Use at least 6 characters.</small>
      </div>
      <div class="field">
        <label>Confirm Password <span class="req">*</span></label>
        <input type="password" name="confirm" placeholder="Re-enter password"
               required minlength="6">
      </div>
      <button type="submit" class="btn-primary">Create Admin Account</button>
    </form>
    <a href="login.php" class="btn-secondary">← Back to Sign In</a>
  <?php endif; ?>
</div>
</body>
</html>
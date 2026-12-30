<?php
require_once __DIR__ . '/config.php';

$error = '';
$loggedOut = isset($_GET['logged_out']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Please enter email and password.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND status = 'active'");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['role']      = $user['role'];
            $_SESSION['full_name'] = $user['full_name'];

            if ($user['role'] === 'admin') {
                header('Location: /stock/admin_dashboard.php'); exit;
            } elseif ($user['role'] === 'stock_manager') {
                header('Location: /stock/manager_dashboard.php'); exit;
            } else {
                header('Location: /stock/staff_dashboard.php'); exit;
            }
        } else {
            $error = 'Invalid credentials or inactive account.';
        }
    }
}

$adminExists = false;
try {
    $adminExists = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn() > 0;
} catch (Exception $e) { $adminExists = false; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign In — DIVINE CATERING | Stock Management System</title>
<style>
  /* ============================================================
     BASE
     ============================================================ */
  *{margin:0;padding:0;box-sizing:border-box;font-family:'Segoe UI',Tahoma,sans-serif;}
  html, body { height: 100%; }
  body {
    background: #0f172a;
    color: #1e293b;
    overflow-x: hidden;
    min-height: 100vh;
    display: flex;
  }

  /* ============================================================
     LEFT BRAND PANEL
     ============================================================ */
  .brand-pane {
    flex: 1.1;
    background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 50%, #2a5298 100%);
    color: #fff;
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 60px 50px;
  }

  /* Floating gradient blobs */
  .blob {
    position: absolute;
    border-radius: 50%;
    filter: blur(60px);
    opacity: .55;
    pointer-events: none;
    animation: drift 18s ease-in-out infinite;
  }
  .blob-1 { width: 420px; height: 420px; top: -140px; left: -120px;
            background: radial-gradient(circle, #3b82f6 0%, transparent 70%); }
  .blob-2 { width: 500px; height: 500px; bottom: -180px; right: -160px;
            background: radial-gradient(circle, #06b6d4 0%, transparent 70%);
            animation-delay: -6s; }
  .blob-3 { width: 320px; height: 320px; top: 40%; left: 45%;
            background: radial-gradient(circle, #8b5cf6 0%, transparent 70%);
            animation-delay: -12s; }

  @keyframes drift {
    0%,100% { transform: translate(0,0) scale(1); }
    33%     { transform: translate(30px,-40px) scale(1.08); }
    66%     { transform: translate(-25px,30px) scale(.95); }
  }

  /* Faint floating particles */
  .particles {
    position: absolute; inset: 0; pointer-events: none;
    background-image:
      radial-gradient(1px 1px at 20% 30%, rgba(255,255,255,.35) 50%, transparent 50%),
      radial-gradient(1px 1px at 80% 15%, rgba(255,255,255,.25) 50%, transparent 50%),
      radial-gradient(1.5px 1.5px at 55% 70%, rgba(255,255,255,.3) 50%, transparent 50%),
      radial-gradient(1px 1px at 35% 85%, rgba(255,255,255,.25) 50%, transparent 50%),
      radial-gradient(1px 1px at 90% 60%, rgba(255,255,255,.3) 50%, transparent 50%);
    animation: twinkle 6s ease-in-out infinite alternate;
  }
  @keyframes twinkle {
    from { opacity: .7; }
    to   { opacity: 1; }
  }

  /* Brand content */
  .brand-content {
    position: relative; z-index: 2;
    max-width: 520px;
    animation: fadeSlideRight .9s ease-out both;
  }
  @keyframes fadeSlideRight {
    from { opacity: 0; transform: translateX(-30px); }
    to   { opacity: 1; transform: translateX(0); }
  }

  .brand-badge {
    display: inline-flex; align-items: center; gap: 10px;
    padding: 8px 14px;
    background: rgba(255,255,255,.1);
    border: 1px solid rgba(255,255,255,.18);
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: .8px;
    text-transform: uppercase;
    color: #bae6fd;
    margin-bottom: 26px;
    backdrop-filter: blur(10px);
  }
  .brand-badge .dot {
    width: 8px; height: 8px; border-radius: 50%;
    background: #22d3ee;
    box-shadow: 0 0 12px #22d3ee;
    animation: pulseDot 1.5s ease-in-out infinite;
  }
  @keyframes pulseDot {
    0%,100% { opacity: 1; transform: scale(1); }
    50%     { opacity: .5; transform: scale(1.4); }
  }

  .brand-content h1 {
    font-size: 44px;
    font-weight: 800;
    line-height: 1.1;
    letter-spacing: -.5px;
    margin-bottom: 14px;
  }
  .brand-content h1 span {
    background: linear-gradient(90deg, #22d3ee, #60a5fa, #a78bfa);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    background-size: 200% 100%;
    animation: gradientShift 6s linear infinite;
  }
  @keyframes gradientShift {
    from { background-position: 0% 50%; }
    to   { background-position: 200% 50%; }
  }
  .brand-content p.tagline {
    font-size: 16px;
    color: #cbd5e1;
    margin-bottom: 30px;
    line-height: 1.6;
  }

  /* Feature list */
  .feature-list { list-style: none; margin-top: 10px; }
  .feature-list li {
    display: flex; align-items: center; gap: 12px;
    padding: 10px 0;
    font-size: 14px;
    color: #e2e8f0;
    animation: fadeSlideRight 1s ease-out both;
  }
  .feature-list li:nth-child(1) { animation-delay: .2s; }
  .feature-list li:nth-child(2) { animation-delay: .35s; }
  .feature-list li:nth-child(3) { animation-delay: .5s; }
  .feature-list li:nth-child(4) { animation-delay: .65s; }
  .feature-list .feat-icon {
    width: 34px; height: 34px;
    border-radius: 9px;
    background: rgba(255,255,255,.12);
    border: 1px solid rgba(255,255,255,.18);
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 16px;
    flex-shrink: 0;
  }

  /* Decorative big logo */
  .brand-footer {
    position: absolute; bottom: 30px; left: 50px; right: 50px;
    display: flex; justify-content: space-between; align-items: center;
    font-size: 12px; color: rgba(255,255,255,.55);
    z-index: 2;
  }

  /* ============================================================
     RIGHT FORM PANEL
     ============================================================ */
  .form-pane {
    flex: 1;
    background: #f8fafc;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 30px;
    position: relative;
    overflow-y: auto;
  }
  .form-wrap {
    width: 100%;
    max-width: 430px;
    animation: fadeSlideUp .8s ease-out both;
  }
  @keyframes fadeSlideUp {
    from { opacity: 0; transform: translateY(24px); }
    to   { opacity: 1; transform: translateY(0); }
  }

  .logo-mark {
    display: inline-flex; align-items: center; justify-content: center;
    width: 56px; height: 56px;
    border-radius: 14px;
    background: linear-gradient(135deg, #2a5298, #1e3c72);
    color: #fff;
    font-size: 26px;
    margin-bottom: 18px;
    box-shadow: 0 10px 26px rgba(42,82,152,.35);
  }

  .form-wrap h2 {
    font-size: 26px;
    color: #0f172a;
    font-weight: 800;
    margin-bottom: 6px;
    letter-spacing: -.4px;
  }
  .form-wrap .subtitle {
    font-size: 14px;
    color: #64748b;
    margin-bottom: 26px;
  }

  /* Alerts */
  .alert {
    padding: 12px 14px;
    border-radius: 10px;
    font-size: 13px;
    margin-bottom: 16px;
    display: flex; align-items: center; gap: 8px;
    animation: shake .4s ease;
  }
  .alert-error  { background: #fee2e2; color: #991b1b; border-left: 4px solid #ef4444; }
  .alert-success{ background: #d1fae5; color: #065f46; border-left: 4px solid #10b981; }
  @keyframes shake {
    0%,100% { transform: translateX(0); }
    25%     { transform: translateX(-4px); }
    75%     { transform: translateX(4px); }
  }

  /* Input fields */
  .field { margin-bottom: 16px; position: relative; }
  .field label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: #475569;
    letter-spacing: .3px;
    text-transform: uppercase;
    margin-bottom: 6px;
  }
  .field .input-wrap { position: relative; }
  .field .input-icon {
    position: absolute;
    left: 14px; top: 50%; transform: translateY(-50%);
    color: #94a3b8;
    font-size: 14px;
    pointer-events: none;
  }
  .field input {
    width: 100%;
    padding: 13px 14px 13px 40px;
    border: 1.5px solid #e2e8f0;
    border-radius: 10px;
    font-size: 14px;
    background: #fff;
    color: #1e293b;
    transition: .25s;
  }
  .field input:hover { border-color: #cbd5e1; }
  .field input:focus {
    outline: none;
    border-color: #2a5298;
    box-shadow: 0 0 0 4px rgba(42,82,152,.12);
    background: #fff;
  }
  .field .toggle-pwd {
    position: absolute;
    right: 8px; top: 50%; transform: translateY(-50%);
    background: none; border: none;
    cursor: pointer;
    padding: 6px 8px;
    font-size: 14px;
    color: #64748b;
    border-radius: 6px;
  }
  .field .toggle-pwd:hover { background: #f1f5f9; color: #2a5298; }

  /* Primary button */
  .btn-primary {
    width: 100%;
    padding: 14px;
    background: linear-gradient(135deg, #2a5298, #1e3c72);
    color: #fff;
    border: none;
    border-radius: 10px;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    transition: .25s;
    box-shadow: 0 8px 20px rgba(42,82,152,.3);
    position: relative;
    overflow: hidden;
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
  }
  .btn-primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 12px 26px rgba(42,82,152,.4);
  }
  .btn-primary:active { transform: translateY(0); }
  .btn-primary::after {
    content: ''; position: absolute; top: 0; left: -100%;
    width: 100%; height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,.25), transparent);
    transition: left .7s;
  }
  .btn-primary:hover::after { left: 100%; }

  /* Spinner for loading state */
  .btn-primary .spinner {
    display: none;
    width: 14px; height: 14px;
    border: 2px solid rgba(255,255,255,.4);
    border-top-color: #fff;
    border-radius: 50%;
    animation: spin .8s linear infinite;
  }
  .btn-primary.loading { pointer-events: none; opacity: .85; }
  .btn-primary.loading .spinner { display: inline-block; }
  @keyframes spin { to { transform: rotate(360deg); } }

  /* Divider */
  .divider {
    display: flex; align-items: center;
    color: #94a3b8; font-size: 12px;
    margin: 22px 0 18px;
    text-transform: uppercase; letter-spacing: 1px;
    font-weight: 600;
  }
  .divider::before, .divider::after {
    content: ''; flex: 1; height: 1px; background: #e2e8f0;
  }
  .divider::before { margin-right: 12px; }
  .divider::after  { margin-left: 12px; }

  /* Register link */
  .btn-register {
    display: flex;
    width: 100%;
    padding: 12px;
    background: #fff;
    color: #2a5298;
    border: 2px solid #2a5298;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 700;
    text-align: center;
    text-decoration: none;
    align-items: center; justify-content: center; gap: 8px;
    transition: .25s;
  }
  .btn-register:hover {
    background: #2a5298;
    color: #fff;
    transform: translateY(-1px);
    box-shadow: 0 8px 20px rgba(42,82,152,.3);
  }

  /* Hint */
  .hint {
    text-align: center;
    font-size: 12px;
    color: #94a3b8;
    margin-top: 16px;
    line-height: 1.6;
  }
  .hint strong { color: #2a5298; }

  /* ============================================================
     RESPONSIVE — hide brand pane on small screens
     ============================================================ */
  @media (max-width: 900px) {
    body { flex-direction: column; }
    .brand-pane { padding: 40px 24px; min-height: 320px; }
    .brand-content h1 { font-size: 32px; }
    .feature-list { display: none; }
    .brand-footer { display: none; }
  }
  @media (max-width: 520px) {
    .form-pane { padding: 26px 18px; }
    .form-wrap h2 { font-size: 22px; }
  }
</style>
</head>
<body>

  <!-- LEFT — Brand panel -->
  <section class="brand-pane">
    <div class="blob blob-1"></div>
    <div class="blob blob-2"></div>
    <div class="blob blob-3"></div>
    <div class="particles"></div>

    <div class="brand-content">
      <div class="brand-badge">
        <span class="dot"></span>
        Stock Management · v2
      </div>
      <h1>
        DIVINE <span>CATERING</span><br>
        Stock Management System
      </h1>
      <p class="tagline">
        Smart inventory control, real-time stock movement tracking, department
        requests &amp; approval workflows — all in one professional dashboard.
      </p>

      <ul class="feature-list">
        <li>
          <span class="feat-icon">📦</span>
          <span>Live stock &amp; low-stock alerts</span>
        </li>
        <li>
          <span class="feat-icon">📝</span>
          <span>Request approvals from any department</span>
        </li>
        <li>
          <span class="feat-icon">📊</span>
          <span>Daily reports, print &amp; CSV export</span>
        </li>
        <li>
          <span class="feat-icon">⏰</span>
          <span>Attendance tracking for all staff</span>
        </li>
      </ul>
    </div>

    <div class="brand-footer">
      <span>© <?= date('Y') ?> Divine Catering</span>
      <span>Secure · Role-based · Reliable</span>
    </div>
  </section>

  <!-- RIGHT — Login form -->
  <section class="form-pane">
    <div class="form-wrap">

      <div class="logo-mark">📦</div>
      <h2>Welcome back</h2>
      <p class="subtitle">Sign in to access your dashboard</p>

      <?php if ($loggedOut && !$error): ?>
        <div class="alert alert-success">✅ You have been logged out successfully.</div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <form method="POST" autocomplete="off" id="loginForm">
        <div class="field">
          <label for="email">Email address</label>
          <div class="input-wrap">
            <span class="input-icon">✉️</span>
            <input type="email" id="email" name="email" placeholder="you@company.com"
                   required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
          </div>
        </div>

        <div class="field">
          <label for="password">Password</label>
          <div class="input-wrap">
            <span class="input-icon">🔒</span>
            <input type="password" id="password" name="password" placeholder="Enter your password" required>
            <button type="button" class="toggle-pwd" id="togglePwd" title="Show / hide password">👁️</button>
          </div>
        </div>

        <button type="submit" class="btn-primary" id="loginBtn">
          <span class="spinner"></span>
          <span id="loginBtnText">Sign In</span>
        </button>
      </form>

      <div class="divider">or</div>

      <a href="/stock/register.php" class="btn-register">➕ Create New Account</a>

      <p class="hint">
        <?php if ($adminExists): ?>
          An administrator already exists.<br>
          Sign in to manage staff, departments &amp; stock.
        <?php else: ?>
          No administrator exists yet.<br>
          Click <strong>Create New Account</strong> to register the first admin.
        <?php endif; ?>
      </p>

    </div>
  </section>

<script>
  /* ---------- Password visibility toggle ---------- */
  document.getElementById('togglePwd').addEventListener('click', function () {
    const pwd = document.getElementById('password');
    if (pwd.type === 'password') {
      pwd.type = 'text';
      this.textContent = '🙈';
    } else {
      pwd.type = 'password';
      this.textContent = '👁️';
    }
  });

  /* ---------- Loading state on submit ---------- */
  document.getElementById('loginForm').addEventListener('submit', function () {
    const btn = document.getElementById('loginBtn');
    const txt = document.getElementById('loginBtnText');
    btn.classList.add('loading');
    txt.textContent = 'Signing in...';
  });
</script>
</body>
</html>
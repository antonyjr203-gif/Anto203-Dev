<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/assets/logo_data.php';

if (isLoggedIn()) {
    $u = authUser();
    header('Location: ' . BASE_URL . ($u['role'] === 'admin' ? '/master/dashboard.php' : '/dashboard.php'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $pass     = $_POST['password'] ?? '';
    if (login($username, $pass)) {
        $u = authUser();
        header('Location: ' . BASE_URL . ($u['role'] === 'admin' ? '/master/dashboard.php' : '/dashboard.php'));
        exit;
    } else {
        $error = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login - <?php echo APP_NAME; ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="<?php echo BASE_URL; ?>/assets/css/style.css" rel="stylesheet">
</head>
<body>
<div class="login-wrap">
  <div class="login-card shadow-lg">
    <div class="login-logo">
      <div style="width:72px;height:72px;border-radius:18px;overflow:hidden;margin:0 auto 14px;background:#fff;display:flex;align-items:center;justify-content:center;box-shadow:0 8px 20px rgba(0,0,0,.08)">
        <img src="<?= LOGO_BASE64 ?>" alt="<?= htmlspecialchars(COMPANY_NAME) ?>" style="max-width:100%;max-height:100%;display:block">
      </div>
      <h3><?php echo COMPANY_NAME; ?></h3>
      <p class="text-muted mb-0">Deviation Control System</p>
    </div>

    <hr>

    <?php if ($error): ?>
    <div class="alert alert-danger py-2 mb-3">
      <i class="bi bi-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
    </div>
    <?php endif; ?>
    <?php if (isset($_GET['timeout'])): ?>
    <div class="alert alert-warning py-2 mb-3">
      <i class="bi bi-clock me-2"></i>Session expired. Please log in again.
    </div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <div class="mb-3">
        <label class="form-label fw-semibold">Username</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-person"></i></span>
          <input type="text" class="form-control" name="username" required autofocus
                 value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                 placeholder="Enter your username">
        </div>
      </div>
      <div class="mb-4">
        <label class="form-label fw-semibold">Password</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-lock"></i></span>
          <input type="password" class="form-control" name="password" required
                 placeholder="........" id="pwdField">
          <button type="button" class="btn btn-outline-secondary" onclick="togglePwd()" tabindex="-1">
            <i class="bi bi-eye" id="eyeIcon"></i>
          </button>
        </div>
      </div>
      <button type="submit" class="btn btn-zt w-100 py-2 fw-semibold">
        <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
      </button>
    </form>

    <div class="text-center mt-3 text-muted" style="font-size:11px">
      &copy; <?php echo date('Y'); ?> <?php echo COMPANY_NAME; ?> | Deviation Control System
    </div>
  </div>
</div>
<script>
function togglePwd() {
    const f = document.getElementById('pwdField');
    const i = document.getElementById('eyeIcon');
    f.type = f.type === 'password' ? 'text' : 'password';
    i.className = f.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
}
</script>
</body>
</html>

<?php
/**
 * ZT Deviation System — One-Click Installer
 * Visit http://your-server/deviation_system/setup/install.php once.
 * DELETE this file after successful installation.
 */

define('INSTALL_LOCK', __DIR__ . '/installed.lock');

if (file_exists(INSTALL_LOCK)) {
    die('<div style="font-family:sans-serif;padding:30px;max-width:600px;margin:40px auto;background:#fff3cd;border:1px solid #ffc107;border-radius:8px">
         <h2>⚠️ Already Installed</h2>
         <p>The system is already installed. For security, please <strong>delete</strong> the <code>setup/</code> folder from your server.</p>
         <a href="../index.php">Go to Login →</a></div>');
}

$step    = $_GET['step'] ?? '1';
$errors  = [];
$success = false;

if ($step === '2' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $dbHost = trim($_POST['db_host'] ?? 'localhost');
    $dbUser = trim($_POST['db_user'] ?? '');
    $dbPass = $_POST['db_pass'] ?? '';
    $dbName = trim($_POST['db_name'] ?? 'deviation_system');
    $baseUrl= rtrim(trim($_POST['base_url'] ?? ''), '/');
    $adminEmail = trim($_POST['admin_email'] ?? '');
    $adminPass  = $_POST['admin_pass'] ?? '';
    $adminName  = trim($_POST['admin_name'] ?? 'System Admin');

    if (!$dbUser)       $errors[] = 'Database username is required.';
    if (!$dbName)       $errors[] = 'Database name is required.';
    if (!$baseUrl)      $errors[] = 'Base URL is required.';
    if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid admin email is required.';
    if (strlen($adminPass) < 6) $errors[] = 'Admin password must be at least 6 characters.';

    if (empty($errors)) {
        // Test connection
        try {
            $pdo = new PDO("mysql:host=$dbHost;charset=utf8mb4", $dbUser, $dbPass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

            // Create DB if not exists
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `$dbName`");

            // Run schema
            $sql = file_get_contents(__DIR__ . '/../db/schema.sql');
            // Remove the CREATE DATABASE / USE lines (already done)
            $sql = preg_replace('/^CREATE DATABASE.*?;/ms', '', $sql);
            $sql = preg_replace('/^USE.*?;/ms', '', $sql);
            // Execute statement by statement
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
                if ($stmt) $pdo->exec($stmt);
            }

            // Insert admin user (replace placeholder)
            $hash = password_hash($adminPass, PASSWORD_DEFAULT);
            $pdo->prepare("DELETE FROM users WHERE email=?")->execute([$adminEmail]);
            $pdo->prepare("INSERT INTO users (name,email,password,role,user_type,active) VALUES (?,?,?,'admin',NULL,1)")
                ->execute([$adminName, $adminEmail, $hash]);

            // Write config
            $configContent = <<<PHP
<?php
// ============================================================
//  ZT DEVIATION SYSTEM — Configuration (auto-generated)
// ============================================================
define('APP_NAME', 'Zettaone Deviation System');
define('COMPANY_NAME',  'Zettaone Technologies');
define('BASE_URL',      '$baseUrl');

define('DB_HOST', '$dbHost');
define('DB_USER', '$dbUser');
define('DB_PASS', '$dbPass');
define('DB_NAME', '$dbName');

define('MAIL_ENABLED',   false);
define('MAIL_DRIVER',    'smtp');
define('SMTP_HOST',      'smtp.gmail.com');
define('SMTP_PORT',      587);
define('SMTP_SECURE',    'tls');
define('SMTP_AUTH',      true);
define('SMTP_USER',      'your_email@gmail.com');
define('SMTP_PASS',      'your_app_password');
define('MAIL_FROM',      'your_email@gmail.com');
define('MAIL_FROM_NAME', 'ZT Deviation System');

define('DRF_EXT_PREFIX', 'ZT-DRF-EXT-');
define('DRF_INT_PREFIX', 'ZT-DRF-INT-');
define('SESSION_TIMEOUT', 7200);
PHP;
            file_put_contents(__DIR__ . '/../includes/config.php', $configContent);
            // Create lock file
            file_put_contents(INSTALL_LOCK, date('Y-m-d H:i:s'));
            $success = true;

        } catch (PDOException $e) {
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ZT Deviation System – Installer</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#1e3a5f;font-family:'Segoe UI',sans-serif}
.install-card{background:#fff;border-radius:12px;padding:36px;max-width:600px;margin:40px auto}
h3{color:#1e3a5f;font-weight:700}
.step-badge{background:#1e3a5f;color:#fff;border-radius:50%;width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;margin-right:8px}
</style>
</head>
<body>
<div class="install-card shadow-lg">
  <div class="text-center mb-4">
    <div style="font-size:3rem">🛡️</div>
    <h3>ZT Deviation System</h3>
    <p class="text-muted">One-Click Installer</p>
  </div>

  <?php if ($success): ?>
  <div class="alert alert-success">
    <h5>✅ Installation Complete!</h5>
    <p>Your ZT Deviation System is ready. Here's what was done:</p>
    <ul>
      <li>Database and all tables created</li>
      <li>Admin account created</li>
      <li>Configuration file written</li>
    </ul>
    <hr>
    <p class="mb-1"><strong>⚠️ Security:</strong> Delete the <code>setup/</code> folder from your server immediately!</p>
  </div>
  <a href="../index.php" class="btn btn-success w-100 py-2">
    🚀 Go to Login Page →
  </a>

  <?php else: ?>

  <?php if (!empty($errors)): ?>
  <div class="alert alert-danger"><strong>Please fix these errors:</strong><ul class="mb-0 mt-1"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <!-- Step 1: Check requirements -->
  <?php if ($step === '1'): ?>
  <h5><span class="step-badge">1</span>System Requirements</h5>
  <?php
  $checks = [
    'PHP >= 7.4' => version_compare(PHP_VERSION, '7.4.0', '>='),
    'PDO MySQL'  => extension_loaded('pdo_mysql'),
    'OpenSSL'    => extension_loaded('openssl'),
    'config.php writable' => is_writable(__DIR__ . '/../includes/'),
    'db/ folder exists'   => file_exists(__DIR__ . '/../db/schema.sql'),
  ];
  $allOk = !in_array(false, $checks);
  ?>
  <table class="table table-sm">
    <?php foreach ($checks as $label => $ok): ?>
    <tr>
      <td><?= $label ?></td>
      <td><span class="badge bg-<?= $ok?'success':'danger' ?>"><?= $ok?'✓ OK':'✗ FAIL' ?></span></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php if ($allOk): ?>
  <a href="install.php?step=2" class="btn w-100 py-2" style="background:#1e3a5f;color:#fff">Continue to Configuration →</a>
  <?php else: ?>
  <div class="alert alert-danger">Please fix the failed checks before continuing.</div>
  <?php endif; ?>

  <?php elseif ($step === '2'): ?>
  <h5><span class="step-badge">2</span>Database & Admin Configuration</h5>
  <form method="post">
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">DB Host</label>
        <input type="text" class="form-control" name="db_host" value="<?= htmlspecialchars($_POST['db_host'] ?? 'localhost') ?>" required>
      </div>
      <div class="col-md-6">
        <label class="form-label">Database Name</label>
        <input type="text" class="form-control" name="db_name" value="<?= htmlspecialchars($_POST['db_name'] ?? 'deviation_system') ?>" required>
      </div>
      <div class="col-md-6">
        <label class="form-label">DB Username</label>
        <input type="text" class="form-control" name="db_user" value="<?= htmlspecialchars($_POST['db_user'] ?? 'root') ?>" required>
      </div>
      <div class="col-md-6">
        <label class="form-label">DB Password</label>
        <input type="password" class="form-control" name="db_pass" value="">
      </div>
      <div class="col-12">
        <label class="form-label">Base URL (no trailing slash)</label>
        <input type="text" class="form-control" name="base_url"
               value="<?= htmlspecialchars($_POST['base_url'] ?? 'http://localhost/deviation_system') ?>" required>
        <div class="form-text">Example: http://localhost/deviation_system or https://yourdomain.com/dv</div>
      </div>
      <hr>
      <div class="col-12"><h6>Admin Account</h6></div>
      <div class="col-md-4">
        <label class="form-label">Admin Name</label>
        <input type="text" class="form-control" name="admin_name" value="<?= htmlspecialchars($_POST['admin_name'] ?? 'System Admin') ?>" required>
      </div>
      <div class="col-md-4">
        <label class="form-label">Admin Email</label>
        <input type="email" class="form-control" name="admin_email" value="<?= htmlspecialchars($_POST['admin_email'] ?? '') ?>" required>
      </div>
      <div class="col-md-4">
        <label class="form-label">Admin Password</label>
        <input type="password" class="form-control" name="admin_pass" minlength="6" required>
      </div>
      <div class="col-12">
        <button type="submit" class="btn w-100 py-2" style="background:#1e3a5f;color:#fff">
          🚀 Install Now
        </button>
      </div>
    </div>
  </form>
  <?php endif; ?>
  <?php endif; ?>
</div>
</body>
</html>

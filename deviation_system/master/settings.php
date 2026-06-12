<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/layout.php';
requireAdmin();

$base    = BASE_URL;
$cfgFile = __DIR__ . '/../includes/config.php';
$errors  = [];

// Read current config values for display
$current = [
    'mail_enabled'   => MAIL_ENABLED,
    'smtp_host'      => SMTP_HOST,
    'smtp_port'      => SMTP_PORT,
    'smtp_user'      => SMTP_USER,
    'mail_from'      => MAIL_FROM,
    'mail_from_name' => MAIL_FROM_NAME,
    'smtp_secure'    => SMTP_SECURE,
];

// Test mail action
if (isset($_GET['test_mail'])) {
    require_once __DIR__ . '/../includes/mailer.php';
    $u = authUser();
    $ok = sendMail($u['email'], $u['name'], COMPANY_NAME . ' Deviation – Mail Test', '
    <div style="font-family:Arial,sans-serif;padding:20px">
        <h2 style="color:#1e3a5f">✅ Mail Configuration Working</h2>
        <p>This test email confirms your SMTP settings are correctly configured.</p>
        <p style="color:#888">Sent from " . COMPANY_NAME . " Deviation System</p>
    </div>');
    setFlash($ok ? 'success' : 'danger', $ok ? 'Test email sent to ' . $u['email'] : 'Failed to send test email. Check SMTP settings in config.php.');
    header("Location: settings.php"); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mailEnabled  = isset($_POST['mail_enabled']) ? 'true' : 'false';
    $smtpHost     = trim($_POST['smtp_host'] ?? '');
    $smtpPort     = (int)($_POST['smtp_port'] ?? 587);
    $smtpSecure   = $_POST['smtp_secure'] ?? 'tls';
    $smtpUser     = trim($_POST['smtp_user'] ?? '');
    $smtpPass     = $_POST['smtp_pass'] ?? '';
    $mailFrom     = trim($_POST['mail_from'] ?? '');
    $mailFromName = trim($_POST['mail_from_name'] ?? '');
    $baseUrl      = rtrim(trim($_POST['base_url'] ?? ''), '/');
    $companyName  = trim($_POST['company_name'] ?? '');

    if ($smtpHost && !filter_var($smtpHost, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))
        $errors[] = 'SMTP host appears invalid.';

    if (empty($errors)) {
        // Read current config file and replace values
        $cfg = file_get_contents($cfgFile);

        $replace = [
            "/define\('MAIL_ENABLED',\s*[^)]+\)/" => "define('MAIL_ENABLED',   $mailEnabled)",
            "/define\('SMTP_HOST',\s*'[^']*'\)/"   => "define('SMTP_HOST',      '$smtpHost')",
            "/define\('SMTP_PORT',\s*\d+\)/"        => "define('SMTP_PORT',      $smtpPort)",
            "/define\('SMTP_SECURE',\s*'[^']*'\)/"  => "define('SMTP_SECURE',    '$smtpSecure')",
            "/define\('SMTP_USER',\s*'[^']*'\)/"    => "define('SMTP_USER',      '$smtpUser')",
            "/define\('MAIL_FROM',\s*'[^']*'\)/"    => "define('MAIL_FROM',      '$mailFrom')",
            "/define\('MAIL_FROM_NAME',\s*'[^']*'\)/"=> "define('MAIL_FROM_NAME', '$mailFromName')",
            "/define\('BASE_URL',\s*'[^']*'\)/"     => "define('BASE_URL',      '$baseUrl')",
            "/define\('COMPANY_NAME',\s*'[^']*'\)/" => "define('COMPANY_NAME',  '$companyName')",
        ];

        // Only update SMTP pass if provided
        if ($smtpPass) {
            $replace["/define\('SMTP_PASS',\s*'[^']*'\)/"] = "define('SMTP_PASS',      '$smtpPass')";
        }

        foreach ($replace as $pattern => $replacement) {
            $cfg = preg_replace($pattern, $replacement, $cfg);
        }

        if (file_put_contents($cfgFile, $cfg)) {
            setFlash('success', 'Settings saved successfully. Refresh to see changes.');
        } else {
            setFlash('danger', 'Could not write config file. Check file permissions.');
        }
        header("Location: settings.php"); exit;
    }
}

render_header('System Settings', 'm_settings');
?>

<div class="row">
  <div class="col-lg-8">

    <!-- Email Settings -->
    <div class="card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h6><i class="bi bi-envelope-gear me-2"></i>Email / SMTP Settings</h6>
        <a href="settings.php?test_mail=1" class="btn btn-sm btn-outline-light"
           onclick="return confirm('Send test email to your admin address?')">
          <i class="bi bi-send me-1"></i>Send Test Email
        </a>
      </div>
      <div class="card-body">
        <?php if ($errors): ?>
        <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>

        <form method="post">
          <div class="mb-3">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" name="mail_enabled" id="mailEnabled"
                     <?= MAIL_ENABLED ? 'checked' : '' ?>>
              <label class="form-check-label fw-bold" for="mailEnabled">
                Enable Email Notifications
              </label>
            </div>
            <div class="form-text">When disabled, no emails will be sent (useful for testing).</div>
          </div>

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">SMTP Host</label>
              <input type="text" class="form-control" name="smtp_host" value="<?= h($current['smtp_host']) ?>"
                     placeholder="smtp.gmail.com">
            </div>
            <div class="col-md-3">
              <label class="form-label">SMTP Port</label>
              <input type="number" class="form-control" name="smtp_port" value="<?= h($current['smtp_port']) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">Encryption</label>
              <select class="form-select" name="smtp_secure">
                <option value="tls" <?= $current['smtp_secure']==='tls'?'selected':'' ?>>TLS (587)</option>
                <option value="ssl" <?= $current['smtp_secure']==='ssl'?'selected':'' ?>>SSL (465)</option>
                <option value=""   <?= $current['smtp_secure']===''   ?'selected':'' ?>>None</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">SMTP Username / Email</label>
              <input type="email" class="form-control" name="smtp_user" value="<?= h($current['smtp_user']) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">SMTP Password / App Password</label>
              <input type="password" class="form-control" name="smtp_pass" placeholder="Leave blank to keep current">
              <div class="form-text">For Gmail: use an <a href="https://myaccount.google.com/apppasswords" target="_blank">App Password</a>.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">From Email</label>
              <input type="email" class="form-control" name="mail_from" value="<?= h($current['mail_from']) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">From Name</label>
              <input type="text" class="form-control" name="mail_from_name" value="<?= h($current['mail_from_name']) ?>">
            </div>
          </div>

          <div class="section-header mt-3">Application Settings</div>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Base URL</label>
              <input type="text" class="form-control" name="base_url" value="<?= h(BASE_URL) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">Company Name</label>
              <input type="text" class="form-control" name="company_name" value="<?= h(COMPANY_NAME) ?>">
            </div>
          </div>

          <div class="mt-3">
            <button type="submit" class="btn btn-zt">
              <i class="bi bi-floppy me-1"></i>Save Settings
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Approver Assignment -->
    <div class="card mb-3">
      <div class="card-header"><h6><i class="bi bi-people me-2"></i>Current Approval Chain Users</h6></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm table-zt mb-0">
            <thead><tr><th>Step</th><th>Approver Role</th><th>Assigned User</th><th>Email</th><th></th></tr></thead>
            <tbody>
              <?php foreach (APPROVAL_STEPS as $seq => $step):
                $approver = dbFetch("SELECT name, email FROM users WHERE user_type=? AND active=1 LIMIT 1", [$step['type']]);
              ?>
              <tr>
                <td><span class="badge bg-secondary"><?= $seq ?></span></td>
                <td><?= h($step['label']) ?></td>
                <td><?= $approver ? h($approver['name']) : '<span class="text-danger">Not Assigned</span>' ?></td>
                <td><?= $approver ? h($approver['email']) : '—' ?></td>
                <td>
                  <a href="<?= $base ?>/master/users.php?type=<?= $step['type'] ?>" class="btn btn-sm btn-outline-primary">
                    <?= $approver ? 'Change' : 'Assign' ?>
                  </a>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="card-footer text-muted" style="font-size:12px">
        <i class="bi bi-info-circle me-1"></i>
        Each approver role must have at least one active user. Go to <a href="<?= $base ?>/master/users.php">User Management</a> to add users.
      </div>
    </div>

  </div>

  <div class="col-lg-4">
    <div class="card mb-3">
      <div class="card-header"><h6><i class="bi bi-info-circle me-2"></i>System Info</h6></div>
      <div class="card-body" style="font-size:13px">
        <table class="table table-sm table-borderless mb-0">
          <tr><td>PHP Version</td><td><?= PHP_VERSION ?></td></tr>
          <tr><td>App Name</td><td><?= APP_NAME ?></td></tr>
          <tr><td>Company</td><td><?= COMPANY_NAME ?></td></tr>
          <tr><td>Mail</td><td><span class="badge bg-<?= MAIL_ENABLED?'success':'secondary' ?>"><?= MAIL_ENABLED?'Enabled':'Disabled' ?></span></td></tr>
          <tr><td>Total DVs</td><td><?= dbFetch("SELECT COUNT(*) c FROM deviations")['c'] ?></td></tr>
          <tr><td>Total Users</td><td><?= dbFetch("SELECT COUNT(*) c FROM users WHERE role='user'")['c'] ?></td></tr>
        </table>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h6><i class="bi bi-envelope me-2"></i>Notification Flow</h6></div>
      <div class="card-body" style="font-size:12px">
        <ol class="ps-3">
          <li class="mb-1">AM creates DV → assigns MP → <strong>MP gets email</strong></li>
          <li class="mb-1">MP fills details → submits for approval → <strong>Step 1 approver gets email</strong></li>
          <li class="mb-1">Each approver approves → <strong>next approver gets email</strong> automatically</li>
          <li class="mb-1">Any approver rejects → <strong>MP gets email</strong> with reason</li>
          <li class="mb-1">MP clarifies → <strong>rejecting approver gets email</strong></li>
          <li class="mb-1">All approved → <strong>AM gets email</strong> (fully approved)</li>
        </ol>
      </div>
    </div>
  </div>
</div>

<?php render_footer(); ?>

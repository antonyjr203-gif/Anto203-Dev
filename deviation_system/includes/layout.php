<?php
// includes/layout.php  – call render_header($title) and render_footer()
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

function render_header(string $pageTitle = '', string $activeNav = ''): void {
    $u = authUser();
    $role = $u['role'] ?? '';
    $type = $u['user_type'] ?? '';
    $name = $u['name'] ?? 'Guest';
    $base = BASE_URL;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($pageTitle ?: APP_NAME) ?> | Zettaone Technologies</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="<?= $base ?>/assets/css/style.css" rel="stylesheet">
</head>
<body>

<!-- SIDEBAR -->
<nav id="sidebar">
  <div class="brand">
    <?php
      require_once __DIR__ . '/../assets/logo_data.php';
    ?>
    <div style="display:flex;align-items:center;gap:10px;padding:2px 0">
      <img src="<?= LOGO_BASE64 ?>" alt="<?= COMPANY_NAME ?>"
           style="height:42px;width:42px;object-fit:contain;border-radius:50%;background:#fff;padding:2px">
      <div>
        <div style="font-size:13px;font-weight:700;color:#fff;line-height:1.2"><?= COMPANY_NAME ?></div>
        <div style="font-size:10px;color:rgba(255,255,255,.55)">Deviation Control System</div>
      </div>
    </div>
  </div>

  <div class="py-2">
    <?php if ($role === 'admin'): ?>
      <div class="nav-section">Admin</div>
      <a href="<?= $base ?>/master/dashboard.php" class="nav-link <?= $activeNav==='m_dash'?'active':'' ?>">
        <i class="bi bi-speedometer2"></i> Dashboard
      </a>
      <a href="<?= $base ?>/master/users.php" class="nav-link <?= $activeNav==='m_users'?'active':'' ?>">
        <i class="bi bi-people"></i> User Management
      </a>
      <a href="<?= $base ?>/master/settings.php" class="nav-link <?= $activeNav==='m_settings'?'active':'' ?>">
        <i class="bi bi-gear"></i> Settings
      </a>
      <a href="<?= $base ?>/dv/list.php" class="nav-link <?= $activeNav==='dv_list'?'active':'' ?>">
        <i class="bi bi-journal-text"></i> All Deviations
      </a>

    <?php elseif ($type === 'initiator'): ?>
      <div class="nav-section">Initiator</div>
      <a href="<?= $base ?>/dashboard.php" class="nav-link <?= $activeNav==='dash'?'active':'' ?>">
        <i class="bi bi-house"></i> Dashboard
      </a>
      <a href="<?= $base ?>/dv/create.php" class="nav-link <?= $activeNav==='dv_create'?'active':'' ?>">
        <i class="bi bi-plus-circle"></i> New Deviation
      </a>
      <a href="<?= $base ?>/master/settings.php" class="nav-link <?= $activeNav==='m_settings'?'active':'' ?>">
        <i class="bi bi-gear"></i> Settings
      </a>
      <a href="<?= $base ?>/dv/list.php" class="nav-link <?= $activeNav==='dv_list'?'active':'' ?>">
        <i class="bi bi-journal-text"></i> My Deviations
      </a>

    <?php elseif ($type === 'drafter'): ?>
      <div class="nav-section">Drafter</div>
      <a href="<?= $base ?>/dashboard.php" class="nav-link <?= $activeNav==='dash'?'active':'' ?>">
        <i class="bi bi-house"></i> Dashboard
      </a>
      <a href="<?= $base ?>/master/settings.php" class="nav-link <?= $activeNav==='m_settings'?'active':'' ?>">
        <i class="bi bi-gear"></i> Settings
      </a>
      <a href="<?= $base ?>/dv/list.php" class="nav-link <?= $activeNav==='dv_list'?'active':'' ?>">
        <i class="bi bi-journal-text"></i> Assigned Deviations
      </a>

    <?php elseif ($type === 'implementer'): ?>
      <div class="nav-section">Implementer</div>
      <a href="<?= $base ?>/dashboard.php" class="nav-link <?= $activeNav==='dash'?'active':'' ?>">
        <i class="bi bi-house"></i> Dashboard
      </a>
      <a href="<?= $base ?>/dv/list.php?filter=pending_impl" class="nav-link <?= $activeNav==='impl_list'?'active':'' ?>">
        <i class="bi bi-tools"></i> Pending Implementation
      </a>
      <a href="<?= $base ?>/dv/list.php" class="nav-link <?= $activeNav==='dv_list'?'active':'' ?>">
        <i class="bi bi-journal-text"></i> All Deviations
      </a>

    <?php else: // approver ?>
      <div class="nav-section"><?= h(typeLabel($type)) ?></div>
      <a href="<?= $base ?>/dashboard.php" class="nav-link <?= $activeNav==='dash'?'active':'' ?>">
        <i class="bi bi-house"></i> Dashboard
      </a>
      <a href="<?= $base ?>/dv/list.php?filter=my_approvals" class="nav-link <?= $activeNav==='my_approvals'?'active':'' ?>">
        <i class="bi bi-check2-circle"></i> My Approvals
      </a>
    <?php endif; ?>

    <div class="nav-section">General</div>
    <a href="<?= $base ?>/dv/list.php" class="nav-link <?= $activeNav==='all_dv'?'active':'' ?>">
      <i class="bi bi-list-ul"></i> All Deviations
    </a>
  </div>

  <div class="user-card">
    <strong><?= h($name) ?></strong>
    <span><?= $role === 'admin' ? 'Admin' : h(typeLabel($type)) ?></span>
    <a href="<?= $base ?>/logout.php" class="d-block mt-2 text-warning text-decoration-none" style="font-size:12px">
      <i class="bi bi-box-arrow-right"></i> Logout
    </a>
  </div>
</nav>

<!-- MAIN WRAP -->
<div id="main-wrap">
  <!-- TOP BAR -->
  <div id="top-bar">
    <div class="d-flex align-items-center gap-3">
      <button id="sidebarToggle" class="btn btn-sm btn-outline-secondary d-md-none">
        <i class="bi bi-list"></i>
      </button>
      <h6><?= h($pageTitle) ?></h6>
    </div>
    <div class="d-flex align-items-center gap-2">
      <span class="badge bg-secondary"><?= h($name) ?></span>
      <a href="<?= $base ?>/logout.php" class="btn btn-sm btn-outline-danger">
        <i class="bi bi-box-arrow-right"></i>
      </a>
    </div>
  </div>

  <!-- PAGE CONTENT -->
  <div class="page-content">
    <?= showFlash() ?>
<?php
}

function render_footer(): void {
    $base = BASE_URL;
?>
  </div><!-- /page-content -->
</div><!-- /main-wrap -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $base ?>/assets/js/app.js"></script>
</body>
</html>
<?php
}

<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/layout.php';
requireAdmin();

// Stats
$totalUsers  = dbFetch("SELECT COUNT(*) c FROM users WHERE role='user'")['c'];
$activeUsers = dbFetch("SELECT COUNT(*) c FROM users WHERE role='user' AND active=1")['c'];
$totalDVs    = dbFetch("SELECT COUNT(*) c FROM deviations")['c'];
$inApproval  = dbFetch("SELECT COUNT(*) c FROM deviations WHERE status='in_approval'")['c'];
$approved    = dbFetch("SELECT COUNT(*) c FROM deviations WHERE status='approved'")['c'];
$rejected    = dbFetch("SELECT COUNT(*) c FROM deviations WHERE status IN('rejected','pending_clarification')")['c'];
$closed      = dbFetch("SELECT COUNT(*) c FROM deviations WHERE status='closed'")['c'];

$recentDVs = dbFetchAll(
    "SELECT d.*, u1.name am_name, u2.name drafter_name
     FROM deviations d
     LEFT JOIN users u1 ON u1.id=d.created_by
     LEFT JOIN users u2 ON u2.id=d.drafter_id
     ORDER BY d.updated_at DESC LIMIT 10"
);

$recentLogs = dbFetchAll(
    "SELECT dl.*, d.drf_id, u.name user_name
     FROM deviation_logs dl
     JOIN deviations d ON d.id=dl.deviation_id
     LEFT JOIN users u ON u.id=dl.user_id
     ORDER BY dl.created_at DESC LIMIT 8"
);

render_header('Master Dashboard', 'm_dash');
?>

<!-- Stats row -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-2">
    <div class="stat-card blue d-flex justify-content-between align-items-center">
      <div><h2><?= $totalDVs ?></h2><small>Total DVs</small></div>
      <i class="bi bi-journal-text"></i>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="stat-card teal d-flex justify-content-between align-items-center">
      <div><h2><?= $inApproval ?></h2><small>In Approval</small></div>
      <i class="bi bi-hourglass-split"></i>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="stat-card green d-flex justify-content-between align-items-center">
      <div><h2><?= $approved ?></h2><small>Approved</small></div>
      <i class="bi bi-check2-circle"></i>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="stat-card red d-flex justify-content-between align-items-center">
      <div><h2><?= $rejected ?></h2><small>Rejected/Pending</small></div>
      <i class="bi bi-x-circle"></i>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="stat-card amber d-flex justify-content-between align-items-center">
      <div><h2><?= $activeUsers ?></h2><small>Active Users</small></div>
      <i class="bi bi-people"></i>
    </div>
  </div>
  <div class="col-6 col-md-2">
    <div class="stat-card blue d-flex justify-content-between align-items-center">
      <div><h2><?= $closed ?></h2><small>Closed</small></div>
      <i class="bi bi-archive"></i>
    </div>
  </div>
</div>

<div class="row g-3">
  <!-- Recent Deviations -->
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h6><i class="bi bi-journal-text me-2"></i>Recent Deviations</h6>
        <a href="<?= BASE_URL ?>/dv/list.php" class="btn btn-sm btn-light">View All</a>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-zt table-hover mb-0">
            <thead>
              <tr><th>DRF ID</th><th>Customer</th><th>AM</th><th>MP</th><th>Status</th><th>Updated</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($recentDVs as $r): ?>
              <tr>
                <td><strong><?= h($r['drf_id']) ?></strong></td>
                <td><?= h($r['customer_name']) ?></td>
                <td><?= h($r['am_name']) ?></td>
                <td><?= h($r['drafter_name'] ?? '—') ?></td>
                <td><?= statusBadge($r['status']) ?></td>
                <td><?= date('d M y H:i', strtotime($r['updated_at'])) ?></td>
                <td>
                  <a href="<?= BASE_URL ?>/dv/view.php?id=<?= $r['id'] ?>" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-eye"></i>
                  </a>
                </td>
              </tr>
              <?php endforeach; ?>
              <?php if (empty($recentDVs)): ?>
              <tr><td colspan="7" class="text-center text-muted py-4">No deviations yet.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <!-- Activity log -->
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header">
        <h6><i class="bi bi-activity me-2"></i>Activity Log</h6>
      </div>
      <div class="card-body p-0">
        <ul class="list-group list-group-flush">
          <?php foreach ($recentLogs as $lg): ?>
          <li class="list-group-item" style="font-size:12px">
            <strong><?= h($lg['drf_id']) ?></strong>
            <span class="text-muted ms-1"><?= h($lg['action']) ?></span>
            <div class="text-muted"><?= h($lg['user_name'] ?? 'System') ?> · <?= date('d M H:i', strtotime($lg['created_at'])) ?></div>
          </li>
          <?php endforeach; ?>
          <?php if (empty($recentLogs)): ?>
          <li class="list-group-item text-center text-muted py-4">No activity yet.</li>
          <?php endif; ?>
        </ul>
      </div>
    </div>
  </div>
</div>

<?php render_footer(); ?>

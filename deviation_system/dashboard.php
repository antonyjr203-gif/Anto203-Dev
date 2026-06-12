<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/layout.php';
requireLogin();

$u    = authUser();
$type = $u['user_type'] ?? '';
$uid  = $u['id'];
$base = BASE_URL;

// Gather stats based on role
if ($type === 'initiator') {
    $myTotal   = dbFetch("SELECT COUNT(*) c FROM deviations WHERE created_by=?", [$uid])['c'];
    $myDraft   = dbFetch("SELECT COUNT(*) c FROM deviations WHERE created_by=? AND status='draft'", [$uid])['c'];
    $myPending = dbFetch("SELECT COUNT(*) c FROM deviations WHERE created_by=? AND status IN('submitted_to_drafter','drafter_filling','in_approval')", [$uid])['c'];
    $myApproved= dbFetch("SELECT COUNT(*) c FROM deviations WHERE created_by=? AND status='approved'", [$uid])['c'];
    $recent    = dbFetchAll("SELECT d.*, u.name drafter_name FROM deviations d LEFT JOIN users u ON u.id=d.drafter_id WHERE d.created_by=? ORDER BY d.created_at DESC LIMIT 8", [$uid]);
} elseif ($type === 'drafter') {
    $myTotal   = dbFetch("SELECT COUNT(*) c FROM deviations WHERE drafter_id=?", [$uid])['c'];
    $myFilling = dbFetch("SELECT COUNT(*) c FROM deviations WHERE drafter_id=? AND status IN('submitted_to_drafter','drafter_filling')", [$uid])['c'];
    $myPending = dbFetch("SELECT COUNT(*) c FROM deviations WHERE drafter_id=? AND status='in_approval'", [$uid])['c'];
    $myClarify = dbFetch("SELECT COUNT(*) c FROM deviations WHERE drafter_id=? AND status='pending_clarification'", [$uid])['c'];
    $recent    = dbFetchAll("SELECT * FROM deviations WHERE drafter_id=? ORDER BY updated_at DESC LIMIT 8", [$uid]);
} elseif ($type === 'implementer') {
    $myPending   = dbFetch("SELECT COUNT(*) c FROM deviations WHERE status IN('approved','pending_implementation')")['c'];
    $myClosed    = dbFetch("SELECT COUNT(*) c FROM deviations WHERE status='closed'")['c'];
    $recent      = dbFetchAll("SELECT * FROM deviations WHERE status IN('approved','pending_implementation','closed') ORDER BY updated_at DESC LIMIT 8", []);
} else {
    // Approver
    $myPending = dbFetch("SELECT COUNT(*) c FROM approval_workflow aw JOIN deviations d ON d.id=aw.deviation_id WHERE aw.approver_id=? AND aw.status='pending' AND d.status='in_approval' AND d.current_approval_seq=aw.seq", [$uid])['c'];
    $myApproved= dbFetch("SELECT COUNT(*) c FROM approval_workflow WHERE approver_id=? AND status='approved'", [$uid])['c'];
    $myRejected= dbFetch("SELECT COUNT(*) c FROM approval_workflow WHERE approver_id=? AND status='rejected'", [$uid])['c'];
    $recent    = dbFetchAll(
        "SELECT d.*, aw.status aw_status, aw.seq aw_seq FROM deviations d
         JOIN approval_workflow aw ON aw.deviation_id=d.id
         WHERE aw.approver_id=? ORDER BY d.updated_at DESC LIMIT 8", [$uid]);
}

render_header('Dashboard', 'dash');
?>

<div class="row g-3 mb-4">
<?php if ($type === 'initiator'): ?>
  <div class="col-6 col-md-3">
    <div class="stat-card blue d-flex justify-content-between align-items-center">
      <div><h2><?= $myTotal ?></h2><small>Total DVs</small></div>
      <i class="bi bi-journal-text"></i>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card amber d-flex justify-content-between align-items-center">
      <div><h2><?= $myDraft ?></h2><small>Draft</small></div>
      <i class="bi bi-pencil-square"></i>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card teal d-flex justify-content-between align-items-center">
      <div><h2><?= $myPending ?></h2><small>In Progress</small></div>
      <i class="bi bi-hourglass-split"></i>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card green d-flex justify-content-between align-items-center">
      <div><h2><?= $myApproved ?></h2><small>Approved</small></div>
      <i class="bi bi-check2-circle"></i>
    </div>
  </div>

<?php elseif ($type === 'implementer'): ?>
  <div class="col-6 col-md-4">
    <div class="stat-card amber d-flex justify-content-between align-items-center">
      <div><h2><?= $myPending ?></h2><small>Pending Implementation</small></div>
      <i class="bi bi-hourglass-split"></i>
    </div>
  </div>
  <div class="col-6 col-md-4">
    <div class="stat-card green d-flex justify-content-between align-items-center">
      <div><h2><?= $myClosed ?></h2><small>Closed DVs</small></div>
      <i class="bi bi-archive"></i>
    </div>
  </div>

<?php elseif ($type === 'drafter'): ?>
  <div class="col-6 col-md-3">
    <div class="stat-card blue d-flex justify-content-between align-items-center">
      <div><h2><?= $myTotal ?></h2><small>Assigned DVs</small></div>
      <i class="bi bi-journal-text"></i>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card amber d-flex justify-content-between align-items-center">
      <div><h2><?= $myFilling ?></h2><small>To Fill</small></div>
      <i class="bi bi-pencil"></i>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card teal d-flex justify-content-between align-items-center">
      <div><h2><?= $myPending ?></h2><small>In Approval</small></div>
      <i class="bi bi-hourglass-split"></i>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card red d-flex justify-content-between align-items-center">
      <div><h2><?= $myClarify ?></h2><small>Need Clarification</small></div>
      <i class="bi bi-exclamation-triangle"></i>
    </div>
  </div>

<?php else: // approver ?>
  <div class="col-6 col-md-4">
    <div class="stat-card amber d-flex justify-content-between align-items-center">
      <div><h2><?= $myPending ?></h2><small>Pending Approvals</small></div>
      <i class="bi bi-clock"></i>
    </div>
  </div>
  <div class="col-6 col-md-4">
    <div class="stat-card green d-flex justify-content-between align-items-center">
      <div><h2><?= $myApproved ?></h2><small>Approved</small></div>
      <i class="bi bi-check2-circle"></i>
    </div>
  </div>
  <div class="col-6 col-md-4">
    <div class="stat-card red d-flex justify-content-between align-items-center">
      <div><h2><?= $myRejected ?></h2><small>Rejected</small></div>
      <i class="bi bi-x-circle"></i>
    </div>
  </div>
<?php endif; ?>
</div>

<!-- Quick actions -->
<div class="row g-3 mb-4">
  <?php if ($type === 'initiator'): ?>
  <div class="col-auto">
    <a href="<?= $base ?>/dv/create.php" class="btn btn-zt">
      <i class="bi bi-plus-circle me-1"></i>New Deviation Request
    </a>
  </div>
  <?php endif; ?>
  <?php if ($type === 'drafter' && ($myFilling > 0 || $myClarify > 0)): ?>
  <div class="col-auto">
    <a href="<?= $base ?>/dv/list.php" class="btn btn-warning">
      <i class="bi bi-pencil me-1"></i>Fill Pending DVs
    </a>
  </div>
  <?php endif; ?>
  <?php if ($type === 'implementer' && $myPending > 0): ?>
  <div class="col-auto">
    <a href="<?= $base ?>/dv/list.php?filter=pending_impl" class="btn btn-success">
      <i class="bi bi-tools me-1"></i>Start Implementation
    </a>
  </div>
  <?php endif; ?>
  <?php if (!in_array($type,['initiator','drafter','implementer']) && $myPending > 0): ?>
  <div class="col-auto">
    <a href="<?= $base ?>/dv/list.php?filter=my_approvals" class="btn btn-warning">
      <i class="bi bi-check2-circle me-1"></i>Review Pending Approvals
    </a>
  </div>
  <?php endif; ?>
</div>

<!-- Recent DVs table -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <h6><i class="bi bi-clock-history me-2"></i>Recent Deviations</h6>
    <a href="<?= $base ?>/dv/list.php" class="btn btn-sm btn-light">View All</a>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-zt table-hover mb-0">
        <thead>
          <tr>
            <th>DRF ID</th><th>Customer</th><th>Product</th>
            <th>Origin</th><th>Status</th><th>Date</th><th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recent as $r): ?>
          <tr>
            <td><strong><?= h($r['drf_id']) ?></strong></td>
            <td><?= h($r['customer_name']) ?></td>
            <td><?= h($r['product_name']) ?></td>
            <td><span class="badge bg-<?= $r['deviation_origin']==='external'?'info':'warning' ?>"><?= ucfirst($r['deviation_origin']) ?></span></td>
            <td><?= statusBadge($r['status']) ?></td>
            <td><?= date('d M y', strtotime($r['created_at'])) ?></td>
            <td>
              <a href="<?= $base ?>/dv/view.php?id=<?= $r['id'] ?>" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-eye"></i>
              </a>
              <?php if ($type === 'drafter' && in_array($r['status'], ['submitted_to_drafter','drafter_filling','pending_clarification'])): ?>
              <a href="<?= $base ?>/dv/fill.php?id=<?= $r['id'] ?>" class="btn btn-sm btn-outline-warning ms-1">
                <i class="bi bi-pencil"></i>
              </a>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($recent)): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">No deviations found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php render_footer(); ?>

<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/layout.php';
requireLogin();

$base  = BASE_URL;
$u     = authUser();
$type  = $u['user_type'] ?? '';
$uid   = $u['id'];
$filter= $_GET['filter'] ?? '';
$search= trim($_GET['q'] ?? '');
$status= $_GET['status'] ?? '';

// Build WHERE clause
$where  = ['1=1'];
$params = [];

if (!isAdmin()) {
    if ($type === 'initiator') {
        $where[] = 'd.created_by = ?'; $params[] = $uid;
    } elseif ($type === 'drafter') {
        $where[] = 'd.drafter_id = ?'; $params[] = $uid;
    } elseif ($filter === 'my_approvals') {
        $where[] = 'EXISTS(SELECT 1 FROM approval_workflow aw WHERE aw.deviation_id=d.id AND aw.approver_id=? AND aw.status != "superseded")';
        $params[] = $uid;
    }
    // other approvers see all by default (they see only what's relevant)
}

if ($status) { $where[] = 'd.status = ?'; $params[] = $status; }
if ($search) {
    $where[] = '(d.drf_id LIKE ? OR d.customer_name LIKE ? OR d.product_name LIKE ? OR d.project_id LIKE ?)';
    $like = "%$search%";
    $params = array_merge($params, [$like,$like,$like,$like]);
}

$sql = "SELECT d.*, u1.name am_name, u2.name drafter_name
        FROM deviations d
        LEFT JOIN users u1 ON u1.id = d.created_by
        LEFT JOIN users u2 ON u2.id = d.drafter_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY d.updated_at DESC";

$dvs = dbFetchAll($sql, $params);

// Status counts (for filter tabs)
$allStatuses = ['draft','submitted_to_drafter','drafter_filling','in_approval','pending_clarification','pending_implementation','rejected','closed'];

render_header('Deviation List', $filter === 'my_approvals' ? 'my_approvals' : 'dv_list');
?>

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <h5 class="mb-0"><i class="bi bi-journal-text me-2"></i>
    <?= $filter === 'my_approvals' ? 'My Approval Queue' : 'All Deviations' ?>
  </h5>
  <?php if ($type === 'initiator'): ?>
  <a href="<?= $base ?>/dv/create.php" class="btn btn-zt ms-auto">
    <i class="bi bi-plus-circle me-1"></i>New Deviation
  </a>
  <?php endif; ?>
</div>

<!-- Search & Filter -->
<div class="card mb-3">
  <div class="card-body py-2">
    <form method="get" class="row g-2 align-items-end">
      <?php if ($filter): ?><input type="hidden" name="filter" value="<?= h($filter) ?>"><?php endif; ?>
      <div class="col-md-4">
        <input type="text" class="form-control form-control-sm" name="q"
               value="<?= h($search) ?>" placeholder="Search DRF ID, Customer, Product…">
      </div>
      <div class="col-md-3">
        <select class="form-select form-select-sm" name="status">
          <option value="">All Statuses</option>
          <?php foreach ($allStatuses as $s):
            $lbl = STATUS_LABELS[$s]['label'] ?? $s;
          ?>
          <option value="<?= $s ?>" <?= $status===$s?'selected':'' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-auto">
        <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Filter</button>
        <a href="list.php" class="btn btn-sm btn-outline-secondary ms-1">Clear</a>
      </div>
      <div class="col-auto ms-auto">
        <span class="badge bg-secondary"><?= count($dvs) ?> record(s)</span>
      </div>
    </form>
  </div>
</div>

<!-- Status quick-filter tabs -->
<div class="d-flex flex-wrap gap-1 mb-3">
  <a href="list.php<?= $filter?'?filter='.$filter:'' ?>" class="btn btn-sm <?= !$status?'btn-primary':'btn-outline-secondary' ?>">All</a>
  <?php foreach ($allStatuses as $s):
    $info = STATUS_LABELS[$s] ?? ['label' => ucfirst(str_replace('_',' ',$s)), 'class' => 'secondary'];
  ?>
  <a href="list.php?status=<?= $s ?><?= $filter?'&filter='.$filter:'' ?>"
     class="btn btn-sm btn-outline-<?= $info['class'] ?> <?= $status===$s?'active':'' ?>">
    <?= $info['label'] ?>
  </a>
  <?php endforeach; ?>
</div>

<div class="card">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-zt table-hover mb-0">
        <thead>
          <tr>
            <th>#</th>
            <th>DRF ID</th>
            <th>Rev</th>
            <th>Customer</th>
            <th>Product</th>
            <th>Category</th>
            <th>Origin</th>
            <th>Initiator</th>
            <th>Drafter</th>
            <th>Status</th>
            <th>Updated</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($dvs)): ?>
          <tr>
            <td colspan="12" class="text-center py-5 text-muted">
              <i class="bi bi-journal-x fs-3 d-block mb-2"></i>No deviations found.
              <?php if ($type === 'initiator'): ?>
              <a href="<?= $base ?>/dv/create.php" class="d-block mt-2">Create the first one →</a>
              <?php endif; ?>
            </td>
          </tr>
          <?php else: $i=1; foreach ($dvs as $d): ?>
          <tr>
            <td><?= $i++ ?></td>
            <td><a href="<?= $base ?>/dv/view.php?id=<?= $d['id'] ?>" class="fw-bold text-decoration-none"><?= h($d['drf_id']) ?></a></td>
            <td><span class="badge bg-<?= getRevisionBadgeColor((int)($d['project_revision'] ?: 1)) ?>"><?= h($d['project_revision'] ?: 1) ?></span></td>
            <td><?= h($d['customer_name']) ?></td>
            <td><?= h($d['product_name']) ?></td>
            <td><span class="badge bg-dark"><?= h($d['deviation_category'] ?: '—') ?></span></td>
            <td><span class="badge bg-<?= $d['deviation_origin']==='external'?'info':'warning' ?>"><?= ucfirst($d['deviation_origin']) ?></span></td>
            <td><?= h($d['am_name'] ?? '—') ?></td>
            <td><?= h($d['drafter_name'] ?? '<span class="text-muted">—</span>') ?></td>
            <td><?= statusBadge($d['status']) ?></td>
            <td style="white-space:nowrap"><?= date('d M y', strtotime($d['updated_at'])) ?></td>
            <td style="white-space:nowrap">
              <a href="<?= $base ?>/dv/view.php?id=<?= $d['id'] ?>"
                 class="btn btn-sm btn-outline-primary" title="View">
                <i class="bi bi-eye"></i>
              </a>
              <?php if (($type === 'drafter' || isAdmin()) && in_array($d['status'], ['submitted_to_drafter','drafter_filling','pending_clarification'])): ?>
              <a href="<?= $base ?>/dv/fill.php?id=<?= $d['id'] ?>"
                 class="btn btn-sm btn-outline-warning ms-1" title="Edit">
                <i class="bi bi-pencil"></i>
              </a>
              <?php endif; ?>
              <?php if (isAdmin()): ?>
              <a href="<?= $base ?>/dv/delete.php?id=<?= $d['id'] ?>"
                 class="btn btn-sm btn-outline-danger ms-1" title="Delete"
                 onclick="return confirm('Delete this deviation and all associated data?');">
                <i class="bi bi-trash"></i>
              </a>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php render_footer(); ?>

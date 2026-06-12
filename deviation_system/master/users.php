<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/layout.php';
requireAdmin();

// Toggle active
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $uid = (int)$_GET['toggle'];
    $cur = dbFetch("SELECT active FROM users WHERE id=? AND role='user'", [$uid]);
    if ($cur) {
        dbUpdate('users', ['active' => $cur['active'] ? 0 : 1], 'id=?', [$uid]);
        setFlash('success', 'User status updated.');
    }
    header('Location: users.php');
    exit;
}
// Delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $uid = (int)$_GET['delete'];
    dbQuery("DELETE FROM users WHERE id=? AND role='user'", [$uid]);
    setFlash('success', 'User deleted.');
    header('Location: users.php');
    exit;
}

$users = dbFetchAll(
    "SELECT u.*, uc.name created_by_name
     FROM users u LEFT JOIN users uc ON uc.id=u.created_by
     WHERE u.role='user' ORDER BY u.created_at DESC"
);

render_header('User Management', 'm_users');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h5 class="mb-0"><i class="bi bi-people me-2"></i>User Accounts</h5>
  <a href="<?= BASE_URL ?>/master/user_form.php" class="btn btn-zt">
    <i class="bi bi-person-plus me-1"></i>Add New User
  </a>
</div>

<!-- Filter by type -->
<div class="card mb-3">
  <div class="card-body py-2 d-flex flex-wrap gap-2">
    <?php
    $typeCounts = dbFetchAll("SELECT user_type, COUNT(*) c FROM users WHERE role='user' GROUP BY user_type");
    $tcMap = array_column($typeCounts, 'c', 'user_type');
    ?>
    <a href="users.php" class="btn btn-sm btn-outline-secondary">All (<?= count($users) ?>)</a>
    <?php foreach (USER_TYPE_LABELS as $k => $v): if (isset($tcMap[$k])): ?>
    <a href="users.php?type=<?= $k ?>" class="btn btn-sm btn-outline-primary"><?= $v ?> (<?= $tcMap[$k] ?>)</a>
    <?php endif; endforeach; ?>
  </div>
</div>

<div class="card">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-zt table-hover mb-0">
        <thead>
          <tr>
            <th>#</th><th>Name</th><th>Email</th><th>Role / Type</th>
            <th>Status</th><th>Created By</th><th>Date</th><th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php
          $filter = $_GET['type'] ?? '';
          $filtered = $filter ? array_filter($users, fn($u) => $u['user_type'] === $filter) : $users;
          $i = 1;
          foreach ($filtered as $u):
          ?>
          <tr>
            <td><?= $i++ ?></td>
            <td><strong><?= h($u['name']) ?></strong></td>
            <td><?= h($u['email']) ?></td>
            <td>
              <span class="badge bg-primary"><?= h(typeLabel($u['user_type'] ?? '')) ?></span>
            </td>
            <td>
              <span class="badge bg-<?= $u['active'] ? 'success' : 'secondary' ?>">
                <?= $u['active'] ? 'Active' : 'Inactive' ?>
              </span>
            </td>
            <td><?= h($u['created_by_name'] ?? 'System') ?></td>
            <td><?= date('d M Y', strtotime($u['created_at'])) ?></td>
            <td>
              <a href="<?= BASE_URL ?>/master/user_form.php?id=<?= $u['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                <i class="bi bi-pencil"></i>
              </a>
              <a href="users.php?toggle=<?= $u['id'] ?>" class="btn btn-sm btn-outline-<?= $u['active']?'warning':'success' ?> ms-1"
                 title="<?= $u['active']?'Deactivate':'Activate' ?>">
                <i class="bi bi-toggle-<?= $u['active']?'on':'off' ?>"></i>
              </a>
              <a href="users.php?delete=<?= $u['id'] ?>" class="btn btn-sm btn-outline-danger ms-1"
                 data-confirm="Delete user <?= h($u['name']) ?>? This cannot be undone." title="Delete">
                <i class="bi bi-trash"></i>
              </a>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($filtered)): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">No users found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php render_footer(); ?>

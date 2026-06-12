<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/layout.php';
requireAdmin();

$editId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$isEdit = $editId > 0;
$user   = $isEdit ? dbFetch("SELECT * FROM users WHERE id=? AND role='user'", [$editId]) : null;

$errors = [];
$form   = [
    'name'      => $user['name']      ?? '',
    'username'  => $user['username']  ?? '',
    'email'     => $user['email']     ?? '',
    'user_type' => $user['user_type'] ?? '',
    'active'    => $user['active']    ?? 1,
    'password'  => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['name']      = trim($_POST['name'] ?? '');
    $form['email']     = trim($_POST['email'] ?? '');
    $form['user_type'] = $_POST['user_type'] ?? '';
    $form['active']    = isset($_POST['active']) ? 1 : 0;
    $form['password']  = $_POST['password'] ?? '';

    if (!$form['name'])      $errors[] = 'Name is required.';
    if ($form['email'] && !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'If email is entered, it must be valid.';
    if (!$form['user_type']) $errors[] = 'User type is required.';
    if (!$isEdit && !$form['password']) $errors[] = 'Password is required for new users.';
    if ($form['password'] && strlen($form['password']) < 6) $errors[] = 'Password must be at least 6 characters.';

    // Email uniqueness (only check if email is provided)
    if ($form['email']) {
        $existing = dbFetch("SELECT id FROM users WHERE email=?" . ($isEdit ? " AND id!=?" : ''),
                            $isEdit ? [$form['email'], $editId] : [$form['email']]);
        if ($existing) $errors[] = 'This email is already in use by another user.';
    }

    if (empty($errors)) {
        $data = [
            'name'      => $form['name'],
            'email'     => $form['email'],
            'user_type' => $form['user_type'],
            'active'    => $form['active'],
        ];
        if ($form['password']) {
            $data['password'] = password_hash($form['password'], PASSWORD_DEFAULT);
        }
        if ($isEdit) {
            dbUpdate('users', $data, 'id=?', [$editId]);
            setFlash('success', 'User updated successfully.');
        } else {
            $data['role']       = 'user';
            $data['created_by'] = currentUserId();
            dbInsert('users', $data);
            setFlash('success', 'User created successfully. They can now log in.');
        }
        header('Location: users.php');
        exit;
    }
}

render_header(($isEdit ? 'Edit' : 'Add') . ' User', 'm_users');
?>
<div class="d-flex align-items-center gap-2 mb-3">
  <a href="users.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
  <h5 class="mb-0"><?= $isEdit ? 'Edit User: ' . h($user['name']) : 'Add New User' ?></h5>
</div>

<?php if ($errors): ?>
<div class="alert alert-danger">
  <ul class="mb-0">
    <?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<div class="row">
  <div class="col-md-7">
    <div class="card">
      <div class="card-header"><h6><i class="bi bi-person me-2"></i>User Details</h6></div>
      <div class="card-body">
        <form method="post">
          <div class="mb-3">
            <label class="form-label">Full Name *</label>
            <input type="text" class="form-control" name="name" value="<?= h($form['name']) ?>" required>
            <div class="form-text">This is also the <strong>login username</strong> for this user.</div>
          </div>
          <div class="mb-3">
            <label class="form-label">Email Address <small class="text-muted">(optional - used for notifications)</small></label>
            <input type="email" class="form-control" name="email" value="<?= h($form['email']) ?>" placeholder="optional - for email notifications">
            <div class="form-text text-muted">Only needed to receive email notifications. Leave blank if not required.</div>
          </div>
          <div class="mb-3">
            <label class="form-label">User Type / Role *</label>
            <select class="form-select" name="user_type" required>
              <option value="">-- Select Type --</option>
              <?php foreach (USER_TYPE_LABELS as $k => $v): ?>
              <option value="<?= $k ?>" <?= $form['user_type']===$k?'selected':'' ?>><?= $v ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label"><?= $isEdit ? 'New Password' : 'Password' ?> <?= !$isEdit ? '*' : '' ?></label>
            <input type="password" class="form-control" name="password" minlength="6"
                   placeholder="<?= $isEdit ? 'Leave blank to keep current' : 'Min 6 characters' ?>">
          </div>
          <div class="mb-4">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" name="active" id="activeChk"
                     <?= $form['active'] ? 'checked' : '' ?>>
              <label class="form-check-label" for="activeChk">Account Active</label>
            </div>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-zt">
              <i class="bi bi-floppy me-1"></i><?= $isEdit ? 'Update User' : 'Create User' ?>
            </button>
            <a href="users.php" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-md-5">
    <div class="card">
      <div class="card-header"><h6><i class="bi bi-info-circle me-2"></i>Role Descriptions</h6></div>
      <div class="card-body p-0">
        <ul class="list-group list-group-flush" style="font-size:12px">
          <li class="list-group-item"><strong>AM</strong> – Initiates DV with basic info, assigns to MP</li>
          <li class="list-group-item"><strong>MP</strong> – Fills complete deviation form details, submits for approval</li>
          <li class="list-group-item"><strong>Stores → PPC Lead → SCM Manager</strong> – Approval chain step 1-3</li>
          <li class="list-group-item"><strong>Program Manager → Production Manager → Engg Manager</strong> – Approval chain step 4-6</li>
          <li class="list-group-item"><strong>Quality Manager</strong> – Conditional + Final approval (steps 7-8)</li>
          <li class="list-group-item"><strong>General Manager</strong> – Final approval step 9</li>
        </ul>
      </div>
    </div>

    <?php if ($isEdit): ?>
    <div class="card mt-3">
      <div class="card-header"><h6>Account Info</h6></div>
      <div class="card-body" style="font-size:13px">
        <p class="mb-1"><strong>Created:</strong> <?= date('d M Y H:i', strtotime($user['created_at'])) ?></p>
        <p class="mb-0"><strong>Last Updated:</strong> <?= date('d M Y H:i', strtotime($user['updated_at'])) ?></p>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php render_footer(); ?>

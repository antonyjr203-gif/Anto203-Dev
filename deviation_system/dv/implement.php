<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/mailer.php';
requireType(['implementer','drafter','admin']);

$base = BASE_URL;
$id   = (int)($_GET['id'] ?? 0);
$dev  = $id ? getDeviation($id) : null;

if (!$dev) {
    setFlash('danger','Deviation not found.');
    header("Location: {$base}/dv/list.php"); exit;
}

if (!in_array($dev['status'], ['approved','pending_implementation'])) {
    setFlash('info','This deviation is not yet ready for implementation (Status: ' . $dev['status'] . ').');
    header("Location: {$base}/dv/view.php?id={$id}"); exit;
}

$impl = dbFetch("SELECT * FROM deviation_implementation WHERE deviation_id=?", [$id]);
if ($impl) {
    setFlash('info','Implementation already recorded.');
    header("Location: {$base}/dv/view.php?id={$id}"); exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $shift        = trim($_POST['impl_shift']  ?? '');
    $implDate     = $_POST['impl_date']        ?? '';
    $empId        = trim($_POST['impl_emp_id'] ?? '');
    $implName     = trim($_POST['impl_name']   ?? '');
    $verShift     = trim($_POST['ver_shift']   ?? '');
    $verEmpId     = trim($_POST['ver_emp_id']  ?? '');
    $verName      = trim($_POST['ver_name']    ?? '');
    $boardSerials = trim($_POST['board_serials'] ?? '');
    $closureStatus= $_POST['closure_status']   ?? 'Closed';
    $implNotes    = trim($_POST['impl_notes']  ?? '');

    if (!$implDate)  $errors[] = 'Date of implementation is required.';
    if (!$implName)  $errors[] = 'Implementer name is required.';

    if (empty($errors)) {
        dbInsert('deviation_implementation', [
            'deviation_id'           => $id,
            'shift'                  => $shift,
            'date_of_implementation' => $implDate,
            'emp_id'                 => $empId,
            'impl_name'              => $implName,
            'verify_shift'           => $verShift,
            'verify_emp_id'          => $verEmpId,
            'verify_name'            => $verName,
            'affected_board_serials' => $boardSerials,
            'closure_status'         => $closureStatus,
            'closed_by'              => currentUserId(),
            'closed_at'              => date('Y-m-d H:i:s'),
        ]);

        dbUpdate('deviations',
            ['status' => 'closed', 'closed_at' => date('Y-m-d H:i:s')],
            'id=?', [$id]
        );

        logAction($id, 'Implementation Recorded & DV Closed',
            "Implemented by: {$implName} on {$implDate}. Status: {$closureStatus}. " .
            ($implNotes ? "Notes: {$implNotes}" : ''));

        // FIX 4: Notify QA, Drafter, and Initiator after implementation
        $devFresh   = getDeviation($id);
        $implDateFmt = date('d M Y', strtotime($implDate));
        $subject     = "[Closed] Deviation {$devFresh['drf_id']} – Implementation Complete";

        // Build recipient list: Initiator + Drafter (deduplicated)
        $recipients = [];
        if ($devFresh['created_by_email']) {
            $recipients[$devFresh['created_by_email']] = $devFresh['created_by_name'];
        }
        if ($devFresh['drafter_email']) {
            $recipients[$devFresh['drafter_email']] = $devFresh['drafter_name'];
        }

        // Add QA (quality_manager users who are active)
        $qaUsers = dbFetchAll("SELECT name, email FROM users WHERE user_type='quality_manager' AND active=1 AND email != '' AND email IS NOT NULL");
        foreach ($qaUsers as $qa) {
            $recipients[$qa['email']] = $qa['name'];
        }

        foreach ($recipients as $email => $name) {
            sendMail(
                $email, $name, $subject,
                implementationCompleteEmail($devFresh, $name, $implName, $implDateFmt, $closureStatus)
            );
        }

        setFlash('success', "Implementation recorded. Deviation {$dev['drf_id']} is now CLOSED. PDF report is ready.");
        header("Location: {$base}/dv/pdf.php?id={$id}"); exit;
    }
}

render_header('Record Implementation – ' . h($dev['drf_id']), 'impl_list');
?>

<div class="d-flex align-items-center gap-2 mb-3">
  <a href="<?= $base ?>/dv/view.php?id=<?= $id ?>" class="btn btn-sm btn-outline-secondary">
    <i class="bi bi-arrow-left"></i>
  </a>
  <h5 class="mb-0">
    <i class="bi bi-tools me-2"></i>Record Implementation
    <span class="text-primary ms-1"><?= h($dev['drf_id']) ?></span>
  </h5>
  <?= statusBadge($dev['status']) ?>
</div>

<!-- DV Summary -->
<div class="card mb-3" style="border-left:4px solid #1a6e3c">
  <div class="card-body py-2">
    <div class="row g-2" style="font-size:13px">
      <div class="col-md-2"><strong>Project No.:</strong><br><?= h($dev['project_number'] ?? '—') ?></div>
      <div class="col-md-2"><strong>Project ID:</strong><br><?= h($dev['project_id']) ?></div>
      <div class="col-md-3"><strong>Customer:</strong><br><?= h($dev['customer_name']) ?></div>
      <div class="col-md-3"><strong>Product:</strong><br><?= h($dev['product_name']) ?></div>
      <div class="col-md-2"><strong>Category:</strong><br><span class="badge bg-dark"><?= h($dev['deviation_category']) ?></span></div>
    </div>
  </div>
</div>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger">
  <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul>
</div>
<?php endif; ?>

<form method="post">
  <!-- Implemented By -->
  <div class="card mb-3">
    <div class="card-header" style="background:#1a6e3c">
      <h6 class="text-white mb-0"><i class="bi bi-person-gear me-2"></i>Implemented By</h6>
    </div>
    <div class="card-body">
      <div class="row g-3">
        <div class="col-md-2">
          <label class="form-label">Shift</label>
          <select class="form-select" name="impl_shift">
            <option value="">-- Select --</option>
            <option value="A">A</option>
            <option value="B">B</option>
            <option value="C">C</option>
            <option value="General">General</option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Date of Implementation <span class="text-danger">*</span></label>
          <input type="date" class="form-control" name="impl_date" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="col-md-3">
          <label class="form-label">Employee ID</label>
          <input type="text" class="form-control" name="impl_emp_id" placeholder="EMP-001">
        </div>
        <div class="col-md-4">
          <label class="form-label">Name <span class="text-danger">*</span></label>
          <input type="text" class="form-control" name="impl_name"
                 value="<?= h(authUser()['name']) ?>" required>
        </div>
      </div>
    </div>
  </div>

  <!-- Verified By -->
  <div class="card mb-3">
    <div class="card-header" style="background:#2b5190">
      <h6 class="text-white mb-0"><i class="bi bi-patch-check me-2"></i>Verified By (QC Confirmation)</h6>
    </div>
    <div class="card-body">
      <div class="row g-3">
        <div class="col-md-2">
          <label class="form-label">Shift</label>
          <select class="form-select" name="ver_shift">
            <option value="">-- Select --</option>
            <option value="A">A</option>
            <option value="B">B</option>
            <option value="C">C</option>
            <option value="General">General</option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Employee ID</label>
          <input type="text" class="form-control" name="ver_emp_id" placeholder="EMP-002">
        </div>
        <div class="col-md-4">
          <label class="form-label">Name</label>
          <input type="text" class="form-control" name="ver_name" placeholder="QC Inspector name">
        </div>
      </div>
    </div>
  </div>

  <!-- Board Serials & Closure -->
  <div class="card mb-3">
    <div class="card-header"><h6><i class="bi bi-upc-scan me-2"></i>Board Serial Numbers &amp; Closure</h6></div>
    <div class="card-body">
      <div class="row g-3">
        <div class="col-md-8">
          <label class="form-label">Deviation Affected Board Serial Numbers</label>
          <textarea class="form-control" name="board_serials" rows="3"
                    placeholder="Enter serial numbers of all affected boards, one per line or comma separated…"></textarea>
        </div>
        <div class="col-md-4">
          <label class="form-label">Closure Status <span class="text-danger">*</span></label>
          <select class="form-select" name="closure_status">
            <option value="Closed">Closed</option>
            <option value="Partially Closed">Partially Closed</option>
            <option value="Closed - Pending Rework">Closed - Pending Rework</option>
          </select>
          <div class="form-text mt-2">
            <i class="bi bi-info-circle text-primary me-1"></i>
            Once submitted, the DV status will change to <strong>CLOSED</strong> and a PDF report will be generated automatically.
          </div>
        </div>
        <div class="col-12">
          <label class="form-label">Implementation Notes (optional)</label>
          <textarea class="form-control" name="impl_notes" rows="2"
                    placeholder="Any additional notes about the implementation…"></textarea>
        </div>
      </div>
    </div>
  </div>

  <div class="d-flex gap-2 mb-4">
    <button type="submit" class="btn btn-success px-4"
            onclick="return confirm('Submit implementation record? This will CLOSE the deviation and generate a PDF. This cannot be undone.')">
      <i class="bi bi-check2-circle me-2"></i>Submit &amp; Close Deviation
    </button>
    <a href="<?= $base ?>/dv/view.php?id=<?= $id ?>" class="btn btn-outline-secondary">
      Cancel
    </a>
  </div>
</form>

<?php render_footer(); ?>

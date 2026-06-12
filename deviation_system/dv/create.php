<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/mailer.php';
requireType(['initiator']);

$base        = BASE_URL;
$errors      = [];
$drafterList = dbFetchAll("SELECT id, name, email FROM users WHERE user_type='drafter' AND active=1 ORDER BY name");

// Ensure uploads folder exists
if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);

$form = [
    'project_id'         => '',
    'project_revision'   => 1,
    'product_name'       => '',
    'bom_revision'       => '',
    'customer_name'      => '',
    'project_scope'      => '',
    'batch_number'       => '',
    'work_order_qty'     => '',
    'batch_qty'          => '',
    'deviation_validity' => '',
    'deviation_origin'   => 'external',
    'deviation_category' => '',
    'drafter_id'         => '',
    'date_raised'        => date('Y-m-d'),
];
$loadRevisionSource = null;

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['project_id'])) {
    $form['project_id'] = trim($_GET['project_id']);
    $latest = getLatestDeviationByProject($form['project_id']);
    if ($latest) {
        $loadRevisionSource = (int)$latest['project_revision'];
        $form['project_revision'] = $loadRevisionSource + 1;
        $form['product_name'] = $latest['product_name'];
        $form['bom_revision'] = $latest['bom_revision'];
        $form['customer_name'] = $latest['customer_name'];
        $form['project_scope'] = $latest['project_scope'];
        $form['batch_number'] = $latest['batch_number'];
        $form['work_order_qty'] = $latest['work_order_qty'];
        $form['batch_qty'] = $latest['batch_qty'];
        $form['deviation_validity'] = $latest['deviation_validity'];
        $form['deviation_origin'] = $latest['deviation_origin'] ?: 'external';
        $form['deviation_category'] = $latest['deviation_category'];
        $form['drafter_id'] = $latest['drafter_id'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $k => $_) {
        $form[$k] = trim($_POST[$k] ?? '');
    }
    $form['project_revision'] = $form['project_id'] ? getNextProjectRevision($form['project_id']) : 1;
    $action = $_POST['action'] ?? 'draft';

    // Validations
    if (!$form['project_id'])         $errors[] = 'Project ID is required.';
    if (!$form['product_name'])        $errors[] = 'Product Name is required.';
    if (!$form['customer_name'])       $errors[] = 'Customer Name is required.';
    if (!$form['deviation_category'])  $errors[] = 'Deviation Category is required.';
    if ($action === 'submit' && !$form['drafter_id']) $errors[] = 'Drafter must be assigned before submitting.';

    // File validations — mandatory for both draft and submit
    $evidenceFile = $_FILES['mail_evidence'] ?? null;
    $bomFile      = $_FILES['bom_excel']     ?? null;

    if (empty($evidenceFile['name'])) {
        $errors[] = 'Mail Evidence (image/PDF) is mandatory.';
    } else {
        $allowedEvidence = ['image/jpeg','image/png','image/gif','image/webp','application/pdf'];
        if (!in_array($evidenceFile['type'], $allowedEvidence)) {
            $errors[] = 'Mail Evidence must be an image (JPG/PNG) or PDF.';
        }
        if ($evidenceFile['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Mail Evidence file size must be under 5 MB.';
        }
    }

    // BOM Excel is now optional
    if (!empty($bomFile['name'])) {
        $allowedBom = [
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'text/csv',
            'application/csv',
        ];
        // Also check extension for xlsx since MIME can vary
        $bomExt = strtolower(pathinfo($bomFile['name'], PATHINFO_EXTENSION));
        if (!in_array($bomFile['type'], $allowedBom) && !in_array($bomExt, ['xls','xlsx','csv'])) {
            $errors[] = 'BOM must be an Excel file (.xlsx, .xls) or CSV.';
        }
        if ($bomFile['size'] > 10 * 1024 * 1024) {
            $errors[] = 'BOM file size must be under 10 MB.';
        }
    }

    // EML File is optional
    $emlFile = $_FILES['eml_file'] ?? null;
    if (!empty($emlFile['name'])) {
        $emlExt = strtolower(pathinfo($emlFile['name'], PATHINFO_EXTENSION));
        if ($emlExt !== 'eml') {
            $errors[] = 'EML must be an .eml file.';
        }
        if ($emlFile['size'] > 30 * 1024 * 1024) {
            $errors[] = 'EML file size must be under 30 MB.';
        }
    }

    if (empty($errors)) {
        $drfId  = generateDrfId($form['deviation_origin']);
        $status = ($action === 'submit') ? 'submitted_to_drafter' : 'draft';
        $ts     = time();

        // Save evidence file
        $evidenceExt  = strtolower(pathinfo($evidenceFile['name'], PATHINFO_EXTENSION));
        $evidenceName = $drfId . '_evidence_' . $ts . '.' . $evidenceExt;
        $evidenceTarget = UPLOAD_DIR . $evidenceName;
        if (!move_uploaded_file($evidenceFile['tmp_name'], $evidenceTarget)) {
            $errors[] = 'Failed to save Mail Evidence file. Please try again.';
        } elseif (!file_exists($evidenceTarget)) {
            $errors[] = 'Mail Evidence file was not saved. Check folder permissions.';
        }

        // Save BOM file (optional)
        $bomPath = null;
        if (!empty($bomFile['name'])) {
            $bomExt2  = strtolower(pathinfo($bomFile['name'], PATHINFO_EXTENSION));
            $bomName  = $drfId . '_bom_' . $ts . '.' . $bomExt2;
            $bomTarget = UPLOAD_DIR . $bomName;
            if (!move_uploaded_file($bomFile['tmp_name'], $bomTarget)) {
                $errors[] = 'Failed to save BOM Excel file. Please try again.';
            } elseif (!file_exists($bomTarget)) {
                $errors[] = 'BOM Excel file was not saved. Check folder permissions.';
            } else {
                $bomPath = 'assets/uploads/' . $bomName;
            }
        }

        // Save EML file (optional)
        $emlPath = null;
        if (!empty($emlFile['name'])) {
            $emlExt2  = strtolower(pathinfo($emlFile['name'], PATHINFO_EXTENSION));
            $emlName  = $drfId . '_eml_' . $ts . '.' . $emlExt2;
            $emlTarget = UPLOAD_DIR . $emlName;
            if (!move_uploaded_file($emlFile['tmp_name'], $emlTarget)) {
                $errors[] = 'Failed to save EML file. Please try again.';
            } elseif (!file_exists($emlTarget)) {
                $errors[] = 'EML file was not saved. Check folder permissions.';
            } else {
                $emlPath = 'assets/uploads/' . $emlName;
            }
        }

        // Don't proceed if file upload failed
        if (!empty($errors)) {
            $_SESSION['errors'] = $errors;
            header("Location: {$base}/dv/create.php");
            exit;
        }

        $projectRevision = getNextProjectRevision($form['project_id']);
        $previousDev = null;
        if ($projectRevision > 1) {
            $previousDev = dbFetch(
                "SELECT id, drf_id FROM deviations WHERE project_id = ? ORDER BY project_revision DESC LIMIT 1",
                [$form['project_id']]
            );
        }

        $id = dbInsert('deviations', [
            'drf_id'               => $drfId,
            'project_id'           => $form['project_id'],
            'project_revision'     => $projectRevision,
            'previous_deviation_id'=> $previousDev['id'] ?? null,
            'product_name'         => $form['product_name'],
            'bom_revision'         => $form['bom_revision'],
            'customer_name'        => $form['customer_name'],
            'project_scope'        => $form['project_scope'],
            'batch_number'         => $form['batch_number'],
            'work_order_qty'       => $form['work_order_qty'] ?: null,
            'batch_qty'            => $form['batch_qty'] ?: null,
            'deviation_validity'   => $form['deviation_validity'],
            'deviation_origin'     => $form['deviation_origin'],
            'deviation_category'   => $form['deviation_category'],
            'drafter_id'           => $form['drafter_id'] ?: null,
            'date_raised'          => $form['date_raised'],
            'created_by'           => currentUserId(),
            'status'               => $status,
            'mail_evidence'        => 'assets/uploads/' . $evidenceName,
            'bom_excel'            => $bomPath,
            'eml_file'             => $emlPath,
            'submitted_at'         => $action === 'submit' ? date('Y-m-d H:i:s') : null,
        ]);

        logAction($id, $action === 'submit' ? 'Submitted to Drafter' : 'Draft Created',
                  "DRF ID: $drfId | Project Revision: {$projectRevision}");

        // FIX 4: Notify drafter when initiator submits
        if ($action === 'submit' && $form['drafter_id']) {
            $drafter = dbFetch("SELECT name, email FROM users WHERE id=?", [$form['drafter_id']]);
            $dev     = getDeviation($id);
            if ($drafter && $drafter['email']) {
                sendMail(
                    $drafter['email'], $drafter['name'],
                    "[New Assignment] Deviation {$drfId} – Action Required",
                    mpNotifyEmailBody($dev, $drafter['name'])
                );
            }
            setFlash('success', "Deviation {$drfId} submitted to Drafter. Email notification sent.");
        } else {
            setFlash('success', "Deviation {$drfId} saved as draft.");
        }
        header("Location: {$base}/dv/view.php?id={$id}");
        exit;
    }
}

render_header('New Deviation Request', 'dv_create');
?>
<div class="d-flex align-items-center gap-2 mb-3">
  <a href="<?= $base ?>/dashboard.php" class="btn btn-sm btn-outline-secondary">
    <i class="bi bi-arrow-left"></i>
  </a>
  <h5 class="mb-0"><i class="bi bi-plus-circle me-2"></i>New Deviation Request Form</h5>
</div>

<?php if ($errors): ?>
<div class="alert alert-danger">
  <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul>
</div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" id="dvCreateForm">

  <!-- Basic Info -->
  <div class="card mb-3">
    <div class="card-header"><h6><i class="bi bi-info-circle me-2"></i>Basic Project Information</h6></div>
    <div class="card-body">
      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label">Project ID <span class="text-danger">*</span></label>
          <div class="input-group">
            <input type="text" class="form-control" name="project_id"
                   value="<?= h($form['project_id']) ?>" required>
            <button type="button" class="btn btn-outline-secondary"
                    onclick="loadProjectRevision()">Load Last Revision</button>
          </div>
          <div class="form-text">If this Project ID already exists, the system will create the next revision and prefill the previous version details.</div>
          <?php if (!empty($loadRevisionSource)): ?>
          <div class="alert alert-info mt-2 py-2">
            Loaded existing data from Revision <?= h($loadRevisionSource) ?>.
            You can edit values before saving the new revision.
          </div>
          <?php endif; ?>
        </div>
        <div class="col-md-2">
          <label class="form-label">Project Revision</label>
          <input type="text" class="form-control" value="<?= h($form['project_revision']) ?>" readonly>
        </div>
        <div class="col-md-6">
          <label class="form-label">Product Name <span class="text-danger">*</span></label>
          <input type="text" class="form-control" name="product_name"
                 value="<?= h($form['product_name']) ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">BOM Revision</label>
          <input type="text" class="form-control" name="bom_revision"
                 value="<?= h($form['bom_revision']) ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">Customer Name <span class="text-danger">*</span></label>
          <input type="text" class="form-control" name="customer_name"
                 value="<?= h($form['customer_name']) ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Date Raised</label>
          <input type="date" class="form-control" name="date_raised"
                 value="<?= h($form['date_raised']) ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">Project Scope</label>
          <input type="text" class="form-control" name="project_scope"
                 value="<?= h($form['project_scope']) ?>">
        </div>
      </div>
    </div>
  </div>

  <!-- Batch & Qty -->
  <div class="card mb-3">
    <div class="card-header"><h6><i class="bi bi-boxes me-2"></i>Batch &amp; Quantity Details</h6></div>
    <div class="card-body">
      <div class="row g-3">
        <div class="col-md-3">
          <label class="form-label">Batch Number</label>
          <input type="text" class="form-control" name="batch_number"
                 value="<?= h($form['batch_number']) ?>" placeholder="1, 2, 3…">
        </div>
        <div class="col-md-3">
          <label class="form-label">Work Order Qty</label>
          <input type="number" class="form-control" name="work_order_qty"
                 value="<?= h($form['work_order_qty']) ?>" min="0">
        </div>
        <div class="col-md-3">
          <label class="form-label">Batch Qty</label>
          <input type="number" class="form-control" name="batch_qty"
                 value="<?= h($form['batch_qty']) ?>" min="0">
        </div>
        <div class="col-md-3">
          <label class="form-label">Deviation Validity</label>
          <input type="text" class="form-control" name="deviation_validity"
                 value="<?= h($form['deviation_validity']) ?>" placeholder="Batch/Qty/Date…">
        </div>
      </div>
    </div>
  </div>

  <!-- Classification + Drafter -->
  <div class="card mb-3">
    <div class="card-header"><h6><i class="bi bi-tag me-2"></i>Deviation Classification</h6></div>
    <div class="card-body">
      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label">Deviation Origin <span class="text-danger">*</span></label>
          <select class="form-select" name="deviation_origin">
            <option value="external" <?= $form['deviation_origin']==='external'?'selected':'' ?>>Customer / External</option>
            <option value="internal" <?= $form['deviation_origin']==='internal'?'selected':'' ?>>Internal</option>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">Deviation Category <span class="text-danger">*</span></label>
          <select class="form-select" name="deviation_category" id="deviation_category" required>
            <option value="">-- Select --</option>
            <?php foreach (['MATERIAL','MAN','MACHINE','METHOD','ENVIRONMENT','MEASUREMENT'] as $c): ?>
            <option value="<?= $c ?>" <?= $form['deviation_category']===$c?'selected':'' ?>><?= $c ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">Assign to Drafter</label>
          <select class="form-select" name="drafter_id">
            <option value="">-- Select Drafter --</option>
            <?php foreach ($drafterList as $drafter): ?>
            <option value="<?= $drafter['id'] ?>"
                    <?= $form['drafter_id']==$drafter['id']?'selected':'' ?>>
              <?= h($drafter['name']) ?> (<?= h($drafter['email']) ?>)
            </option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">Required to submit. Drafter will fill in complete details.</div>
        </div>
      </div>
    </div>
  </div>

  <!-- Mandatory Attachments -->
  <div class="card mb-3 border-warning">
    <div class="card-header" style="background:#c77800">
      <h6 class="text-white mb-0">
        <i class="bi bi-paperclip me-2"></i>Mandatory Attachments
        <small class="fw-normal ms-2">(Required before submission)</small>
      </h6>
    </div>
    <div class="card-body">
      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label fw-semibold">
            Mail Evidence <span class="text-danger">*</span>
            <small class="text-muted fw-normal">(Customer email screenshot / PDF)</small>
          </label>
          <input type="file" class="form-control" name="mail_evidence"
                 accept="image/*,.pdf" required>
          <div class="form-text">
            <i class="bi bi-info-circle text-primary me-1"></i>
            Accepted: JPG, PNG, GIF, WebP, PDF &mdash; Max 5 MB.<br>
            Drafter and Approvers will be able to view this attachment.
          </div>
        </div>
        <div class="col-md-4">
          <label class="form-label fw-semibold">
            BOM Excel <span class="text-muted">(Optional)</span>
            <small class="text-muted fw-normal">(Bill of Materials spreadsheet)</small>
          </label>
          <input type="file" class="form-control" name="bom_excel"
                 accept=".xls,.xlsx,.csv">
          <div class="form-text">
            <i class="bi bi-info-circle text-primary me-1"></i>
            Accepted: XLS, XLSX, CSV &mdash; Max 10 MB.<br>
            Drafter and Approvers will be able to download this file.
          </div>
        </div>
        <div class="col-md-4">
          <label class="form-label fw-semibold">
            EML File <span class="text-muted">(Optional)</span>
            <small class="text-muted fw-normal">(Outlook email file)</small>
          </label>
          <input type="file" class="form-control" name="eml_file"
                 accept=".eml">
          <div class="form-text">
            <i class="bi bi-info-circle text-primary me-1"></i>
            Accepted: EML &mdash; Max 30 MB.<br>
            Drafter and Approvers will be able to download this file.
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="d-flex gap-2 mb-4">
    <button type="submit" name="action" value="draft" class="btn btn-outline-secondary">
      <i class="bi bi-floppy me-1"></i>Save as Draft
    </button>
    <button type="submit" name="action" value="submit" class="btn btn-zt"
            onclick="return confirmSubmit('Submit to Drafter? They will receive an email with the deviation link.')">
      <i class="bi bi-send me-1"></i>Submit to Drafter
    </button>
    <a href="<?= $base ?>/dashboard.php" class="btn btn-outline-danger ms-auto">Cancel</a>
  </div>

</form>

<script>
function loadProjectRevision() {
    const projectId = document.querySelector('[name=project_id]').value.trim();
    if (!projectId) {
        alert('Please enter a Project ID first.');
        return;
    }
    window.location.href = '<?= $base ?>/dv/create.php?project_id=' + encodeURIComponent(projectId);
}
</script>

<?php render_footer(); ?>

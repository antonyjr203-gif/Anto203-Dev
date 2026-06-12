<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/layout.php';
requireLogin();

$base = BASE_URL;
$id   = (int)($_GET['id'] ?? 0);
$dev  = $id ? getDeviation($id) : null;

if (!$dev) { setFlash('danger','Deviation not found.'); header("Location:{$base}/dv/list.php"); exit; }

$matRows  = dbFetchAll("SELECT * FROM deviation_materials WHERE deviation_id=? ORDER BY sl_no", [$id]);
$methRows = dbFetchAll("SELECT * FROM deviation_method_rows WHERE deviation_id=? ORDER BY sl_no", [$id]);
$cftRows  = dbFetchAll("SELECT * FROM deviation_cft WHERE deviation_id=? ORDER BY sl_no", [$id]);
$approvals= getApprovals($id);
$logs     = dbFetchAll("SELECT dl.*, u.name uname FROM deviation_logs dl LEFT JOIN users u ON u.id=dl.user_id WHERE dl.deviation_id=? ORDER BY dl.created_at DESC", [$id]);
$impl     = dbFetch("SELECT * FROM deviation_implementation WHERE deviation_id=?", [$id]);
$revisionHistory = $dev['project_id'] ? getProjectRevisions($dev['project_id']) : [];
$previousRevision = $dev['previous_deviation_id'] ? getDeviation($dev['previous_deviation_id']) : null;
if (!$previousRevision && $dev['project_id']) {
    $previousRevision = getPreviousRevisionDeviation($dev['project_id'], (int)$dev['project_revision']);
}
$revisionChanges = $previousRevision ? getRevisionChangeSummary($dev, $previousRevision) : [];

$u    = authUser();
$type = $u['user_type'] ?? '';
$uid  = $u['id'];

// Can current user approve next step?
$canApprove = false;
$myApprovalRow = null;
if ($dev['status'] === 'in_approval') {
    foreach ($approvals as $row) {
        if ($row['seq'] == $dev['current_approval_seq'] && $row['approver_id'] == $uid && $row['status'] === 'pending') {
            $canApprove    = true;
            $myApprovalRow = $row;
            break;
        }
    }
}

// Can MP submit clarification?
$canImplement = (in_array($type, ['implementer','drafter']) || isAdmin()) && in_array($dev['status'],['approved','pending_implementation']) && !$impl;
$canClarify = ($dev['status'] === 'pending_clarification' && $dev['drafter_id'] == $uid && !isAdmin());

// Can AM submit for approval (draft check)?
$canStartApproval = ($dev['status'] === 'in_approval' || $dev['status'] === 'drafter_filling');

// Handle approval / rejection / clarification POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../includes/mailer.php';
    $action = $_POST['action'] ?? '';

    if ($action === 'approve' && $canApprove) {
        $approvalStatus = $_POST['approval_type'] === 'conditional' ? 'conditionally_approved' : 'approved';
        $comment = trim($_POST['comments'] ?? '');
        dbUpdate('approval_workflow',
            ['status' => $approvalStatus, 'comments' => $comment, 'action_at' => date('Y-m-d H:i:s')],
            'id=?', [$myApprovalRow['id']]);
        logAction($id, 'Approved by ' . $u['name'], $comment);
        advanceApproval($id);
        setFlash('success', 'Your approval has been recorded. Next approver notified.');
        header("Location: {$base}/dv/view.php?id={$id}"); exit;
    }

    if ($action === 'reject' && $canApprove) {
        $reason = trim($_POST['rejection_reason'] ?? '');
        if (!$reason) { setFlash('danger','Rejection reason is required.'); header("Location: {$base}/dv/view.php?id={$id}"); exit; }
        dbUpdate('approval_workflow',
            ['status' => 'rejected', 'rejection_reason' => $reason, 'action_at' => date('Y-m-d H:i:s')],
            'id=?', [$myApprovalRow['id']]);
        dbUpdate('deviations', ['status' => 'pending_clarification', 'rejection_reason' => $reason], 'id=?', [$id]);
        logAction($id, 'Rejected by ' . $u['name'], $reason);
        // Notify Drafter
        $devFresh = getDeviation($id);
        if ($devFresh['drafter_email']) {
            $body = "<div style='font-family:Arial,sans-serif;max-width:600px'>
                     <div style='background:#c0392b;padding:16px;border-radius:4px 4px 0 0'><h2 style='color:#fff;margin:0'>Deviation Rejected – Action Required</h2></div>
                     <div style='padding:24px;border:1px solid #ddd'>
                     <p>Dear {$devFresh['drafter_name']},</p>
                     <p>Deviation <strong>{$devFresh['drf_id']}</strong> has been <strong>rejected</strong> by <strong>{$u['name']}</strong>.</p>
                     <div style='background:#ffeaea;border:1px solid #f5c6cb;padding:12px;border-radius:4px;margin:12px 0'>
                     <strong>Rejection Reason:</strong><br>" . nl2br(htmlspecialchars($reason)) . "</div>
                     <p>Please review and submit a clarification.</p>
                     <a href='{$base}/dv/fill.php?id={$id}' style='background:#c0392b;color:#fff;padding:10px 20px;text-decoration:none;border-radius:4px'>Submit Clarification →</a>
                     </div></div>";
            sendMail($devFresh['drafter_email'], $devFresh['drafter_name'], "[Rejected] Deviation {$devFresh['drf_id']} – Action Required", $body);
        }
        setFlash('warning', 'Deviation rejected. MP has been notified to provide clarification.');
        header("Location: {$base}/dv/view.php?id={$id}"); exit;
    }

    if ($action === 'clarify' && $canClarify) {
        $clarification = trim($_POST['clarification'] ?? '');
        if (!$clarification) { setFlash('danger','Clarification text is required.'); header("Location: {$base}/dv/view.php?id={$id}"); exit; }
        // Reset the rejected approval step to pending
        $rejRow = null;
        foreach ($approvals as $row) {
            if ($row['status'] === 'rejected') { $rejRow = $row; break; }
        }
        if ($rejRow) {
            dbUpdate('approval_workflow',
                ['status' => 'pending', 'rejection_reason' => null, 'action_at' => null],
                'id=?', [$rejRow['id']]);
            dbUpdate('deviations',
                ['status' => 'in_approval', 'rejection_reason' => null, 'current_approval_seq' => $rejRow['seq']],
                'id=?', [$id]);
            logAction($id, 'Clarification Submitted by MP', $clarification);
            // Notify the approver who rejected
            if ($rejRow['approver_email']) {
                sendMail($rejRow['approver_email'], $rejRow['approver_name'] ?? '',
                    "[Clarification] Deviation {$dev['drf_id']} – Please Re-Review",
                    clarificationEmailBody(getDeviation($id), $rejRow['approver_name'] ?? '', $clarification));
            }
        }
        setFlash('success', 'Clarification submitted. Approver has been notified.');
        header("Location: {$base}/dv/view.php?id={$id}"); exit;
    }

    if ($action === 'close' && ($type === 'implementer' || $type === 'drafter' || isAdmin()) && in_array($dev['status'], ['approved','pending_implementation'])) {
        dbInsert('deviation_implementation', [
            'deviation_id'           => $id,
            'shift'                  => trim($_POST['impl_shift'] ?? ''),
            'date_of_implementation' => $_POST['impl_date'] ?: null,
            'emp_id'                 => trim($_POST['impl_emp_id'] ?? ''),
            'impl_name'              => trim($_POST['impl_name'] ?? ''),
            'verify_shift'           => trim($_POST['ver_shift'] ?? ''),
            'verify_emp_id'          => trim($_POST['ver_emp_id'] ?? ''),
            'verify_name'            => trim($_POST['ver_name'] ?? ''),
            'affected_board_serials' => trim($_POST['board_serials'] ?? ''),
            'closure_status'         => trim($_POST['closure_status'] ?? ''),
            'closed_by'              => $uid,
            'closed_at'              => date('Y-m-d H:i:s'),
        ]);
        dbUpdate('deviations', ['status' => 'closed', 'closed_at' => date('Y-m-d H:i:s')], 'id=?', [$id]);
        logAction($id, 'Deviation Closed', 'Implementation recorded & DV closed.');
        setFlash('success', 'Deviation closed successfully.');
        header("Location: {$base}/dv/view.php?id={$id}"); exit;
    }
}

render_header('Deviation: ' . $dev['drf_id'], 'dv_list');
$cat = $dev['deviation_category'] ?? '';
?>

<!-- Header actions bar -->
<div class="d-flex flex-wrap align-items-center gap-2 mb-3 no-print">
  <a href="<?= $base ?>/dv/list.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
  <h5 class="mb-0 me-2"><span class="text-primary"><?= h($dev['drf_id']) ?></span></h5>
  <?= statusBadge($dev['status']) ?>
  <?php if ((int)$dev['project_revision'] > 1): ?>
  <span class="badge bg-warning text-dark">
    <i class="bi bi-arrow-repeat me-1"></i>Revision <?= h($dev['project_revision']) ?>
  </span>
  <?php endif; ?>
  <div class="ms-auto d-flex gap-2">
    <?php if (($type === 'drafter' || isAdmin()) && in_array($dev['status'], ['submitted_to_drafter','drafter_filling','pending_clarification'])): ?>
    <a href="<?= $base ?>/dv/fill.php?id=<?= $id ?>" class="btn btn-sm btn-warning">
      <i class="bi bi-pencil me-1"></i>Edit / Fill
    </a>
    <?php endif; ?>
    <a href="<?= $base ?>/dv/pdf.php?id=<?= $id ?>" target="_blank" class="btn btn-sm btn-outline-dark">
      <i class="bi bi-file-pdf me-1"></i>Print PDF
    </a>
    <?php if (isAdmin()): ?>
    <a href="<?= $base ?>/dv/delete.php?id=<?= $id ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this deviation and all related records?');">
      <i class="bi bi-trash me-1"></i>Delete
    </a>
    <?php endif; ?>
    <?php if (in_array($dev['status'],['approved','pending_implementation']) && (in_array($type,['implementer','drafter']) || isAdmin()) && !$impl): ?>
    <a href="<?= $base ?>/dv/implement.php?id=<?= $id ?>" class="btn btn-sm btn-success">
      <i class="bi bi-tools me-1"></i>Record Implementation
    </a>
    <?php endif; ?>
  </div>
</div>

<?php if ($previousRevision && (int)$dev['project_revision'] > 1 && in_array($type, ['stores','ppc_lead','scm_manager','program_manager','production_manager','engg_manager','quality_manager','general_manager'])): ?>
<div class="alert alert-warning" style="background:#fff3cd;border-color:#ffeeba;color:#856404;border-left:4px solid #ff9800">
  <div class="d-flex justify-content-between align-items-start">
    <div>
      <strong><i class="bi bi-exclamation-triangle me-2"></i>Updated Revision Submitted for Approval</strong><br>
      <small>This is Revision <?= h($dev['project_revision']) ?> of <?= h($dev['project_id']) ?>. 
      Review the "<strong>Revision Comparison</strong>" section below to see what changed from Revision <?= h($previousRevision['project_revision'] ?: 1) ?>.</small>
    </div>
    <a href="<?= $base ?>/dv/view.php?id=<?= $previousRevision['id'] ?>" class="btn btn-sm btn-outline-warning">
      <i class="bi bi-box-arrow-up-right me-1"></i>View Rev <?= h($previousRevision['project_revision'] ?: 1) ?>
    </a>
  </div>
</div>
<?php endif; ?>

<div class="row g-3">
  <!-- LEFT: DV Details -->
  <div class="col-lg-8">

    <!-- Header block -->
    <div class="card mb-3">
      <div class="card-header d-flex justify-content-between">
        <h6><i class="bi bi-file-text me-2"></i>Deviation Request Form</h6>
        <small class="text-white-50"><?= h($dev['drf_id']) ?></small>
      </div>
      <div class="card-body">
        <div class="row g-2" style="font-size:13px">
          <div class="col-6 col-md-3"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">PROJECT ID</div><strong><?= h($dev['project_id']) ?></strong></div></div>
          <div class="col-6 col-md-2"><div class="p-2 rounded" style="background:<?= getRevisionColor((int)($dev['project_revision'] ?: 1)) ?>"><div class="text-muted" style="font-size:10px">REVISION</div><strong style="font-size:18px;color:#c00"><?= h($dev['project_revision'] ?: 1) ?></strong></div></div>
          <div class="col-6 col-md-3"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">PRODUCT NAME</div><strong><?= h($dev['product_name']) ?></strong></div></div>
          <div class="col-6 col-md-4"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">BOM REVISION</div><strong><?= h($dev['bom_revision'] ?: '—') ?></strong></div></div>
          <div class="col-6 col-md-3"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">DATE RAISED</div><strong><?= $dev['date_raised'] ? date('d M Y', strtotime($dev['date_raised'])) : '—' ?></strong></div></div>
          <div class="col-6 col-md-4"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">CUSTOMER NAME</div><strong><?= h($dev['customer_name']) ?></strong></div></div>
          <div class="col-6 col-md-4"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">PROJECT SCOPE</div><strong><?= h($dev['project_scope'] ?: '—') ?></strong></div></div>
          <div class="col-6 col-md-4"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">DEV. LOG UPDATED</div>
            <span class="badge bg-<?= $dev['deviation_log_updated']==='yes'?'success':'danger' ?>"><?= strtoupper($dev['deviation_log_updated'] ?? 'no') ?></span>
          </div></div>
          <div class="col-6 col-md-2"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">BATCH #</div><strong><?= h($dev['batch_number'] ?: '—') ?></strong></div></div>
          <div class="col-6 col-md-2"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">WO QTY</div><strong><?= h($dev['work_order_qty'] ?: '—') ?></strong></div></div>
          <div class="col-6 col-md-2"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">BATCH QTY</div><strong><?= h($dev['batch_qty'] ?: '—') ?></strong></div></div>
          <div class="col-6 col-md-3"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">VALIDITY</div><strong><?= h($dev['deviation_validity'] ?: '—') ?></strong></div></div>
          <div class="col-6 col-md-3"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">ORIGIN</div>
            <span class="badge bg-<?= $dev['deviation_origin']==='external'?'info':'warning' ?>"><?= strtoupper($dev['deviation_origin']) ?></span>
          </div></div>
          <div class="col-6 col-md-3"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">CATEGORY</div><strong class="badge bg-dark"><?= h($cat) ?></strong></div></div>
          <div class="col-6 col-md-3"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">PART CATEGORY</div><strong><?= h($dev['deviation_part_category'] ? str_replace(',',', ',$dev['deviation_part_category']) : '—') ?></strong></div></div>
          <div class="col-12"><div class="p-2 bg-light rounded"><div class="text-muted" style="font-size:10px">AFFECTED PROCESSES</div><strong><?= h(formatProcessList($dev['affected_process'])) ?></strong></div></div>
        </div>
      </div>
    </div>


    <!-- Attachments: view-only for drafter/approvers -->
    <?php if (!empty($dev['mail_evidence']) || !empty($dev['bom_excel']) || !empty($dev['eml_file'])): ?>
    <div class="card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h6><i class="bi bi-paperclip me-2"></i>Attachments (Uploaded by Initiator)</h6>
        <small class="text-white-50">View Only</small>
      </div>
      <div class="card-body">
        <div class="row g-3">
          <?php if (!empty($dev['mail_evidence'])): ?>
          <div class="col-md-4">
            <div class="p-3 border rounded bg-light">
              <div class="fw-semibold mb-2"><i class="bi bi-image me-2 text-primary"></i>Mail Evidence</div>
              <?php
                $evUrl  = BASE_URL . '/' . ltrim($dev['mail_evidence'], '/');
                $evPath = __DIR__ . '/../../' . ltrim($dev['mail_evidence'], '/');
                $evExt  = strtolower(pathinfo($dev['mail_evidence'], PATHINFO_EXTENSION));
              ?>
              <?php if (in_array($evExt, ['jpg','jpeg','png','gif','webp'])): ?>
                <a href="<?= $evUrl ?>" target="_blank">
                  <img src="<?= $evUrl ?>" alt="Mail Evidence"
                       style="max-width:100%;max-height:180px;border-radius:4px;border:1px solid #ddd">
                </a>
              <?php else: ?>
                <a href="<?= $evUrl ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                  <i class="bi bi-file-earmark-pdf me-1"></i>View PDF Evidence
                </a>
              <?php endif; ?>
            </div>
          </div>
          <?php endif; ?>

          <?php if (!empty($dev['bom_excel'])): ?>
          <div class="col-md-4">
            <div class="p-3 border rounded bg-light">
              <div class="fw-semibold mb-2"><i class="bi bi-file-earmark-excel me-2 text-success"></i>BOM Excel</div>
              <?php $bomUrl = BASE_URL . '/' . ltrim($dev['bom_excel'], '/'); ?>
              <a href="<?= $bomUrl ?>" target="_blank" class="btn btn-sm btn-outline-success">
                <i class="bi bi-download me-1"></i>Download BOM File
              </a>
              <div class="form-text mt-1"><?= h(basename($dev['bom_excel'])) ?></div>
            </div>
          </div>
          <?php endif; ?>

          <?php if (!empty($dev['eml_file'])): ?>
          <div class="col-md-4">
            <div class="p-3 border rounded bg-light">
              <div class="fw-semibold mb-2"><i class="bi bi-envelope me-2 text-info"></i>EML File</div>
              <?php $emlUrl = BASE_URL . '/' . ltrim($dev['eml_file'], '/'); ?>
              <a href="<?= $emlUrl ?>" target="_blank" class="btn btn-sm btn-outline-info">
                <i class="bi bi-download me-1"></i>Download EML File
              </a>
              <div class="form-text mt-1"><?= h(basename($dev['eml_file'])) ?></div>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <?php if (count($revisionHistory) > 1): ?>
    <div class="card mb-3">
      <div class="card-header"><h6><i class="bi bi-clock-history me-2"></i>Revision History</h6></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm table-zt mb-0">
            <thead>
              <tr>
                <th>Rev</th>
                <th>DRF ID</th>
                <th>Status</th>
                <th>Updated</th>
                <th>Change Summary</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($revisionHistory as $rev): ?>
              <tr>
                <td><?= h($rev['project_revision'] ?: 1) ?></td>
                <td><a href="<?= $base ?>/dv/view.php?id=<?= $rev['id'] ?>" class="text-decoration-none"><?= h($rev['drf_id']) ?></a></td>
                <td><?= statusBadge($rev['status']) ?></td>
                <td><?= $rev['updated_at'] ? date('d M Y', strtotime($rev['updated_at'])) : '—' ?></td>
                <td><?= h($rev['reason_for_deviation'] ? mb_strimwidth($rev['reason_for_deviation'], 0, 80, '...') : '—') ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($previousRevision): ?>
    <div class="card mb-3">
      <div class="card-header"><h6><i class="bi bi-arrow-repeat me-2"></i>Revision Comparison</h6></div>
      <div class="card-body">
        <div class="mb-2">Compared with Revision <?= h($previousRevision['project_revision'] ?: 1) ?> – <?= h($previousRevision['drf_id']) ?>.</div>
        <?php if ($revisionChanges): ?>
        <ul class="mb-0">
          <?php foreach ($revisionChanges as $change): ?>
          <li><?= h($change) ?></li>
          <?php endforeach; ?>
        </ul>
        <?php else: ?>
        <div class="text-muted">No tracked changes from the previous revision were detected.</div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Feasibility & Customer Confirmation -->
    <?php if ($dev['feasibility_note'] || $dev['customer_acceptance'] || $dev['reason_for_deviation']): ?>
    <div class="card mb-3">
      <div class="card-header"><h6><i class="bi bi-clipboard-check me-2"></i>Feasibility & Confirmation Details</h6></div>
      <div class="card-body" style="font-size:13px">
        <?php if ($dev['feasibility_note']): ?>
        <div class="mb-2"><strong>Feasibility:</strong><p class="mb-0 text-muted"><?= nl2br(h($dev['feasibility_note'])) ?></p></div>
        <?php endif; ?>
        <?php if ($dev['customer_acceptance']): ?>
        <div class="mb-2"><strong>Customer Acceptance:</strong><p class="mb-0 text-muted"><?= nl2br(h($dev['customer_acceptance'])) ?></p></div>
        <?php endif; ?>
        <?php if ($dev['reason_for_deviation']): ?>
        <div class="mb-2"><strong>Reason for Deviation:</strong>
          <div class="p-2 bg-light rounded mt-1"><?= nl2br(h($dev['reason_for_deviation'])) ?></div>
        </div>
        <?php endif; ?>
        <?php if ($dev['special_instruction']): ?>
        <div><strong>Special Instruction:</strong><p class="mb-0 text-warning"><?= nl2br(h($dev['special_instruction'])) ?></p></div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Material Table -->
    <?php if (!empty($matRows)): ?>
    <div class="card mb-3">
      <div class="card-header"><h6><i class="bi bi-table me-2"></i>Material Deviation Details</h6></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-bordered table-sm mb-0" style="font-size:11.5px;min-width:1200px">
            <thead style="background:#1e3a5f;color:#fff">
              <tr>
                <th rowspan="2">#</th>
                <th colspan="5" class="text-center">Current Requirement</th>
                <th colspan="7" class="text-center">Requested Deviation</th>
              </tr>
              <tr>
                <th>MPN</th><th>Description</th><th>Ref.Des</th><th>Qty/Assy</th><th>Req.Qty</th>
                <th>MPN</th><th>Description</th><th>Ref.Des</th><th>Avail.Qty</th>
                <th>Short.Qty</th><th>Aff.Boards</th><th>What is Deviation</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($matRows as $r): ?>
              <tr>
                <td><?= $r['sl_no'] ?></td>
                <td><?= h($r['curr_mpn']) ?></td><td><?= h($r['curr_description']) ?></td>
                <td><?= h($r['curr_ref_des']) ?></td><td><?= h($r['qty_assy']) ?></td>
                <td><?= h($r['required_qty']) ?></td><td><?= h($r['req_mpn']) ?></td>
                <td><?= h($r['req_description']) ?></td><td><?= h($r['req_ref_des']) ?></td>
                <td><?= h($r['available_qty']) ?></td><td><?= h($r['shortage_qty']) ?></td>
                <td><?= h($r['affected_boards_qty']) ?></td><td><?= h($r['what_is_deviation']) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- Method rows -->
    <?php if (!empty($methRows)): ?>
    <div class="card mb-3">
      <div class="card-header"><h6><i class="bi bi-table me-2"></i>Method / Machine / Man / Environment Details</h6></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-bordered table-sm mb-0">
            <thead style="background:#1e3a5f;color:#fff">
              <tr><th>#</th><th>Current Requirement</th><th>Requested Deviation</th><th>Reason</th></tr>
            </thead>
            <tbody>
              <?php foreach ($methRows as $r): ?>
              <tr>
                <td><?= $r['sl_no'] ?></td>
                <td><?= nl2br(h($r['current_requirement'])) ?></td>
                <td><?= nl2br(h($r['requested_deviation'])) ?></td>
                <td><?= nl2br(h($r['reason'])) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- CFT Rows -->
    <?php if (!empty($cftRows)): ?>
    <div class="card mb-3">
      <div class="card-header"><h6><i class="bi bi-people me-2"></i>CFT Action Points</h6></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-bordered table-sm mb-0">
            <thead style="background:#1e3a5f;color:#fff">
              <tr><th>#</th><th>Action Points</th><th>Responsibility</th><th>Target Date</th><th>Status</th><th>Verified By</th></tr>
            </thead>
            <tbody>
              <?php foreach ($cftRows as $r): ?>
              <tr>
                <td><?= $r['sl_no'] ?></td>
                <td><?= nl2br(h($r['action_points'])) ?></td>
                <td><?= h($r['responsibility']) ?></td>
                <td><?= $r['target_date'] ? date('d M Y', strtotime($r['target_date'])) : '—' ?></td>
                <td><?= h($r['action_status'] ?: '—') ?></td>
                <td><?= h($r['verified_by_name'] ?: '—') ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- Approval Signature Block (print view) -->
    <div class="card mb-3">
      <div class="card-header"><h6><i class="bi bi-pen me-2"></i>Approval Signatures</h6></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-bordered table-sm mb-0" style="font-size:12px">
            <thead style="background:#2b5190;color:#fff">
              <tr>
                <th>Details</th>
                <th>Drafted By</th>
                <th>Initiated By</th>
                <?php foreach (APPROVAL_STEPS as $s): ?>
                <th><?= h($s['label']) ?></th>
                <?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td><strong>Name</strong></td>
                <td><?= h($dev['drafter_name'] ?? '—') ?></td>
                <td><?= h($dev['created_by_name'] ?? '—') ?></td>
                <?php foreach ($approvals as $ap): ?>
                <td><?= h($ap['approver_name'] ?? '—') ?></td>
                <?php endforeach; ?>
              </tr>
              <tr>
                <td><strong>Status</strong></td>
                <td><span class="badge bg-secondary">MP</span></td>
                <td><span class="badge bg-info">AM</span></td>
                <?php foreach ($approvals as $ap):
                  $cls = ['pending'=>'secondary','approved'=>'success','conditionally_approved'=>'warning','rejected'=>'danger'][$ap['status']] ?? 'secondary';
                  $lbl = ['pending'=>'Pending','approved'=>'Approved','conditionally_approved'=>'Conditional','rejected'=>'Rejected'][$ap['status']] ?? $ap['status'];
                ?>
                <td><span class="badge bg-<?= $cls ?>"><?= $lbl ?></span></td>
                <?php endforeach; ?>
              </tr>
              <tr>
                <td><strong>Date</strong></td>
                <td>—</td><td>—</td>
                <?php foreach ($approvals as $ap): ?>
                <td><?= $ap['action_at'] ? date('d M y', strtotime($ap['action_at'])) : '—' ?></td>
                <?php endforeach; ?>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Rejection info -->
    <?php if ($dev['status'] === 'pending_clarification' && $dev['rejection_reason']): ?>
    <div class="alert alert-danger">
      <strong><i class="bi bi-x-circle me-2"></i>Rejected – Clarification Required</strong>
      <p class="mb-0 mt-1"><?= nl2br(h($dev['rejection_reason'])) ?></p>
    </div>
    <?php endif; ?>

    <!-- Clarification form for MP -->
    <?php if ($canClarify): ?>
    <div class="card mb-3 border-warning">
      <div class="card-header" style="background:#c77800"><h6 class="text-white"><i class="bi bi-chat-text me-2"></i>Submit Clarification</h6></div>
      <div class="card-body">
        <form method="post">
          <input type="hidden" name="action" value="clarify">
          <label class="form-label">Your Clarification / Response to Rejection</label>
          <textarea class="form-control mb-3" name="clarification" rows="4" required placeholder="Explain the changes or provide clarification here…"></textarea>
          <button type="submit" class="btn btn-warning"
                  onclick="return confirmSubmit('Submit clarification? The approver will be notified.')">
            <i class="bi bi-send me-1"></i>Submit Clarification
          </button>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <!-- Approval action for current approver -->
    <?php if ($canApprove): ?>
    <div class="card mb-3 border-primary">
      <div class="card-header" style="background:#2b5190"><h6 class="text-white"><i class="bi bi-check2-circle me-2"></i>Your Approval Required – <?= h($myApprovalRow['approver_label']) ?></h6></div>
      <div class="card-body">
        <form method="post" id="approvalForm">
          <div class="mb-3">
            <label class="form-label">Approval Type</label>
            <div class="d-flex gap-3">
              <div class="form-check">
                <input class="form-check-input" type="radio" name="approval_type" value="full" id="apFull" checked>
                <label class="form-check-label text-success fw-bold" for="apFull"><i class="bi bi-check-circle me-1"></i>Approve</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="radio" name="approval_type" value="conditional" id="apCond">
                <label class="form-check-label text-warning fw-bold" for="apCond"><i class="bi bi-exclamation-circle me-1"></i>Conditionally Approve</label>
              </div>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label">Comments (optional)</label>
            <textarea class="form-control" name="comments" rows="2" placeholder="Any comments or conditions…"></textarea>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" name="action" value="approve" class="btn btn-success"
                    onclick="return confirmSubmit('Confirm your approval?')">
              <i class="bi bi-check2-circle me-1"></i>Submit Approval
            </button>
            <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#rejectModal">
              <i class="bi bi-x-circle me-1"></i>Reject
            </button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <!-- Implementation / Close (for MP after approval) -->
    <?php if (in_array($dev['status'],['approved','pending_implementation']) && ($type === 'implementer' || $type === 'drafter' || isAdmin()) && !$impl): ?>
    <div class="card mb-3 border-success">
      <div class="card-header" style="background:#1a6e3c"><h6 class="text-white"><i class="bi bi-check-all me-2"></i>Record Implementation & Close Deviation</h6></div>
      <div class="card-body">
        <form method="post">
          <input type="hidden" name="action" value="close">
          <div class="section-header">Implemented By</div>
          <div class="row g-3">
            <div class="col-md-3"><label class="form-label">Shift</label><input type="text" class="form-control" name="impl_shift" placeholder="A/B/C"></div>
            <div class="col-md-3"><label class="form-label">Date</label><input type="date" class="form-control" name="impl_date" value="<?= date('Y-m-d') ?>"></div>
            <div class="col-md-3"><label class="form-label">Emp ID</label><input type="text" class="form-control" name="impl_emp_id"></div>
            <div class="col-md-3"><label class="form-label">Name</label><input type="text" class="form-control" name="impl_name"></div>
          </div>
          <div class="section-header mt-3">Verified By (QC Confirmation)</div>
          <div class="row g-3">
            <div class="col-md-3"><label class="form-label">Shift</label><input type="text" class="form-control" name="ver_shift"></div>
            <div class="col-md-3"><label class="form-label">Emp ID</label><input type="text" class="form-control" name="ver_emp_id"></div>
            <div class="col-md-6"><label class="form-label">Name</label><input type="text" class="form-control" name="ver_name"></div>
          </div>
          <div class="row g-3 mt-1">
            <div class="col-md-8">
              <label class="form-label">Affected Board Serial Numbers</label>
              <textarea class="form-control" name="board_serials" rows="2" placeholder="Serial numbers of affected boards…"></textarea>
            </div>
            <div class="col-md-4">
              <label class="form-label">Closure Status</label>
              <select class="form-select" name="closure_status">
                <option value="Closed">Closed</option>
                <option value="Partially Closed">Partially Closed</option>
                <option value="Pending">Pending</option>
              </select>
            </div>
          </div>
          <div class="mt-3">
            <button type="submit" class="btn btn-success"
                    onclick="return confirmSubmit('Close this deviation? This action cannot be undone.')">
              <i class="bi bi-archive me-1"></i>Close Deviation
            </button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <!-- Implementation record (if closed) -->
    <?php if ($impl): ?>
    <div class="card mb-3">
      <div class="card-header" style="background:#155724"><h6 class="text-white"><i class="bi bi-archive me-2"></i>Implementation Record</h6></div>
      <div class="card-body">
        <div class="row g-2" style="font-size:13px">
          <div class="col-md-3"><strong>Shift:</strong> <?= h($impl['shift'] ?: '—') ?></div>
          <div class="col-md-3"><strong>Date:</strong> <?= $impl['date_of_implementation'] ? date('d M Y', strtotime($impl['date_of_implementation'])) : '—' ?></div>
          <div class="col-md-3"><strong>Emp ID:</strong> <?= h($impl['emp_id'] ?: '—') ?></div>
          <div class="col-md-3"><strong>Impl. By:</strong> <?= h($impl['impl_name'] ?: '—') ?></div>
          <div class="col-md-3"><strong>QC Shift:</strong> <?= h($impl['verify_shift'] ?: '—') ?></div>
          <div class="col-md-3"><strong>QC Emp:</strong> <?= h($impl['verify_emp_id'] ?: '—') ?></div>
          <div class="col-md-3"><strong>QC Name:</strong> <?= h($impl['verify_name'] ?: '—') ?></div>
          <div class="col-md-3"><strong>Status:</strong> <span class="badge bg-dark"><?= h($impl['closure_status']) ?></span></div>
          <div class="col-12"><strong>Board Serials:</strong> <?= nl2br(h($impl['affected_board_serials'] ?: '—')) ?></div>
        </div>
      </div>
    </div>
    <?php endif; ?>

  </div><!-- /col-lg-8 -->

  <!-- RIGHT: Approval Timeline + Logs -->
  <div class="col-lg-4">

    <!-- Approval Timeline -->
    <div class="card mb-3">
      <div class="card-header"><h6><i class="bi bi-diagram-3 me-2"></i>Approval Chain</h6></div>
      <div class="card-body">
        <?php if (empty($approvals)): ?>
        <p class="text-muted text-center py-3" style="font-size:13px">
          <i class="bi bi-hourglass me-2"></i>Approval chain not yet initiated.
        </p>
        <?php else: ?>
        <div class="approval-timeline">
          <?php foreach ($approvals as $ap):
            $dotClass = match($ap['status']) {
              'approved'              => 'approved',
              'conditionally_approved'=> 'cond',
              'rejected'              => 'rejected',
              default                 => ($ap['seq'] == $dev['current_approval_seq'] && $dev['status'] === 'in_approval') ? 'active' : 'pending'
            };
          ?>
          <div class="apl-item">
            <div class="apl-dot <?= $dotClass ?>"></div>
            <div class="apl-box">
              <div style="font-size:12px;font-weight:600"><?= h($ap['approver_label']) ?></div>
              <div style="font-size:11px;color:#555"><?= h($ap['approver_name'] ?? 'Not Assigned') ?></div>
              <div class="mt-1">
                <?php
                  $badges = [
                    'pending'               => ['secondary','Pending'],
                    'approved'              => ['success','Approved'],
                    'conditionally_approved'=> ['warning','Conditional'],
                    'rejected'              => ['danger','Rejected'],
                  ];
                  [$bc,$bl] = $badges[$ap['status']] ?? ['secondary',$ap['status']];
                ?>
                <span class="badge bg-<?= $bc ?>"><?= $bl ?></span>
                <?php if ($ap['action_at']): ?>
                <span style="font-size:10px;color:#888"><?= date('d M y', strtotime($ap['action_at'])) ?></span>
                <?php endif; ?>
              </div>
              <?php if ($ap['comments']): ?>
              <div class="mt-1 p-1 bg-light rounded" style="font-size:11px"><i class="bi bi-chat-text me-1"></i><?= h($ap['comments']) ?></div>
              <?php endif; ?>
              <?php if ($ap['rejection_reason']): ?>
              <div class="mt-1 p-1 bg-danger bg-opacity-10 rounded" style="font-size:11px;color:#c00"><i class="bi bi-x-circle me-1"></i><?= h($ap['rejection_reason']) ?></div>
              <?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Assignment Info -->
    <div class="card mb-3">
      <div class="card-header"><h6><i class="bi bi-person-lines-fill me-2"></i>Assigned Personnel</h6></div>
      <div class="card-body" style="font-size:13px">
        <div class="mb-2"><strong>Initiated By:</strong><br><?= h($dev['created_by_name'] ?? '—') ?><br><small class="text-muted"><?= h($dev['created_by_email'] ?? '') ?></small></div>
        <div><strong>Drafter:</strong><br><?= h($dev['drafter_name'] ?? 'Not Assigned') ?><br><small class="text-muted"><?= h($dev['drafter_email'] ?? '') ?></small></div>
      </div>
    </div>

    <!-- Activity Log -->
    <div class="card">
      <div class="card-header"><h6><i class="bi bi-activity me-2"></i>Activity Log</h6></div>
      <div class="card-body p-0" style="max-height:320px;overflow-y:auto">
        <ul class="list-group list-group-flush">
          <?php foreach ($logs as $lg): ?>
          <li class="list-group-item" style="font-size:12px">
            <div class="d-flex justify-content-between">
              <strong><?= h($lg['action']) ?></strong>
              <span class="text-muted"><?= date('d M y H:i', strtotime($lg['created_at'])) ?></span>
            </div>
            <div class="text-muted"><?= h($lg['uname'] ?? 'System') ?></div>
            <?php if ($lg['note']): ?><div class="text-secondary mt-1" style="font-size:11px"><?= nl2br(h($lg['note'])) ?></div><?php endif; ?>
          </li>
          <?php endforeach; ?>
          <?php if (empty($logs)): ?><li class="list-group-item text-center text-muted py-3">No activity yet.</li><?php endif; ?>
        </ul>
      </div>
    </div>

  </div><!-- /col-lg-4 -->
</div>

<!-- Reject Modal -->
<?php if ($canApprove): ?>
<div class="modal fade" id="rejectModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title"><i class="bi bi-x-circle me-2"></i>Reject Deviation</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <form method="post">
        <input type="hidden" name="action" value="reject">
        <div class="modal-body">
          <label class="form-label fw-bold">Reason for Rejection *</label>
          <textarea class="form-control" name="rejection_reason" rows="4" required
                    placeholder="Please provide a clear reason so the Drafter can address it…"></textarea>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger">
            <i class="bi bi-x-circle me-1"></i>Confirm Rejection
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<?php render_footer(); ?>

<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/mailer.php';
requireType(['drafter','admin']);

$base  = BASE_URL;
$id    = (int)($_GET['id'] ?? 0);
$dev   = $id ? getDeviation($id) : null;

if (!$dev) { setFlash('danger','Deviation not found.'); header("Location: {$base}/dv/list.php"); exit; }

// MP can only edit their assigned DVs (unless master)
if (!isAdmin() && $dev['drafter_id'] != currentUserId()) {
    setFlash('danger','You are not assigned to this deviation.'); header("Location: {$base}/dv/list.php"); exit;
}

$allowedStatuses = ['submitted_to_drafter','drafter_filling','pending_clarification'];
if (!isAdmin() && !in_array($dev['status'], $allowedStatuses)) {
    setFlash('info','This deviation cannot be edited in its current status.'); header("Location: {$base}/dv/view.php?id={$id}"); exit;
}

// Existing rows
$matRows    = dbFetchAll("SELECT * FROM deviation_materials WHERE deviation_id=? ORDER BY sl_no", [$id]);
$methRows   = dbFetchAll("SELECT * FROM deviation_method_rows WHERE deviation_id=? ORDER BY sl_no", [$id]);
$cftRows    = dbFetchAll("SELECT * FROM deviation_cft WHERE deviation_id=? ORDER BY sl_no", [$id]);
$approvals  = getApprovals($id);
$amUserList = dbFetchAll("SELECT id,name,email FROM users WHERE user_type='initiator' AND active=1");
$previousRevision = $dev['project_id'] ? getPreviousRevisionDeviation($dev['project_id'], (int)$dev['project_revision']) : null;
$revisionPrefillSource = null;
if (empty($matRows) && empty($methRows) && empty($cftRows) && $previousRevision) {
    $matRows = getDeviationMaterials($previousRevision['id']);
    $methRows = getDeviationMethodRows($previousRevision['id']);
    $cftRows = getDeviationCft($previousRevision['id']);
    $revisionPrefillSource = (int)$previousRevision['project_revision'];
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';

    // Build update data
    $upd = [
        'affected_process'      => implode(',', $_POST['affected_process'] ?? []),
        'deviation_part_category'=> implode(',', $_POST['part_category'] ?? []),
        'feasibility_note'      => trim($_POST['feasibility_note'] ?? ''),
        'customer_acceptance'   => trim($_POST['customer_acceptance'] ?? ''),
        'customer_confirmation' => trim($_POST['customer_confirmation'] ?? ''),
        'email_confirmation'    => $_POST['email_confirmation'] ?? 'no',
        'reason_for_deviation'  => trim($_POST['reason_for_deviation'] ?? ''),
        'special_instruction'   => trim($_POST['special_instruction'] ?? ''),
        'deviation_log_updated' => ($_POST['dev_log_updated'] ?? '') === 'yes' ? 'yes' : 'no',
        'status' => 'drafter_filling',
    ];

    if ($action === 'submit_approval') {
        if (!$upd['reason_for_deviation']) $errors[] = 'Reason for Deviation is required before submitting for approval.';
        // Check at least one material or method row
    }

    if (empty($errors)) {
        if ($action === 'submit_approval') {
            $upd['status'] = 'in_approval';
            $upd['submitted_at'] = date('Y-m-d H:i:s');
        }
        dbUpdate('deviations', $upd, 'id=?', [$id]);

        // Save material rows
        dbQuery("DELETE FROM deviation_materials WHERE deviation_id=?", [$id]);
        $currMpns  = $_POST['curr_mpn']   ?? [];
        $currDescs = $_POST['curr_desc']  ?? [];
        $currRefs  = $_POST['curr_ref']   ?? [];
        $qtyAssy   = $_POST['qty_assy']   ?? [];
        $reqQty    = $_POST['req_qty']    ?? [];
        $reqMpns   = $_POST['req_mpn']    ?? [];
        $reqDescs  = $_POST['req_desc']   ?? [];
        $reqRefs   = $_POST['req_ref']    ?? [];
        $availQty  = $_POST['avail_qty']  ?? [];
        $shortQty  = $_POST['short_qty']  ?? [];
        $affBoards = $_POST['aff_boards'] ?? [];
        $whatDev   = $_POST['what_dev']   ?? [];
        foreach ($currMpns as $i => $cm) {
            if (!$cm && !$currDescs[$i] && !$reqMpns[$i]) continue;
            dbInsert('deviation_materials', [
                'deviation_id'     => $id,
                'sl_no'            => $i + 1,
                'curr_mpn'         => $cm,
                'curr_description' => $currDescs[$i] ?? '',
                'curr_ref_des'     => $currRefs[$i]  ?? '',
                'qty_assy'         => ($qtyAssy[$i] ?? '') !== '' ? $qtyAssy[$i] : null,
                'required_qty'     => ($reqQty[$i] ?? '') !== '' ? $reqQty[$i] : null,
                'req_mpn'          => $reqMpns[$i]   ?? '',
                'req_description'  => $reqDescs[$i]  ?? '',
                'req_ref_des'      => $reqRefs[$i]   ?? '',
                'available_qty'    => ($availQty[$i] ?? '') !== '' ? $availQty[$i] : null,
                'shortage_qty'     => ($shortQty[$i] ?? '') !== '' ? $shortQty[$i] : null,
                'affected_boards_qty' => ($affBoards[$i] ?? '') !== '' ? $affBoards[$i] : null,
                'what_is_deviation'=> $whatDev[$i]   ?? '',
            ]);
        }

        // Method rows
        dbQuery("DELETE FROM deviation_method_rows WHERE deviation_id=?", [$id]);
        foreach ($_POST['m_current'] ?? [] as $i => $mc) {
            if (!$mc && !($_POST['m_requested'][$i] ?? '')) continue;
            dbInsert('deviation_method_rows', [
                'deviation_id'        => $id,
                'sl_no'               => $i + 1,
                'current_requirement' => $mc,
                'requested_deviation' => $_POST['m_requested'][$i] ?? '',
                'reason'              => $_POST['m_reason'][$i] ?? '',
            ]);
        }

        // CFT rows
        dbQuery("DELETE FROM deviation_cft WHERE deviation_id=?", [$id]);
        foreach ($_POST['cft_action'] ?? [] as $i => $ca) {
            if (!$ca) continue;
            dbInsert('deviation_cft', [
                'deviation_id'   => $id,
                'sl_no'          => $i + 1,
                'action_points'  => $ca,
                'responsibility' => $_POST['cft_resp'][$i]     ?? '',
                'target_date'    => $_POST['cft_date'][$i]     ?: null,
                'action_status'  => $_POST['cft_status'][$i]   ?? '',
                'verified_by_name'=> $_POST['cft_verified'][$i] ?? '',
            ]);
        }

        logAction($id, $action === 'submit_approval' ? 'Submitted for Approval' : 'MP Details Saved');

        if ($action === 'submit_approval') {
            buildApprovalWorkflow($id);
            advanceApproval($id);
            setFlash('success', 'Deviation submitted for approval. First approver has been notified.');
        } else {
            setFlash('success', 'Deviation details saved.');
        }
        header("Location: {$base}/dv/view.php?id={$id}");
        exit;
    }
}

$cat = $dev['deviation_category'] ?? '';
$existingProcs = explode(',', $dev['affected_process'] ?? '');
$existingParts = explode(',', $dev['deviation_part_category'] ?? '');

$processOptions = ['Baking','Printer','Pick_Place','Pre_Reflow','Reflow','AOI',
                   'Manual_Solder','Wave_Solder','Conformal_Coat','Assembly','Test','FQC_OQC','Packing'];
$partOptions    = ['SMT','THROUGH_HOLE','MECHANICAL','ACCESSORIES','OTHER'];

render_header('Fill Deviation Details – ' . h($dev['drf_id']), 'dv_list');
?>
<div class="d-flex align-items-center gap-2 mb-3 no-print">
  <a href="<?= $base ?>/dv/view.php?id=<?= $id ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
  <h5 class="mb-0">Fill Details: <span class="text-primary"><?= h($dev['drf_id']) ?></span></h5>
  <?= statusBadge($dev['status']) ?>
</div>

<!-- Header info (read-only from AM) -->
<div class="card mb-3">
  <div class="card-header"><h6><i class="bi bi-info-circle me-2"></i>Header Information (Set by Initiator)</h6></div>
  <div class="card-body">
    <div class="row g-2" style="font-size:13px">
      <div class="col-md-2"><strong>DRF ID:</strong><br><?= h($dev['drf_id']) ?></div>
      <div class="col-md-2"><strong>Project:</strong><br><?= h($dev['project_id']) ?></div>
      <div class="col-md-2"><strong>Product:</strong><br><?= h($dev['product_name']) ?></div>
      <div class="col-md-2"><strong>Customer:</strong><br><?= h($dev['customer_name']) ?></div>
      <div class="col-md-2"><strong>Category:</strong><br><span class="badge bg-dark"><?= h($cat) ?></span></div>
      <div class="col-md-2"><strong>Origin:</strong><br>
        <span class="badge bg-<?= $dev['deviation_origin']==='external'?'info':'warning' ?>"><?= ucfirst($dev['deviation_origin']) ?></span>
      </div>
    </div>
  </div>
</div>


    <!-- View-only attachments in fill form -->
    <?php if (!empty($dev['mail_evidence']) || !empty($dev['bom_excel']) || !empty($dev['eml_file'])): ?>
    <div class="card mb-3">
      <div class="card-header"><h6><i class="bi bi-paperclip me-2"></i>Initiator Attachments (View Only)</h6></div>
      <div class="card-body d-flex flex-wrap gap-3">
        <?php if (!empty($dev['mail_evidence'])): ?>
        <a href="<?= BASE_URL . '/' . ltrim($dev['mail_evidence'],'/') ?>" target="_blank" class="btn btn-outline-primary btn-sm">
          <i class="bi bi-image me-1"></i>View Mail Evidence
        </a>
        <?php endif; ?>
        <?php if (!empty($dev['bom_excel'])): ?>
        <a href="<?= BASE_URL . '/' . ltrim($dev['bom_excel'],'/') ?>" target="_blank" class="btn btn-outline-success btn-sm">
          <i class="bi bi-file-earmark-excel me-1"></i>Download BOM Excel
        </a>
        <?php endif; ?>
        <?php if (!empty($dev['eml_file'])): ?>
        <a href="<?= BASE_URL . '/' . ltrim($dev['eml_file'],'/') ?>" target="_blank" class="btn btn-outline-info btn-sm">
          <i class="bi bi-envelope me-1"></i>Download EML File
        </a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

<?php if ($revisionPrefillSource): ?>
<div class="alert alert-info" style="background:#d1ecf1;border-color:#bee5eb;color:#0c5460">
  <strong><i class="bi bi-arrow-repeat me-2"></i>Revision Prefill:</strong> Loaded details from Project <?= h($dev['project_id']) ?> Revision <?= h($revisionPrefillSource) ?>.
  You may change any fields, and approvers will see highlighted updates against this prior revision.
</div>
<?php endif; ?>

<?php if ($dev['project_revision'] > 1): ?>
<div class="alert alert-warning" style="background:#fff3cd;border-color:#ffeeba;color:#856404">
  <strong><i class="bi bi-info-circle me-2"></i>This is Revision <?= h($dev['project_revision']) ?></strong> of project <?= h($dev['project_id']) ?>.
  Approvers will see this as an updated version and review changes carefully.
</div>
<?php endif; ?>

<?php if ($errors): ?>
<div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post">
<!-- Process & Category -->
<div class="card mb-3">
  <div class="card-header"><h6><i class="bi bi-gear me-2"></i>Affected Process & Part Category</h6></div>
  <div class="card-body">
    <div class="mb-3">
      <label class="form-label fw-bold">Deviation Part Category</label><br>
      <?php foreach ($partOptions as $opt): ?>
      <div class="form-check form-check-inline">
        <input class="form-check-input" type="checkbox" name="part_category[]"
               value="<?= $opt ?>" id="pc_<?= $opt ?>"
               <?= in_array($opt, $existingParts) ? 'checked' : '' ?>>
        <label class="form-check-label" for="pc_<?= $opt ?>"><?= str_replace('_',' ',$opt) ?></label>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="mb-2">
      <label class="form-label fw-bold">Deviation Affected Process</label><br>
      <?php foreach ($processOptions as $opt): ?>
      <div class="form-check form-check-inline">
        <input class="form-check-input" type="checkbox" name="affected_process[]"
               value="<?= $opt ?>" id="ap_<?= $opt ?>"
               <?= in_array($opt, $existingProcs) ? 'checked' : '' ?>>
        <label class="form-check-label" for="ap_<?= $opt ?>"><?= str_replace('_',' ',$opt) ?></label>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="d-flex align-items-center gap-2 mt-2">
      <label class="form-label mb-0 fw-bold">Deviation Log Updated:</label>
      <input type="hidden" name="dev_log_updated" value="yes">
      <span class="badge bg-success">&#10003; Yes (Auto)</span>
    </div>
  </div>
</div>

<!-- Feasibility & Customer -->
<div class="card mb-3">
  <div class="card-header"><h6><i class="bi bi-clipboard-check me-2"></i>Feasibility & Customer Confirmation</h6></div>
  <div class="card-body">
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">Whether deviation implementation is feasible & will not alter FFF?</label>
        <textarea class="form-control" name="feasibility_note" rows="2"><?= h($dev['feasibility_note'] ?? '') ?></textarea>
      </div>
      <div class="col-md-6">
        <label class="form-label">Whether implementation of deviation accepted by customer?</label>
        <textarea class="form-control" name="customer_acceptance" rows="2"><?= h($dev['customer_acceptance'] ?? '') ?></textarea>
      </div>
      <div class="col-md-6">
        <label class="form-label">Customer confirmation received for shipping?</label>
        <textarea class="form-control" name="customer_confirmation" rows="2"><?= h($dev['customer_confirmation'] ?? '') ?></textarea>
      </div>
      <div class="col-md-3">
        <label class="form-label">Customer email confirmation ready?</label>
        <select class="form-select" name="email_confirmation">
          <option value="yes" <?= $dev['email_confirmation']==='yes'?'selected':'' ?>>Yes</option>
          <option value="no"  <?= $dev['email_confirmation']==='no' ?'selected':'' ?>>No</option>
          <option value="na"  <?= $dev['email_confirmation']==='na' ?'selected':'' ?>>Not Applicable</option>
        </select>
      </div>
    </div>
  </div>
</div>

<!-- Reason -->
<div class="card mb-3">
  <div class="card-header"><h6><i class="bi bi-exclamation-circle me-2"></i>Reason for Deviation *</h6></div>
  <div class="card-body">
    <textarea class="form-control" name="reason_for_deviation" rows="3" required><?= h($dev['reason_for_deviation'] ?? '') ?></textarea>
  </div>
</div>

<!-- MATERIAL TABLE -->
<div id="material_block" style="display:<?= $cat==='MATERIAL'?'block':'none' ?>">
<div class="card mb-3">
  <div class="card-header d-flex justify-content-between align-items-center">
    <h6><i class="bi bi-table me-2"></i>Material Deviation Details</h6>
    <button type="button" class="btn btn-sm btn-outline-light" onclick="addMaterialRow('matTbody')">
      <i class="bi bi-plus"></i> Add Row
    </button>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-bordered table-sm mat-table mb-0" style="font-size:11.5px;min-width:1300px">
        <thead style="background:#1e3a5f;color:#fff">
          <tr>
            <th rowspan="2" style="width:30px">#</th>
            <th colspan="5" class="text-center">Current Process / Requirement</th>
            <th colspan="7" class="text-center">Requested Deviation</th>
            <th rowspan="2"></th>
          </tr>
          <tr>
            <th>MPN</th><th>Description</th><th>Ref.Des</th><th>Qty/Assy</th><th>Req.Qty</th>
            <th>MPN</th><th>Description</th><th>Ref.Des</th><th>Avail.Qty</th>
            <th>Short.Qty</th><th>Aff.Boards</th><th>What is Deviation</th>
          </tr>
        </thead>
        <tbody id="matTbody">
          <?php if (empty($matRows)): // blank row ?>
          <tr>
            <td class="text-center">1</td>
            <?php foreach (['curr_mpn','curr_desc','curr_ref','qty_assy','req_qty','req_mpn','req_desc','req_ref','avail_qty','short_qty','aff_boards','what_dev'] as $f): ?>
            <td><input type="text" class="form-control form-control-sm" name="<?= $f ?>[]" placeholder="-"></td>
            <?php endforeach; ?>
            <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)"><i class="bi bi-trash"></i></button></td>
          </tr>
          <?php else: foreach ($matRows as $r): ?>
          <tr>
            <td class="text-center"><?= $r['sl_no'] ?></td>
            <td><input type="text" class="form-control form-control-sm" name="curr_mpn[]"   value="<?= h($r['curr_mpn']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="curr_desc[]"  value="<?= h($r['curr_description']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="curr_ref[]"   value="<?= h($r['curr_ref_des']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="qty_assy[]"   value="<?= h($r['qty_assy']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="req_qty[]"    value="<?= h($r['required_qty']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="req_mpn[]"    value="<?= h($r['req_mpn']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="req_desc[]"   value="<?= h($r['req_description']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="req_ref[]"    value="<?= h($r['req_ref_des']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="avail_qty[]"  value="<?= h($r['available_qty']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="short_qty[]"  value="<?= h($r['shortage_qty']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="aff_boards[]" value="<?= h($r['affected_boards_qty']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="what_dev[]"   value="<?= h($r['what_is_deviation']) ?>"></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)"><i class="bi bi-trash"></i></button></td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
</div>

<!-- METHOD/MACHINE/MAN/ENVIRONMENT TABLE -->
<div id="method_block" style="display:<?= ($cat && $cat!=='MATERIAL')?'block':'none' ?>">
<div class="card mb-3">
  <div class="card-header d-flex justify-content-between align-items-center">
    <h6><i class="bi bi-table me-2"></i>Method / Machine / Man / Environment Details</h6>
    <button type="button" class="btn btn-sm btn-outline-light" onclick="addMethodRow('methTbody')">
      <i class="bi bi-plus"></i> Add Row
    </button>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-bordered table-sm mb-0">
        <thead style="background:#1e3a5f;color:#fff">
          <tr><th style="width:40px">#</th><th>Current Process / Requirement</th><th>Requested Deviation</th><th>Reason</th><th></th></tr>
        </thead>
        <tbody id="methTbody">
          <?php if (empty($methRows)): ?>
          <tr>
            <td class="text-center">1</td>
            <td><textarea class="form-control form-control-sm" name="m_current[]" rows="2"></textarea></td>
            <td><textarea class="form-control form-control-sm" name="m_requested[]" rows="2"></textarea></td>
            <td><textarea class="form-control form-control-sm" name="m_reason[]" rows="2"></textarea></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)"><i class="bi bi-trash"></i></button></td>
          </tr>
          <?php else: foreach ($methRows as $r): ?>
          <tr>
            <td class="text-center"><?= $r['sl_no'] ?></td>
            <td><textarea class="form-control form-control-sm" name="m_current[]" rows="2"><?= h($r['current_requirement']) ?></textarea></td>
            <td><textarea class="form-control form-control-sm" name="m_requested[]" rows="2"><?= h($r['requested_deviation']) ?></textarea></td>
            <td><textarea class="form-control form-control-sm" name="m_reason[]" rows="2"><?= h($r['reason']) ?></textarea></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)"><i class="bi bi-trash"></i></button></td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
</div>

<!-- CFT Table -->
<div class="card mb-3">
  <div class="card-header d-flex justify-content-between align-items-center">
    <h6><i class="bi bi-people me-2"></i>CFT Comments – Risk & Mitigation Plan</h6>
    <button type="button" class="btn btn-sm btn-outline-light" onclick="addCftRow('cftTbody')">
      <i class="bi bi-plus"></i> Add Row
    </button>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-bordered table-sm mb-0">
        <thead style="background:#1e3a5f;color:#fff">
          <tr><th style="width:40px">#</th><th>Action Points</th><th>Responsibility</th><th>Target Date</th><th>Status</th><th>Verified By</th><th></th></tr>
        </thead>
        <tbody id="cftTbody">
          <?php if (empty($cftRows)): ?>
          <tr>
            <td class="text-center">1</td>
            <td><textarea class="form-control form-control-sm" name="cft_action[]" rows="2"></textarea></td>
            <td><input type="text" class="form-control form-control-sm" name="cft_resp[]"></td>
            <td><input type="date" class="form-control form-control-sm" name="cft_date[]"></td>
            <td><input type="text" class="form-control form-control-sm" name="cft_status[]"></td>
            <td><input type="text" class="form-control form-control-sm" name="cft_verified[]"></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)"><i class="bi bi-trash"></i></button></td>
          </tr>
          <?php else: foreach ($cftRows as $r): ?>
          <tr>
            <td class="text-center"><?= $r['sl_no'] ?></td>
            <td><textarea class="form-control form-control-sm" name="cft_action[]" rows="2"><?= h($r['action_points']) ?></textarea></td>
            <td><input type="text" class="form-control form-control-sm" name="cft_resp[]" value="<?= h($r['responsibility']) ?>"></td>
            <td><input type="date" class="form-control form-control-sm" name="cft_date[]" value="<?= h($r['target_date']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="cft_status[]" value="<?= h($r['action_status']) ?>"></td>
            <td><input type="text" class="form-control form-control-sm" name="cft_verified[]" value="<?= h($r['verified_by_name']) ?>"></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)"><i class="bi bi-trash"></i></button></td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Special Instruction -->
<div class="card mb-3">
  <div class="card-header"><h6><i class="bi bi-lightbulb me-2"></i>Special Instructions</h6></div>
  <div class="card-body">
    <textarea class="form-control" name="special_instruction" rows="2"><?= h($dev['special_instruction'] ?? '') ?></textarea>
    <div class="form-text">Note: For "CAN BE SHIPPED" – customer confirmation is MUST.</div>
  </div>
</div>

<div class="d-flex gap-2 no-print mb-4">
  <button type="submit" name="action" value="save" class="btn btn-outline-secondary">
    <i class="bi bi-floppy me-1"></i>Save Progress
  </button>
  <button type="submit" name="action" value="submit_approval" class="btn btn-zt"
          onclick="return confirmSubmit('Submit for approval? Sequential email notifications will be sent to all approvers.')">
    <i class="bi bi-send me-1"></i>Submit for Approval
  </button>
  <a href="<?= $base ?>/dv/view.php?id=<?= $id ?>" class="btn btn-outline-primary ms-auto">
    <i class="bi bi-eye me-1"></i>View DV
  </a>
</div>
</form>

<?php render_footer(); ?>

<?php
/**
 * ZT Deviation System — PDF Report Generator
 * Generates a digital signed PDF matching the ZT-QAD-R-011 format
 * Uses pure HTML→print approach (no external library needed)
 * Access: dv/pdf.php?id=XX
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../assets/logo_data.php';
requireLogin();

$id  = (int)($_GET['id'] ?? 0);
$dev = $id ? getDeviation($id) : null;
if (!$dev) { echo "Deviation not found."; exit; }

// All logged-in users (including verifiers/approvers) can view PDF
$u    = authUser();
$type = $u['user_type'] ?? '';

$matRows  = dbFetchAll("SELECT * FROM deviation_materials WHERE deviation_id=? ORDER BY sl_no", [$id]);
$methRows = dbFetchAll("SELECT * FROM deviation_method_rows WHERE deviation_id=? ORDER BY sl_no", [$id]);
$cftRows  = dbFetchAll("SELECT * FROM deviation_cft WHERE deviation_id=? ORDER BY sl_no", [$id]);
$approvals= getApprovals($id);
$impl     = dbFetch("SELECT * FROM deviation_implementation WHERE deviation_id=?", [$id]);
$revisionHistory = $dev['project_id'] ? getProjectRevisions($dev['project_id']) : [];
$previousRevision = $dev['previous_deviation_id'] ? getDeviation($dev['previous_deviation_id']) : null;
if (!$previousRevision && $dev['project_id']) {
    $previousRevision = getPreviousRevisionDeviation($dev['project_id'], (int)$dev['project_revision']);
}
$revisionChanges = $previousRevision ? getRevisionChangeSummary($dev, $previousRevision) : [];

// Build approval signature cells
$apByType = [];
foreach ($approvals as $ap) {
    $apByType[$ap['approver_type'] . '_' . $ap['seq']] = $ap;
}

function cell(mixed $v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function yesno(?string $v, string $check): string {
    return $v === $check ? '☑' : '☐';
}
function getRevisionColor(int $revision): string {
    return match($revision) {
        1 => '#ffffff',
        2 => '#d4edda',
        3 => '#fff3cd',
        default => '#f8d7da'
    };
}
function getRevisionBadgeColor(int $revision): string {
    return match($revision) {
        1 => 'secondary',
        2 => 'success',
        3 => 'warning',
        default => 'danger'
    };
}
function approvalCell(array $approvals, int $seq): array {
    foreach ($approvals as $ap) {
        if ((int)$ap['seq'] === $seq) return $ap;
    }
    return ['approver_name'=>'','status'=>'pending','action_at'=>'','comments'=>''];
}
function sigBlock(array $ap): string {
    $name = cell($ap['approver_name'] ?? '');
    $date = $ap['action_at'] ? date('d/m/Y', strtotime($ap['action_at'])) : '';
    $st   = $ap['status'] ?? 'pending';
    $color = match($st) {
        'approved', 'conditionally_approved' => '#1a6e3c',
        'rejected' => '#c0392b',
        default    => '#888'
    };
    $stamp = match($st) {
        'approved'              => '✔ APPROVED',
        'conditionally_approved'=> '✔ CONDITIONAL',
        'rejected'              => '✘ REJECTED',
        default                 => 'PENDING'
    };
    return "<div style='font-size:8px;color:#333'>$name</div>
            <div style='font-size:9px;font-weight:bold;color:$color;margin:2px 0'>$stamp</div>
            <div style='font-size:7px;color:#666'>$date</div>";
}

$printedBy  = $u['name'];
$printedAt  = date('d M Y H:i');
$docVersion = 'ZT-QAD-R-011';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>DRF - <?= cell($dev['drf_id']) ?></title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: Arial, sans-serif;
    font-size: 8.5pt;
    color: #111;
    background: #fff;
  }
  .page {
    width: 297mm;
    min-height: 210mm;
    margin: 0 auto;
    padding: 8mm 8mm 6mm;
    background: #fff;
  }
  /* ── Header ── */
  .doc-header {
    display: grid;
    grid-template-columns: 60px 1fr 120px 100px;
    border: 1.5px solid #1e3a5f;
    border-bottom: none;
  }
  .doc-header .logo-cell {
    border-right: 1px solid #1e3a5f;
    padding: 4px;
    display: flex; align-items: center; justify-content: center;
  }
  .doc-header .logo-cell .logo-box {
    background: #1e3a5f;
    color: #fff;
    font-weight: bold;
    font-size: 11pt;
    padding: 6px 8px;
    border-radius: 2px;
    text-align: center;
  }
  .doc-header .title-cell {
    padding: 4px 8px;
    display: flex; align-items: center; justify-content: center;
    border-right: 1px solid #1e3a5f;
  }
  .doc-header .title-cell h1 {
    font-size: 12pt;
    font-weight: bold;
    color: #1e3a5f;
    text-align: center;
    text-transform: uppercase;
    letter-spacing: 1px;
  }
  .doc-header .meta-cell {
    padding: 3px 5px;
    border-right: 1px solid #1e3a5f;
    font-size: 7pt;
    line-height: 1.6;
  }
  .doc-header .drf-cell {
    padding: 3px 5px;
    font-size: 7pt;
    line-height: 1.8;
  }
  /* ── Table base ── */
  table.dv {
    width: 100%;
    border-collapse: collapse;
    border: 1.5px solid #1e3a5f;
    font-size: 7.5pt;
  }
  table.dv td, table.dv th {
    border: 0.8px solid #aab;
    padding: 2px 4px;
    vertical-align: top;
  }
  table.dv .sec-hdr {
    background: #1e3a5f;
    color: #fff;
    font-weight: bold;
    font-size: 7.5pt;
    text-align: center;
    padding: 3px 4px;
  }
  table.dv .row-hdr {
    background: #dce6f4;
    font-weight: bold;
    font-size: 7pt;
    white-space: nowrap;
  }
  table.dv .val {
    font-size: 7.5pt;
  }
  /* ── Approval signature table ── */
  table.sig-table {
    width: 100%;
    border-collapse: collapse;
    border: 1.5px solid #1e3a5f;
    margin-top: 1px;
  }
  table.sig-table td, table.sig-table th {
    border: 0.8px solid #aab;
    padding: 2px 3px;
    vertical-align: top;
    font-size: 7pt;
  }
  table.sig-table .col-hdr {
    background: #1e3a5f;
    color: #fff;
    font-weight: bold;
    font-size: 6.5pt;
    text-align: center;
    line-height: 1.3;
  }
  table.sig-table .sig-cell {
    min-height: 28px;
    text-align: center;
  }
  /* ── Implementation table ── */
  table.impl-table {
    width: 100%;
    border-collapse: collapse;
    border: 1.5px solid #1e3a5f;
    margin-top: 1px;
  }
  table.impl-table td {
    border: 0.8px solid #aab;
    padding: 2px 4px;
    font-size: 7.5pt;
  }
  table.impl-table .impl-hdr {
    background: #1a6e3c;
    color: #fff;
    font-weight: bold;
    font-size: 7pt;
    text-align: center;
  }
  /* ── Footer watermark ── */
  .doc-footer {
    margin-top: 4px;
    display: flex;
    justify-content: space-between;
    font-size: 6.5pt;
    color: #888;
    border-top: 0.5px solid #ccc;
    padding-top: 2px;
  }
  .digital-stamp {
    background: #e8f4f8;
    border: 1px solid #2b5190;
    border-radius: 3px;
    padding: 2px 6px;
    font-size: 6.5pt;
    color: #1e3a5f;
  }

  /* ── Page 2 ── */
  .page2 {
    margin-top: 0;
    padding: 8mm 8mm 6mm;
    background: #fff;
  }
  @media print {
    .page2 {
      page-break-before: always;
      margin: 0;
      padding: 6mm;
    }
  }
  @media screen {
    .page2 {
      margin-top: 30px;
      border-top: 3px dashed #1e3a5f;
      padding-top: 20px;
    }
  }

  /* ── Print ── */
  @media print {
    body { margin: 0; }
    .page { margin: 0; padding: 6mm; width: 100%; }
    .no-print { display: none !important; }
    @page { size: A3 landscape; margin: 5mm; }
  }
  @media screen {
    body { background: #e0e0e0; }
    .page { box-shadow: 0 4px 24px rgba(0,0,0,.18); margin: 20px auto; }
  }
</style>
</head>
<body>

<!-- Print Button (screen only) -->
<div class="no-print" style="text-align:center;padding:12px;background:#1e3a5f">
  <button onclick="window.print()" style="background:#e8a020;color:#fff;border:none;padding:8px 24px;font-size:13px;border-radius:4px;cursor:pointer;font-weight:bold">
    🖨 Print / Save as PDF
  </button>
  <a href="view.php?id=<?= $id ?>" style="color:#fff;margin-left:16px;font-size:12px">← Back to Deviation</a>
  <span style="color:rgba(255,255,255,.6);font-size:11px;margin-left:24px">
    Tip: In Print dialog → select "Save as PDF" and set paper to A3 Landscape
  </span>
</div>

<div class="page">

  <!-- ══════════════════════════════════════════════════════ -->
  <!-- DOCUMENT HEADER                                        -->
  <!-- ══════════════════════════════════════════════════════ -->
  <div class="doc-header" style="background:<?= getRevisionColor((int)($dev['project_revision'] ?? 1)) ?>">
    <div class="logo-cell" style="padding:4px;text-align:center">
      <img src="<?= LOGO_BASE64 ?>" alt="<?= COMPANY_NAME ?>"
           style="height:38px;width:38px;object-fit:contain">
    </div>
    <div class="title-cell" style="flex-direction:column;gap:2px">
      <h1 style="font-size:11pt">Deviation Request Form</h1>
      <div style="font-size:8pt;color:#555;font-weight:600"><?= COMPANY_NAME ?></div>
    </div>
    <div class="meta-cell" style="background:<?= getRevisionColor((int)($dev['project_revision'] ?? 1)) ?>;padding:8px;border-radius:4px">
      <strong>Doc No:</strong> <?= $docVersion ?><br>
      <strong>Issue No:</strong> 01 &nbsp; <strong>Rev:</strong> <span style="font-size:14px;font-weight:bold;color:#c00"><?= cell((string)($dev['project_revision'] ?? 1)) ?></span><br>
      <strong>Dept:</strong> Quality
    </div>
    <div class="drf-cell">
      <strong>DRF ID:</strong><br>
      <span style="font-size:8pt;font-weight:bold;color:#1e3a5f"><?= cell($dev['drf_id']) ?></span><br>
      <strong>Date:</strong> <?= $dev['date_raised'] ? date('d/m/Y', strtotime($dev['date_raised'])) : date('d/m/Y') ?>
    </div>
  </div>

  <!-- ══════════════════════════════════════════════════════ -->
  <!-- ROW 1: Project Info                                    -->
  <!-- ══════════════════════════════════════════════════════ -->
  <table class="dv">
    <tr>
      <td class="row-hdr" style="width:80px">Project ID</td>
      <td class="val" style="width:140px"><?= cell($dev['project_id']) ?></td>
      <td class="row-hdr" style="width:70px">Revision</td>
      <td class="val" style="width:70px"><?= cell((string)($dev['project_revision'] ?? 1)) ?></td>
      <td class="row-hdr" style="width:70px">BOM Revision</td>
      <td class="val" style="width:70px"><?= cell($dev['bom_revision'] ?? '') ?></td>
      <td class="row-hdr" style="width:70px">DRF ID &amp; Date</td>
      <td class="val"><?= cell($dev['drf_id']) ?><br><?= $dev['date_raised'] ? date('d/m/Y', strtotime($dev['date_raised'])) : '' ?></td>
    </tr>
    <tr>
      <td class="row-hdr">Customer Name</td>
      <td class="val" colspan="3"><?= cell($dev['customer_name']) ?></td>
      <td class="row-hdr">Project Scope</td>
      <td class="val"><?= cell($dev['project_scope'] ?? '') ?></td>
      <td class="row-hdr">Dev. Log Updated</td>
      <td class="val">☑ Yes</td>
      <td class="row-hdr">Deviation Initiated By</td>
      <td class="val"><?= cell($dev['created_by_name']) ?></td>
    </tr>
    <tr>
      <td class="row-hdr">Batch Number</td>
      <td class="val"><?= cell($dev['batch_number'] ?? '') ?></td>
      <td class="row-hdr">Work Order Qty</td>
      <td class="val"><?= cell($dev['work_order_qty'] ?? '') ?></td>
      <td class="row-hdr">Batch Qty</td>
      <td class="val"><?= cell($dev['batch_qty'] ?? '') ?></td>
      <td class="row-hdr">Deviation Validity</td>
      <td class="val" colspan="3"><?= cell($dev['deviation_validity'] ?? '') ?></td>
    </tr>
    <tr>
      <td class="row-hdr">Deviation Origin</td>
      <td class="val" colspan="3">
        <?= yesno($dev['deviation_origin'],'external') ?> Customer / External &nbsp;&nbsp;
        <?= yesno($dev['deviation_origin'],'internal') ?> Internal
      </td>
      <td class="row-hdr">Deviation Category</td>
      <td class="val"><strong><?= cell($dev['deviation_category'] ?? '') ?></strong></td>
      <td class="row-hdr" colspan="2">Deviation Part Category</td>
      <td class="val" colspan="2">
        <?php
        $parts = explode(',', $dev['deviation_part_category'] ?? '');
        foreach (['SMT','THROUGH_HOLE','MECHANICAL','ACCESSORIES','OTHER'] as $p):
          echo (in_array($p,$parts) ? '☑' : '☐') . ' ' . str_replace('_',' ',$p) . ' &nbsp; ';
        endforeach; ?>
      </td>
    </tr>
    <tr>
      <td class="row-hdr" style="white-space:nowrap">Affected Process</td>
      <td class="val" colspan="9">
        <?php
        $procs = explode(',', $dev['affected_process'] ?? '');
        $allProcs = ['Baking','Printer','Pick_Place','Pre_Reflow','Reflow','AOI',
                     'Manual_Solder','Wave_Solder','Conformal_Coat','Assembly','Test','FQC_OQC','Packing'];
        foreach ($allProcs as $p):
          echo (in_array($p,$procs) ? '☑' : '☐') . ' ' . str_replace('_',' ',$p) . ' &nbsp; ';
        endforeach; ?>
      </td>
    </tr>
  </table>

  <!-- ══════════════════════════════════════════════════════ -->
  <!-- FEASIBILITY & CUSTOMER CONFIRMATION                    -->
  <!-- ══════════════════════════════════════════════════════ -->
  <table class="dv" style="margin-top:1px">
    <tr>
      <td class="row-hdr" style="width:180px">Whether deviation implementation is feasible &amp; will not alter FFF?</td>
      <td class="val" colspan="3"><?= nl2br(cell($dev['feasibility_note'] ?? '')) ?></td>
      <td class="row-hdr" style="width:80px">Updated By</td>
      <td class="val"><?= cell($dev['drafter_name'] ?? '') ?></td>
    </tr>
    <tr>
      <td class="row-hdr">Whether implementation of deviation accepted by customer?</td>
      <td class="val" colspan="5"><?= nl2br(cell($dev['customer_acceptance'] ?? '')) ?></td>
    </tr>
    <tr>
      <td class="row-hdr">Whether customer confirmation received for shipping?</td>
      <td class="val" colspan="2"><?= nl2br(cell($dev['customer_confirmation'] ?? '')) ?></td>
      <td class="row-hdr" colspan="2">Customer email confirmation ready?</td>
      <td class="val">
        <?= yesno($dev['email_confirmation'],'yes') ?> Yes &nbsp;
        <?= yesno($dev['email_confirmation'],'no') ?> No &nbsp;
        <?= yesno($dev['email_confirmation'],'na') ?> N/A
      </td>
    </tr>
    <tr>
      <td class="row-hdr">Special Instructions</td>
      <td class="val" colspan="5" style="color:#8b1c1c;font-weight:bold">
        <?= nl2br(cell($dev['special_instruction'] ?? '')) ?>
        <br><small style="font-weight:normal;color:#333">NOTE: FOR "CAN BE SHIPPED" – CUSTOMER CONFIRMATION IS MUST</small>
      </td>
    </tr>
  </table>

  <!-- Reason -->
  <table class="dv" style="margin-top:1px">
    <tr>
      <td class="sec-hdr" colspan="2">REASON FOR DEVIATION</td>
    </tr>
    <tr>
      <td class="val" style="min-height:24px;padding:4px"><?= nl2br(cell($dev['reason_for_deviation'] ?? '')) ?></td>
    </tr>
  </table>

  <!-- ══════════════════════════════════════════════════════ -->
  <!-- MATERIAL TABLE                                         -->
  <!-- ══════════════════════════════════════════════════════ -->
  <?php if (!empty($matRows)): ?>
  <table class="dv" style="margin-top:1px;font-size:7pt">
    <tr>
      <td class="sec-hdr" colspan="13">MATERIAL DEVIATION DETAILS (If Deviation Category is MATERIAL)</td>
    </tr>
    <tr style="background:#dce6f4;font-weight:bold;font-size:6.5pt;text-align:center">
      <td rowspan="2" style="width:16px">#</td>
      <td colspan="5" style="text-align:center">Current Process / Requirement</td>
      <td colspan="7" style="text-align:center">Requested Deviation</td>
    </tr>
    <tr style="background:#dce6f4;font-weight:bold;font-size:6pt;text-align:center">
      <td>MPN</td><td>Description</td><td>Ref.Des</td><td>Qty/Assy</td><td>Req.Qty</td>
      <td>MPN</td><td>Description</td><td>Ref.Des</td><td>Avail.Qty</td>
      <td>Short.Qty</td><td>Aff.Boards</td><td>What is Deviation</td>
    </tr>
    <?php foreach ($matRows as $r): ?>
    <tr>
      <td style="text-align:center"><?= $r['sl_no'] ?></td>
      <td><?= cell($r['curr_mpn']) ?></td>
      <td><?= cell($r['curr_description']) ?></td>
      <td><?= cell($r['curr_ref_des']) ?></td>
      <td style="text-align:right"><?= cell($r['qty_assy']) ?></td>
      <td style="text-align:right"><?= cell($r['required_qty']) ?></td>
      <td><?= cell($r['req_mpn']) ?></td>
      <td><?= cell($r['req_description']) ?></td>
      <td><?= cell($r['req_ref_des']) ?></td>
      <td style="text-align:right"><?= cell($r['available_qty']) ?></td>
      <td style="text-align:right"><?= cell($r['shortage_qty']) ?></td>
      <td style="text-align:right"><?= cell($r['affected_boards_qty']) ?></td>
      <td><?= cell($r['what_is_deviation']) ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>

  <?php if ($previousRevision): ?>
  <table class="dv" style="margin-top:8px">
    <tr>
      <td class="sec-hdr" colspan="4">REVISION CHANGES FROM REV <?= cell((string)($previousRevision['project_revision'] ?? 1)) ?></td>
    </tr>
    <tr>
      <td colspan="4" style="font-size:8px;padding:8px">
        <?php if (!empty($revisionChanges)): ?>
          <ul style="margin:0;padding-left:18px;line-height:1.3">
            <?php foreach ($revisionChanges as $change): ?>
            <li><?= cell($change) ?></li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <?= cell('No material or method changes were detected compared to the prior revision.') ?>
        <?php endif; ?>
      </td>
    </tr>
  </table>
  <?php endif; ?>

  <?php if (count($revisionHistory) > 1): ?>
  <table class="dv" style="margin-top:8px">
    <tr>
      <td class="sec-hdr" colspan="6">REVISION HISTORY</td>
    </tr>
    <tr>
      <td>Rev</td><td>DRF ID</td><td>Status</td><td>Updated</td><td>Reason Summary</td><td>Link</td>
    </tr>
    <?php foreach ($revisionHistory as $rev): ?>
    <tr>
      <td><?= cell((string)$rev['project_revision']) ?></td>
      <td><?= cell($rev['drf_id']) ?></td>
      <td><?= cell($rev['status']) ?></td>
      <td><?= $rev['updated_at'] ? cell(date('d/m/Y', strtotime($rev['updated_at']))) : '—' ?></td>
      <td><?= cell(mb_strimwidth($rev['reason_for_deviation'] ?? '', 0, 80, '...')) ?></td>
      <td><?= $rev['drf_id'] === $dev['drf_id'] ? 'Current' : '' ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>

  <!-- ══════════════════════════════════════════════════════ -->
  <!-- METHOD / MAN / MACHINE TABLE                           -->
  <!-- ══════════════════════════════════════════════════════ -->
  <?php if (!empty($methRows)): ?>
  <table class="dv" style="margin-top:1px">
    <tr>
      <td class="sec-hdr" colspan="4">METHOD / MAN / MACHINE / ENVIRONMENT / MEASUREMENT DETAILS</td>
    </tr>
    <tr style="background:#dce6f4;font-weight:bold;font-size:7pt;text-align:center">
      <td style="width:16px">#</td>
      <td>Current Process / Requirement</td>
      <td>Requested Deviation</td>
      <td>Reason for Deviation</td>
    </tr>
    <?php foreach ($methRows as $r): ?>
    <tr>
      <td style="text-align:center"><?= $r['sl_no'] ?></td>
      <td><?= nl2br(cell($r['current_requirement'])) ?></td>
      <td><?= nl2br(cell($r['requested_deviation'])) ?></td>
      <td><?= nl2br(cell($r['reason'])) ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>

  <!-- ══════════════════════════════════════════════════════ -->
  <!-- CFT COMMENTS                                           -->
  <!-- ══════════════════════════════════════════════════════ -->
  <table class="dv" style="margin-top:1px">
    <tr><td class="sec-hdr" colspan="7">CFT COMMENTS AND RISK &amp; MITIGATION PLAN</td></tr>
    <tr style="background:#dce6f4;font-weight:bold;font-size:7pt;text-align:center">
      <td style="width:16px">#</td>
      <td>Action Points</td>
      <td style="width:80px">Responsibility</td>
      <td style="width:60px">Target Date</td>
      <td style="width:60px">Status</td>
      <td style="width:70px">Verified By</td>
      <td style="width:50px">Sign</td>
    </tr>
    <?php if (empty($cftRows)): ?>
    <tr><td colspan="7" style="height:18px"></td></tr>
    <?php else: foreach ($cftRows as $r): ?>
    <tr>
      <td style="text-align:center"><?= $r['sl_no'] ?></td>
      <td><?= nl2br(cell($r['action_points'])) ?></td>
      <td><?= cell($r['responsibility']) ?></td>
      <td><?= $r['target_date'] ? date('d/m/Y', strtotime($r['target_date'])) : '' ?></td>
      <td><?= cell($r['action_status']) ?></td>
      <td><?= cell($r['verified_by_name']) ?></td>
      <td></td>
    </tr>
    <?php endforeach; endif; ?>
  </table>

  <!-- ══════════════════════════════════════════════════════ -->
  <!-- APPROVAL SIGNATURES                                    -->
  <!-- ══════════════════════════════════════════════════════ -->
  <table class="sig-table" style="margin-top:2px">
    <tr>
      <td class="col-hdr" style="width:50px">DETAILS</td>
      <td class="col-hdr" style="width:60px">DRAFTED BY</td>
      <td class="col-hdr" style="width:60px">INITIATED BY</td>
      <?php foreach (APPROVAL_STEPS as $seq => $step): ?>
      <td class="col-hdr" style="font-size:6pt;max-width:60px"><?= strtoupper($step['label']) ?></td>
      <?php endforeach; ?>
    </tr>
    <tr>
      <td class="row-hdr" style="font-size:7pt">NAME</td>
      <td class="sig-cell" style="font-size:7.5pt"><?= cell($dev['drafter_name'] ?? '') ?></td>
      <td class="sig-cell" style="font-size:7.5pt"><?= cell($dev['created_by_name']) ?></td>
      <?php foreach (APPROVAL_STEPS as $seq => $step):
        $ap = approvalCell($approvals, $seq); ?>
      <td class="sig-cell" style="font-size:7pt"><?= cell($ap['approver_name'] ?? '') ?></td>
      <?php endforeach; ?>
    </tr>
    <tr>
      <td class="row-hdr" style="font-size:7pt">SIGN / STATUS</td>
      <td class="sig-cell" style="height:36px;text-align:center">
        <div style="font-size:8px;color:#1a6e3c;font-weight:bold">✔ DRAFTED</div>
      </td>
      <td class="sig-cell" style="text-align:center">
        <div style="font-size:8px;color:#2b5190;font-weight:bold">✔ INITIATED</div>
      </td>
      <?php foreach (APPROVAL_STEPS as $seq => $step):
        $ap = approvalCell($approvals, $seq); ?>
      <td class="sig-cell"><?= sigBlock($ap) ?></td>
      <?php endforeach; ?>
    </tr>
    <tr>
      <td class="row-hdr" style="font-size:7pt">DATE</td>
      <td class="sig-cell" style="font-size:7pt"><?= $dev['submitted_at'] ? date('d/m/Y', strtotime($dev['submitted_at'])) : '' ?></td>
      <td class="sig-cell" style="font-size:7pt"><?= $dev['date_raised'] ? date('d/m/Y', strtotime($dev['date_raised'])) : '' ?></td>
      <?php foreach (APPROVAL_STEPS as $seq => $step):
        $ap = approvalCell($approvals, $seq); ?>
      <td class="sig-cell" style="font-size:7pt"><?= $ap['action_at'] ? date('d/m/Y', strtotime($ap['action_at'])) : '' ?></td>
      <?php endforeach; ?>
    </tr>
  </table>

  <!-- ══════════════════════════════════════════════════════ -->
  <!-- IMPLEMENTATION RECORD                                  -->
  <!-- ══════════════════════════════════════════════════════ -->
  <table class="impl-table" style="margin-top:2px">
    <tr>
      <td class="impl-hdr" colspan="11">IMPLEMENTATION STATUS &amp; RECORD</td>
      <td class="impl-hdr" colspan="2">CLOSED BY &amp; DATE</td>
    </tr>
    <tr>
      <td class="impl-hdr" colspan="5">IMPLEMENTED BY</td>
      <td class="impl-hdr" colspan="5">VERIFIED BY (QC CONFIRMATION)</td>
      <td class="impl-hdr" colspan="2">DEVIATION AFFECTED BOARD SERIAL NUMBER RECORD</td>
      <td class="impl-hdr">CLOSURE STATUS</td>
    </tr>
    <tr style="background:#dce6f4;font-weight:bold;font-size:7pt;text-align:center">
      <td style="width:35px">Shift</td>
      <td style="width:55px">Date</td>
      <td style="width:40px">Emp ID</td>
      <td style="width:70px">Name</td>
      <td style="width:40px">Sign</td>
      <td style="width:35px">Shift</td>
      <td style="width:40px">Emp ID</td>
      <td style="width:70px">Name</td>
      <td style="width:40px">Sign</td>
      <td colspan="2">&nbsp;</td>
      <td>&nbsp;</td>
      <td style="width:60px">&nbsp;</td>
    </tr>
    <tr>
      <td style="height:22px;font-size:7.5pt;text-align:center"><?= cell($impl['shift'] ?? '') ?></td>
      <td style="font-size:7.5pt;text-align:center"><?= $impl && $impl['date_of_implementation'] ? date('d/m/Y', strtotime($impl['date_of_implementation'])) : '' ?></td>
      <td style="font-size:7.5pt;text-align:center"><?= cell($impl['emp_id'] ?? '') ?></td>
      <td style="font-size:7.5pt"><?= cell($impl['impl_name'] ?? '') ?></td>
      <td></td>
      <td style="font-size:7.5pt;text-align:center"><?= cell($impl['verify_shift'] ?? '') ?></td>
      <td style="font-size:7.5pt;text-align:center"><?= cell($impl['verify_emp_id'] ?? '') ?></td>
      <td style="font-size:7.5pt"><?= cell($impl['verify_name'] ?? '') ?></td>
      <td></td>
      <td colspan="2" style="font-size:7pt"><?= nl2br(cell($impl['affected_board_serials'] ?? '')) ?></td>
      <td style="font-size:7.5pt;font-weight:bold;text-align:center"><?= cell($impl['closure_status'] ?? '') ?></td>
    </tr>
  </table>



  <!-- ══════════════════════════════════════════════════════ -->
  <!-- DIGITAL FOOTER                                         -->
  <!-- ══════════════════════════════════════════════════════ -->
  <div class="doc-footer">
    <div>
      <span class="digital-stamp">
        🔒 Digitally Generated &nbsp;|&nbsp;
        Printed by: <strong><?= cell($printedBy) ?></strong> &nbsp;|&nbsp;
        <?= $printedAt ?> &nbsp;|&nbsp;
        DRF: <?= cell($dev['drf_id']) ?>
      </span>
    </div>
    <div style="text-align:right">
      Doc: <?= $docVersion ?> &nbsp;|&nbsp;
      Status: <strong><?= strtoupper(str_replace('_',' ', $dev['status'])) ?></strong> &nbsp;|&nbsp;
      <?= COMPANY_NAME ?>
    </div>
  </div>


</div><!-- /page 1 -->

<!-- ══════════════════════════════════════════════════════════ -->
<!-- PAGE 2: EMAIL EVIDENCE ATTACHMENT                          -->
<!-- ══════════════════════════════════════════════════════════ -->
<?php
$evPath = !empty($dev['mail_evidence'])
    ? __DIR__ . '/../../' . ltrim($dev['mail_evidence'], '/')
    : null;
$evExt  = $evPath ? strtolower(pathinfo($evPath, PATHINFO_EXTENSION)) : '';
$evUrl  = !empty($dev['mail_evidence'])
    ? BASE_URL . '/' . ltrim($dev['mail_evidence'], '/')
    : null;
$isImage = in_array($evExt, ['jpg','jpeg','png','gif','webp']);
$isPdf   = ($evExt === 'pdf');
?>
<?php if ($evUrl): ?>
<div class="page page2">

  <!-- Page 2 mini header -->
  <div style="display:flex;align-items:center;justify-content:space-between;
              background:#1e3a5f;color:#fff;padding:6px 10px;border-radius:3px 3px 0 0;margin-bottom:6px">
    <div style="display:flex;align-items:center;gap:10px">
      <img src="<?= LOGO_BASE64 ?>" alt="Logo"
           style="height:26px;width:26px;object-fit:contain;
                  filter:brightness(0) invert(1);border-radius:50%;background:rgba(255,255,255,.2)">
      <strong style="font-size:9pt">Mail Evidence – <?= cell($dev['drf_id']) ?></strong>
    </div>
    <div style="font-size:8pt;opacity:.75">
      <?= COMPANY_NAME ?> | Deviation Control System | Page 2
    </div>
  </div>

  <!-- Evidence metadata strip -->
  <table style="width:100%;border-collapse:collapse;border:1px solid #1e3a5f;margin-bottom:6px;font-size:8pt">
    <tr>
      <td style="background:#dce6f4;padding:4px 8px;width:100px;font-weight:bold">DRF ID</td>
      <td style="padding:4px 8px"><?= cell($dev['drf_id']) ?></td>
      <td style="background:#dce6f4;padding:4px 8px;width:100px;font-weight:bold">Project ID</td>
      <td style="padding:4px 8px"><?= cell($dev['project_id']) ?></td>
      <td style="background:#dce6f4;padding:4px 8px;width:100px;font-weight:bold">Customer</td>
      <td style="padding:4px 8px"><?= cell($dev['customer_name']) ?></td>
      <td style="background:#dce6f4;padding:4px 8px;width:80px;font-weight:bold">Date</td>
      <td style="padding:4px 8px"><?= $dev['date_raised'] ? date('d/m/Y', strtotime($dev['date_raised'])) : '' ?></td>
    </tr>
  </table>

  <!-- Evidence image / PDF embed -->
  <div style="border:1.5px solid #1e3a5f;border-radius:3px;overflow:hidden;
              background:#f9f9f9;min-height:160mm;display:flex;align-items:center;justify-content:center">
    <?php if ($isImage): ?>
      <img src="<?= $evUrl ?>"
           alt="Mail Evidence"
           style="max-width:100%;max-height:200mm;object-fit:contain;display:block;margin:auto">
    <?php elseif ($isPdf): ?>
      <div style="width:100%;text-align:center;padding:20px">
        <div style="font-size:48pt;color:#1e3a5f">📄</div>
        <p style="font-size:10pt;color:#333;margin:8px 0">
          <strong>Mail Evidence is a PDF file.</strong>
        </p>
        <p style="font-size:8pt;color:#666">
          File: <?= cell(basename($dev['mail_evidence'])) ?><br>
          <a href="<?= $evUrl ?>" style="color:#1e3a5f">Click to open the PDF →</a>
        </p>
      </div>
    <?php endif; ?>
  </div>

  <!-- BOM Excel note -->
  <?php if (!empty($dev['bom_excel'])): ?>
  <div style="margin-top:6px;border:1px solid #1a6e3c;border-radius:3px;padding:6px 10px;
              background:#f0fff4;font-size:8pt;display:flex;align-items:center;gap:10px">
    <span style="font-size:16pt">📊</span>
    <div>
      <strong>BOM Excel Attached:</strong>
      <?= cell(basename($dev['bom_excel'])) ?> &nbsp;
      <a href="<?= BASE_URL . '/' . ltrim($dev['bom_excel'],'/') ?>" style="color:#1a6e3c">
        Download BOM File →
      </a>
    </div>
  </div>
  <?php endif; ?>

  <!-- Page 2 footer -->
  <div class="doc-footer" style="margin-top:4px">
    <div>
      <span class="digital-stamp">
        🔒 Digitally Generated &nbsp;|&nbsp;
        Printed by: <strong><?= cell($printedBy) ?></strong> &nbsp;|&nbsp;
        <?= $printedAt ?>
      </span>
    </div>
    <div style="text-align:right">
      DRF: <?= cell($dev['drf_id']) ?> &nbsp;|&nbsp;
      <?= COMPANY_NAME ?>
    </div>
  </div>

</div><!-- /page 2 -->
<?php endif; ?>


<script>
// Auto print if ?print=1 in URL
if (new URLSearchParams(window.location.search).get('print') === '1') {
    window.onload = () => setTimeout(() => window.print(), 500);
}
</script>
</body>
</html>

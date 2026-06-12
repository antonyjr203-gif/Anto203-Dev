<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

// ── Labels ────────────────────────────────────────────────────

const APPROVAL_STEPS = [
    1 => ['type' => 'stores',             'label' => 'Stores'],
    2 => ['type' => 'ppc_lead',           'label' => 'PPC Lead'],
    3 => ['type' => 'scm_manager',        'label' => 'SCM Manager'],
    4 => ['type' => 'program_manager',    'label' => 'Program Manager'],
    5 => ['type' => 'production_manager', 'label' => 'Production Manager'],
    6 => ['type' => 'engg_manager',       'label' => 'Engg Manager'],
    7 => ['type' => 'quality_manager',    'label' => 'Quality Manager'],
    8 => ['type' => 'general_manager',    'label' => 'General Manager'],
];

const USER_TYPE_LABELS = [
    'initiator'                 => 'Initiator',
    'drafter'                 => 'Drafter',
    'stores'             => 'Stores',
    'ppc_lead'           => 'PPC Lead',
    'scm_manager'        => 'SCM Manager',
    'program_manager'    => 'Program Manager',
    'production_manager' => 'Production Manager',
    'engg_manager'       => 'Engg Manager',
    'quality_manager'    => 'Quality Manager',
    'general_manager'    => 'General Manager',
    'implementer'        => 'Implementer',
];

const STATUS_LABELS = [
    'draft'                  => ['label' => 'Draft',               'class' => 'secondary'],
    'submitted_to_drafter'        => ['label' => 'Submitted to Drafter','class' => 'info'],
    'drafter_filling'             => ['label' => 'Drafter Filling',     'class' => 'warning'],
    'in_approval'            => ['label' => 'In Approval',         'class' => 'primary'],
    'pending_clarification'  => ['label' => 'Pending Clarification','class'=> 'danger'],
    'approved'               => ['label' => 'Approved',            'class' => 'success'],
    'pending_implementation'  => ['label' => 'Pending Implementation','class'=> 'primary'],
    'rejected'               => ['label' => 'Rejected',            'class' => 'danger'],
    'closed'                 => ['label' => 'Closed',              'class' => 'dark'],
];

// ── DRF ID Generator ──────────────────────────────────────────

function generateDrfId(string $origin = 'external'): string {
    $prefix = ($origin === 'internal') ? DRF_INT_PREFIX : DRF_EXT_PREFIX;
    $year   = date('Y');
    $like   = $prefix . $year . '-%';
    $last   = dbFetch(
        "SELECT drf_id FROM deviations WHERE drf_id LIKE ? ORDER BY id DESC LIMIT 1",
        [$like]
    );
    $seq = 1;
    if ($last) {
        preg_match('/(\d+)$/', $last['drf_id'], $m);
        $seq = (int)($m[1] ?? 0) + 1;
    }
    return $prefix . $year . '-' . str_pad($seq, 3, '0', STR_PAD_LEFT);
}

// ── Approval workflow builder ─────────────────────────────────

function buildApprovalWorkflow(int $deviationId): void {
    $dev = getDeviation($deviationId);
    if (!$dev) return;

    // If this is a revision and the previous one is pending approval, mark it as superseded
    if ($dev['previous_deviation_id']) {
        dbQuery(
            "UPDATE approval_workflow SET status='superseded' WHERE deviation_id=? AND status='pending'",
            [$dev['previous_deviation_id']]
        );
    }

    // Remove old approval workflow for current DV
    dbQuery("DELETE FROM approval_workflow WHERE deviation_id=?", [$deviationId]);
    foreach (APPROVAL_STEPS as $seq => $step) {
        // Find user for this type
        $u = dbFetch(
            "SELECT id FROM users WHERE user_type=? AND active=1 LIMIT 1",
            [$step['type']]
        );
        dbInsert('approval_workflow', [
            'deviation_id'  => $deviationId,
            'seq'           => $seq,
            'approver_type' => $step['type'],
            'approver_label'=> $step['label'],
            'approver_id'   => $u['id'] ?? null,
            'status'        => 'pending',
        ]);
    }
}

// ── Log action ───────────────────────────────────────────────

function logAction(int $devId, string $action, string $note = ''): void {
    dbInsert('deviation_logs', [
        'deviation_id' => $devId,
        'user_id'      => currentUserId(),
        'action'       => $action,
        'note'         => $note,
    ]);
}

// ── Status badge HTML ─────────────────────────────────────────

function statusBadge(string $status): string {
    $s = STATUS_LABELS[$status] ?? ['label' => $status, 'class' => 'secondary'];
    return '<span class="badge bg-' . $s['class'] . '">' . $s['label'] . '</span>';
}

// ── Human-readable type ───────────────────────────────────────

function typeLabel(string $type): string {
    return USER_TYPE_LABELS[$type] ?? ucfirst($type);
}

// ── Get deviation with creator/mp info ───────────────────────

function getDeviation(int $id): ?array {
    return dbFetch(
        "SELECT d.*,
                u1.name AS created_by_name, u1.email AS created_by_email,
                u2.name AS drafter_name, u2.email AS drafter_email
         FROM deviations d
         LEFT JOIN users u1 ON u1.id = d.created_by
         LEFT JOIN users u2 ON u2.id = d.drafter_id
         WHERE d.id = ?",
        [$id]
    );
}
function getNextProjectRevision(string $projectId): int {
    $row = dbFetch("SELECT MAX(project_revision) AS max_rev FROM deviations WHERE project_id = ?", [$projectId]);
    return $row ? ((int)($row['max_rev'] ?? 0) + 1) : 1;
}

function getLatestDeviationByProject(string $projectId): ?array {
    return dbFetch(
        "SELECT * FROM deviations WHERE project_id = ? ORDER BY project_revision DESC LIMIT 1",
        [$projectId]
    );
}

function getPreviousRevisionDeviation(string $projectId, int $currentRevision): ?array {
    return dbFetch(
        "SELECT * FROM deviations WHERE project_id = ? AND project_revision < ? ORDER BY project_revision DESC LIMIT 1",
        [$projectId, $currentRevision]
    );
}

function getProjectRevisions(string $projectId): array {
    return dbFetchAll(
        "SELECT id, drf_id, project_revision, status, updated_at, reason_for_deviation
         FROM deviations
         WHERE project_id = ?
         ORDER BY project_revision ASC",
        [$projectId]
    );
}

function getDeviationMaterials(int $devId): array {
    return dbFetchAll("SELECT * FROM deviation_materials WHERE deviation_id = ? ORDER BY sl_no", [$devId]);
}

function getDeviationMethodRows(int $devId): array {
    return dbFetchAll("SELECT * FROM deviation_method_rows WHERE deviation_id = ? ORDER BY sl_no", [$devId]);
}

function getDeviationCft(int $devId): array {
    return dbFetchAll("SELECT * FROM deviation_cft WHERE deviation_id = ? ORDER BY sl_no", [$devId]);
}

function getRevisionComparison(array $dev, ?array $prevDev): array {
    if (!$prevDev) return ['fields' => [], 'materials' => [], 'methods' => [], 'cfts' => []];

    $result = ['fields' => [], 'materials' => [], 'methods' => [], 'cfts' => []];
    $compareFields = [
        'product_name' => 'Product Name',
        'bom_revision' => 'BOM Revision',
        'customer_name' => 'Customer Name',
        'project_scope' => 'Project Scope',
        'batch_number' => 'Batch Number',
        'work_order_qty' => 'Work Order Qty',
        'batch_qty' => 'Batch Qty',
        'deviation_validity' => 'Deviation Validity',
        'deviation_origin' => 'Deviation Origin',
        'deviation_category' => 'Deviation Category',
        'deviation_part_category' => 'Part Category',
        'affected_process' => 'Affected Process',
        'reason_for_deviation' => 'Reason for Deviation',
        'special_instruction' => 'Special Instruction'
    ];

    foreach ($compareFields as $field => $label) {
        $current = trim((string)($dev[$field] ?? ''));
        $previous = trim((string)($prevDev[$field] ?? ''));
        if ($current !== $previous) {
            $result['fields'][] = [
                'label' => $label,
                'prev' => $previous ?: '—',
                'curr' => $current ?: '—'
            ];
        }
    }

    $currentMat = getDeviationMaterials($dev['id']);
    $previousMat = getDeviationMaterials($prevDev['id']);
    $prevMatByNo = [];
    foreach ($previousMat as $row) {
        $prevMatByNo[$row['sl_no']] = $row;
    }
    foreach ($currentMat as $row) {
        $prev = $prevMatByNo[$row['sl_no']] ?? null;
        $result['materials'][] = [
            'sl_no' => $row['sl_no'],
            'status' => $prev ? 'modified' : 'added',
            'prev' => $prev,
            'curr' => $row
        ];
    }
    foreach ($previousMat as $row) {
        if (!array_key_exists($row['sl_no'], array_column($currentMat, null, 'sl_no'))) {
            $result['materials'][] = [
                'sl_no' => $row['sl_no'],
                'status' => 'removed',
                'prev' => $row,
                'curr' => null
            ];
        }
    }

    $currentMeth = getDeviationMethodRows($dev['id']);
    $previousMeth = getDeviationMethodRows($prevDev['id']);
    $prevMethByNo = [];
    foreach ($previousMeth as $row) {
        $prevMethByNo[$row['sl_no']] = $row;
    }
    foreach ($currentMeth as $row) {
        $prev = $prevMethByNo[$row['sl_no']] ?? null;
        $result['methods'][] = [
            'sl_no' => $row['sl_no'],
            'status' => $prev ? 'modified' : 'added',
            'prev' => $prev,
            'curr' => $row
        ];
    }
    foreach ($previousMeth as $row) {
        if (!array_key_exists($row['sl_no'], array_column($currentMeth, null, 'sl_no'))) {
            $result['methods'][] = [
                'sl_no' => $row['sl_no'],
                'status' => 'removed',
                'prev' => $row,
                'curr' => null
            ];
        }
    }

    $currentCft = getDeviationCftRows($dev['id']);
    $previousCft = getDeviationCftRows($prevDev['id']);
    $prevCftByNo = [];
    foreach ($previousCft as $row) {
        $prevCftByNo[$row['sl_no']] = $row;
    }
    foreach ($currentCft as $row) {
        $prev = $prevCftByNo[$row['sl_no']] ?? null;
        $result['cfts'][] = [
            'sl_no' => $row['sl_no'],
            'status' => $prev ? 'modified' : 'added',
            'prev' => $prev,
            'curr' => $row
        ];
    }
    foreach ($previousCft as $row) {
        if (!array_key_exists($row['sl_no'], array_column($currentCft, null, 'sl_no'))) {
            $result['cfts'][] = [
                'sl_no' => $row['sl_no'],
                'status' => 'removed',
                'prev' => $row,
                'curr' => null
            ];
        }
    }

    return $result;
}

// ── Backward compatibility function ──────────────────────────
function getRevisionChangeSummary(array $dev, ?array $prevDev): array {
    $comp = getRevisionComparison($dev, $prevDev);
    if (empty($comp['fields']) && empty($comp['materials']) && empty($comp['methods']) && empty($comp['cfts'])) {
        return ['No material or method changes detected compared to the prior revision.'];
    }
    return $comp;
}

// ── Get approval rows for a deviation ────────────────────────

function getApprovals(int $devId): array {
    return dbFetchAll(
        "SELECT aw.*, u.name AS approver_name, u.email AS approver_email
         FROM approval_workflow aw
         LEFT JOIN users u ON u.id = aw.approver_id
         WHERE aw.deviation_id = ?
         ORDER BY aw.seq",
        [$devId]
    );
}

// ── Advance approval to next step ────────────────────────────

function advanceApproval(int $devId): void {
    require_once __DIR__ . '/mailer.php';
    $dev  = getDeviation($devId);
    $rows = getApprovals($devId);

    foreach ($rows as $row) {
        if ($row['status'] === 'pending') {
            // Notify this approver
            if ($row['approver_email']) {
                $subject = "[Action Required] Deviation Approval: {$dev['drf_id']}";
                $body = approvalEmailBody($dev, $row);
                sendMail($row['approver_email'], $row['approver_name'] ?? '', $subject, $body);
                // Set notified_at
                dbUpdate('approval_workflow', ['notified_at' => date('Y-m-d H:i:s')], 'id=?', [$row['id']]);
            }
            dbUpdate('deviations', ['current_approval_seq' => $row['seq']], 'id=?', [$devId]);
            return;
        }
    }
    // All approved → set to pending_implementation
    dbUpdate('deviations', ['status' => 'pending_implementation', 'approved_at' => date('Y-m-d H:i:s'), 'current_approval_seq' => 0], 'id=?', [$devId]);
    logAction($devId, 'Fully Approved', 'All approvals completed.');

    // FIX 4a: Notify Initiator when fully approved
    if ($dev['created_by_email']) {
        $pdfUrl = BASE_URL . '/dv/pdf.php?id=' . $devId;
        $viewUrl = BASE_URL . '/dv/view.php?id=' . $devId;
        $subject = "[Approved] Deviation {$dev['drf_id']} – All Approvals Complete";
        $body = approvedNotifyEmail($dev, $pdfUrl, $viewUrl);
        sendMail($dev['created_by_email'], $dev['created_by_name'], $subject, $body);
    }
}

// ── Formatted process list ────────────────────────────────────

function formatProcessList(?string $csv): string {
    if (!$csv) return '—';
    return implode(', ', array_map(fn($p) => str_replace('_',' ',$p), explode(',', $csv)));
}

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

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

// ── Page flash messages ───────────────────────────────────────

function setFlash(string $type, string $msg): void {
    sessionStart();
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function getFlash(): ?array {
    sessionStart();
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function showFlash(): string {
    $f = getFlash();
    if (!$f) return '';
    return '<div class="alert alert-' . $f['type'] . ' alert-dismissible fade show" role="alert">
              ' . h($f['msg']) . '
              <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>';
}

// ── Email body templates ──────────────────────────────────────

function approvalEmailBody(array $dev, array $row): string {
    $url = BASE_URL . '/dv/view.php?id=' . $dev['id'];
    return "
    <div style='font-family:Arial,sans-serif;max-width:600px'>
      <div style='background:#1e3a5f;padding:12px 16px;border-radius:4px 4px 0 0;display:flex;align-items:center;gap:12px'>
        <div style='background:rgba(255,255,255,.15);border-radius:50%;padding:6px;width:44px;height:44px;text-align:center;line-height:32px'>
          <strong style='color:#00aacc;font-size:18px;font-family:Arial'>Z</strong>
        </div>
        <div>
          <div style='color:#fff;font-weight:700;font-size:14px'>" . COMPANY_NAME . "</div>
          <div style='color:rgba(255,255,255,.7);font-size:11px'>Deviation Control System</div>
        </div>
      </div>
      <div style='background:#f9f9f9;padding:24px;border:1px solid #ddd'>
        <p>Dear <strong>{$row['approver_name']}</strong>,</p>
        <p>You have a pending deviation approval: <strong>{$dev['drf_id']}</strong></p>
        <table style='width:100%;border-collapse:collapse;margin:16px 0'>
          <tr><td style='padding:6px;background:#eee;width:40%'><b>DRF ID</b></td><td style='padding:6px'>{$dev['drf_id']}</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Project</b></td><td style='padding:6px'>{$dev['project_id']}</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Customer</b></td><td style='padding:6px'>{$dev['customer_name']}</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Product</b></td><td style='padding:6px'>{$dev['product_name']}</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Your Role</b></td><td style='padding:6px'>{$row['approver_label']}</td></tr>
        </table>
        <p><a href='$url' style='background:#1e3a5f;color:#fff;padding:10px 20px;text-decoration:none;border-radius:4px'>Review &amp; Approve →</a></p>
      </div>
      <div style='padding:12px;font-size:12px;color:#888'>This is an automated notification from " . COMPANY_NAME . " Deviation System.</div>
    </div>";
}

function mpNotifyEmailBody(array $dev, string $drafterName): string {
    $url = BASE_URL . '/dv/fill.php?id=' . $dev['id'];
    return "
    <div style='font-family:Arial,sans-serif;max-width:600px'>
      <div style='background:#1e3a5f;padding:12px 16px;border-radius:4px 4px 0 0;display:flex;align-items:center;gap:12px'>
        <div style='background:rgba(255,255,255,.15);border-radius:50%;padding:6px;width:44px;height:44px;text-align:center;line-height:32px'>
          <strong style='color:#00aacc;font-size:18px;font-family:Arial'>Z</strong>
        </div>
        <div>
          <div style='color:#fff;font-weight:700;font-size:14px'>" . COMPANY_NAME . "</div>
          <div style='color:rgba(255,255,255,.7);font-size:11px'>Deviation Control System</div>
        </div>
      </div>
      <div style='background:#f9f9f9;padding:24px;border:1px solid #ddd'>
        <p>Dear <strong>{$drafterName}</strong>,</p>
        <p>A new deviation has been assigned to you for data entry:</p>
        <table style='width:100%;border-collapse:collapse;margin:16px 0'>
          <tr><td style='padding:6px;background:#eee;width:40%'><b>DRF ID</b></td><td style='padding:6px'>{$dev['drf_id']}</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Project</b></td><td style='padding:6px'>{$dev['project_id']}</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Customer</b></td><td style='padding:6px'>{$dev['customer_name']}</td></tr>
        </table>
        <p><a href='$url' style='background:#1e3a5f;color:#fff;padding:10px 20px;text-decoration:none;border-radius:4px'>Fill Deviation Details →</a></p>
      </div>
    </div>";
}

function approvedNotifyEmail(array $dev, string $pdfUrl, string $viewUrl): string {
    return "
    <div style='font-family:Arial,sans-serif;max-width:600px'>
      <div style='background:#155724;padding:16px;border-radius:4px 4px 0 0'>
        <h2 style='color:#fff;margin:0'>✅ Deviation Fully Approved</h2>
      </div>
      <div style='background:#f9f9f9;padding:24px;border:1px solid #ddd'>
        <p>Dear <strong>{$dev['created_by_name']}</strong>,</p>
        <p>Your deviation request <strong>{$dev['drf_id']}</strong> has been <strong>approved by all approvers</strong> and is ready for implementation.</p>
        <table style='width:100%;border-collapse:collapse;margin:16px 0'>
          <tr><td style='padding:6px;background:#eee;width:40%'><b>DRF ID</b></td><td style='padding:6px'>{$dev['drf_id']}</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Project ID</b></td><td style='padding:6px'>{$dev['project_id']}</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Customer</b></td><td style='padding:6px'>{$dev['customer_name']}</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Product</b></td><td style='padding:6px'>{$dev['product_name']}</td></tr>
        </table>
        <p>
          <a href='$viewUrl' style='background:#1e3a5f;color:#fff;padding:10px 18px;text-decoration:none;border-radius:4px;margin-right:8px'>View Deviation →</a>
          <a href='$pdfUrl'  style='background:#155724;color:#fff;padding:10px 18px;text-decoration:none;border-radius:4px'>Download PDF →</a>
        </p>
      </div>
      <div style='padding:12px;font-size:11px;color:#888'>" . COMPANY_NAME . " Deviation System</div>
    </div>";
}

function implementationCompleteEmail(array $dev, string $toName, string $implName, string $implDate, string $closure): string {
    $pdfUrl  = BASE_URL . '/dv/pdf.php?id=' . $dev['id'];
    $viewUrl = BASE_URL . '/dv/view.php?id=' . $dev['id'];
    return "
    <div style='font-family:Arial,sans-serif;max-width:600px'>
      <div style='background:#0d3349;padding:16px;border-radius:4px 4px 0 0'>
        <h2 style='color:#fff;margin:0'>🔒 Deviation Implemented &amp; Closed</h2>
      </div>
      <div style='background:#f9f9f9;padding:24px;border:1px solid #ddd'>
        <p>Dear <strong>$toName</strong>,</p>
        <p>Deviation <strong>{$dev['drf_id']}</strong> has been implemented and <strong>closed</strong>.</p>
        <table style='width:100%;border-collapse:collapse;margin:16px 0'>
          <tr><td style='padding:6px;background:#eee;width:40%'><b>DRF ID</b></td><td style='padding:6px'>{$dev['drf_id']}</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Project ID</b></td><td style='padding:6px'>{$dev['project_id']}</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Customer</b></td><td style='padding:6px'>{$dev['customer_name']}</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Implemented By</b></td><td style='padding:6px'>$implName</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Date</b></td><td style='padding:6px'>$implDate</td></tr>
          <tr><td style='padding:6px;background:#eee'><b>Closure Status</b></td><td style='padding:6px'>$closure</td></tr>
        </table>
        <p>
          <a href='$viewUrl' style='background:#1e3a5f;color:#fff;padding:10px 18px;text-decoration:none;border-radius:4px;margin-right:8px'>View Deviation →</a>
          <a href='$pdfUrl'  style='background:#155724;color:#fff;padding:10px 18px;text-decoration:none;border-radius:4px'>Download PDF →</a>
        </p>
      </div>
      <div style='padding:12px;font-size:11px;color:#888'>" . COMPANY_NAME . " Deviation System</div>
    </div>";
}

function clarificationEmailBody(array $dev, string $approverName, string $clarification): string {
    $url = BASE_URL . '/dv/view.php?id=' . $dev['id'];
    return "
    <div style='font-family:Arial,sans-serif;max-width:600px'>
      <div style='background:#1e3a5f;padding:16px;border-radius:4px 4px 0 0'>
        <h2 style='color:#fff;margin:0'>" . COMPANY_NAME . " – Clarification Submitted</h2>
      </div>
      <div style='background:#f9f9f9;padding:24px;border:1px solid #ddd'>
        <p>Dear <strong>{$approverName}</strong>,</p>
        <p>The MP team has submitted a clarification for deviation <strong>{$dev['drf_id']}</strong>.</p>
        <div style='background:#fff3cd;border:1px solid #ffc107;padding:12px;border-radius:4px;margin:12px 0'>
          <strong>Clarification:</strong><br>" . nl2br(htmlspecialchars($clarification)) . "
        </div>
        <p><a href='$url' style='background:#1e3a5f;color:#fff;padding:10px 20px;text-decoration:none;border-radius:4px'>Review Again →</a></p>
      </div>
    </div>";
}

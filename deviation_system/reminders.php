<?php
// reminders.php - Cron job for TAT reminders
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/functions.php';

// Get pending approvals that need reminders
$pendingApprovals = dbFetchAll("
    SELECT aw.*, d.drf_id, d.created_by_name, d.created_by_email, d.drafter_name, d.drafter_email,
           TIMESTAMPDIFF(HOUR, aw.notified_at, NOW()) as hours_since_notified
    FROM approval_workflow aw
    JOIN deviations d ON d.id = aw.deviation_id
    WHERE aw.status = 'pending' AND d.status = 'in_approval' AND aw.notified_at IS NOT NULL
");

foreach ($pendingApprovals as $ap) {
    $hours = $ap['hours_since_notified'];

    if ($hours >= 6 && empty($ap['reminder2_at'])) {
        // Urgent reminder: red highlight, to approver, initiator, drafter
        sendReminder($ap, 'urgent');
        dbUpdate('approval_workflow', ['reminder2_at' => date('Y-m-d H:i:s')], 'id=?', [$ap['id']]);
    } elseif ($hours >= 4 && empty($ap['reminder1_at'])) {
        // Gentle reminder: yellow highlight, to approver only
        sendReminder($ap, 'gentle');
        dbUpdate('approval_workflow', ['reminder1_at' => date('Y-m-d H:i:s')], 'id=?', [$ap['id']]);
    }
}

function sendReminder($ap, $type) {
    $dev = getDeviation($ap['deviation_id']);
    $subject = "[{$type === 'urgent' ? 'URGENT' : 'Reminder'}] Deviation Approval Pending: {$dev['drf_id']}";
    $body = reminderEmailBody($dev, $ap, $type);

    // Send to approver
    if ($ap['approver_email']) {
        sendMail($ap['approver_email'], $ap['approver_name'], $subject, $body);
    }

    if ($type === 'urgent') {
        // Also send to initiator and drafter
        if ($dev['created_by_email']) {
            sendMail($dev['created_by_email'], $dev['created_by_name'], $subject, $body);
        }
        if ($dev['drafter_email']) {
            sendMail($dev['drafter_email'], $dev['drafter_name'], $subject, $body);
        }
    }
}

function reminderEmailBody($dev, $ap, $type) {
    $highlightColor = $type === 'urgent' ? '#dc3545' : '#ffc107'; // red or yellow
    $highlightText = $type === 'urgent' ? 'URGENT' : 'Reminder';
    $viewUrl = BASE_URL . '/dv/view.php?id=' . $dev['id'];

    return "<div style='font-family:Arial,sans-serif;max-width:600px'>
             <div style='background:{$highlightColor};padding:16px;border-radius:4px 4px 0 0'>
             <h2 style='color:#fff;margin:0'>{$highlightText} - Deviation Approval Pending</h2></div>
             <div style='padding:24px;border:1px solid #ddd'>
             <p>Dear {$ap['approver_name']},</p>
             <p>The deviation <strong>{$dev['drf_id']}</strong> is still pending your approval.</p>
             <p><strong>Deviation Details:</strong></p>
             <ul>
               <li>Project: {$dev['project_id']}</li>
               <li>Product: {$dev['product_name']}</li>
               <li>Category: {$dev['deviation_category']}</li>
             </ul>
             <p>Please review and take action as soon as possible.</p>
             <a href='{$viewUrl}' style='background:#007bff;color:#fff;padding:10px 20px;text-decoration:none;border-radius:4px'>Review Deviation →</a>
             </div>
             </div>";
}
?>
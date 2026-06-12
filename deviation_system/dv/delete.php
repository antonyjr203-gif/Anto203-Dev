<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireType(['admin']);

$base = BASE_URL;
$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    setFlash('danger', 'Deviation not found.');
    header("Location: {$base}/dv/list.php");
    exit;
}

$dev = getDeviation($id);
if (!$dev) {
    setFlash('danger', 'Deviation not found.');
    header("Location: {$base}/dv/list.php");
    exit;
}

// Remove uploaded files if present
foreach (['mail_evidence', 'bom_excel', 'eml_file'] as $field) {
    $path = $dev[$field] ?? '';
    if ($path) {
        $localPath = __DIR__ . '/../' . ltrim($path, '/');
        if (file_exists($localPath) && is_file($localPath)) {
            @unlink($localPath);
        }
    }
}

// Remove related records
$tables = [
    'approval_workflow',
    'deviation_materials',
    'deviation_method_rows',
    'deviation_cft',
    'deviation_implementation',
    'deviation_logs',
];
foreach ($tables as $table) {
    dbQuery("DELETE FROM `$table` WHERE deviation_id = ?", [$id]);
}

dbQuery("DELETE FROM `deviations` WHERE id = ?", [$id]);

setFlash('success', "Deviation {$dev['drf_id']} and related records deleted successfully.");
header("Location: {$base}/dv/list.php");
exit;

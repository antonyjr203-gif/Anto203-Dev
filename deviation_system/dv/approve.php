<?php
// Temporary redirect for legacy approval email links.
$devId = $_GET['id'] ?? null;
if ($devId && is_numeric($devId)) {
    header('Location: view.php?id=' . urlencode($devId));
    exit;
}
http_response_code(404);
echo 'Not Found';

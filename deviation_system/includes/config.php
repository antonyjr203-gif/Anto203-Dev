<?php
// ============================================================
//  ZT DEVIATION SYSTEM — Configuration
// ============================================================

define('APP_NAME',      'Zettaone Deviation System');
define('COMPANY_NAME',  'Zettaone Technologies');
define('COMPANY_LOGO',  'assets/logo.png');   // PNG logo path (relative to deviation_system/)

// ── Auto-detect server IP so email links work on LAN ─────────
// This uses the machine's actual IP instead of "localhost"
// so teammates on the same network can open links from emails.
if (!defined('BASE_URL')) {
    $serverIp = $_SERVER['SERVER_ADDR'] ?? '127.0.0.1';
    // If running on CLI or addr is 0.0.0.0, fallback to hostname
    if ($serverIp === '0.0.0.0' || $serverIp === '::1') {
        $serverIp = gethostbyname(gethostname());
    }
    $port      = $_SERVER['SERVER_PORT'] ?? 80;
    $portStr   = ($port == 80 || $port == 443) ? '' : ':' . $port;
    $folder    = 'deviation_system'; // ← change if your htdocs folder name differs
    define('BASE_URL', 'http://' . $serverIp . $portStr . '/' . $folder);
}

// ── Database ──────────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'deviation_workflow');

// ── Email / SMTP ──────────────────────────────────────────────
define('MAIL_ENABLED',   false);
define('MAIL_DRIVER',    'smtp');
define('SMTP_HOST',      'smtp-mail.outlook.com');
define('SMTP_PORT',      587);
define('SMTP_SECURE',    'tls');
define('SMTP_AUTH',      true);
define('SMTP_USER',      'Deviation@zettaone.com');
define('SMTP_PASS',      '7Y4eHu79kR');
define('MAIL_FROM',      'Deviation@zettaone.com');
define('MAIL_FROM_NAME', 'ZT Deviation System');

// ── File Uploads ──────────────────────────────────────────────
define('UPLOAD_DIR',  __DIR__ . '/../assets/uploads/');  // server path
define('UPLOAD_URL',  BASE_URL . '/assets/uploads/');    // web URL

// ── DRF ID Numbering ──────────────────────────────────────────
define('DRF_EXT_PREFIX', 'ZT-DRF-EXT-');
define('DRF_INT_PREFIX', 'ZT-DRF-INT-');

// ── Session ───────────────────────────────────────────────────
define('SESSION_TIMEOUT', 7200);

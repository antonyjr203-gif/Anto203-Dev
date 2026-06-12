<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

function sessionStart(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name('ZT_DEV_SYS');
        session_start();
    }
    // Timeout check
    if (!empty($_SESSION['last_activity'])) {
        if (time() - $_SESSION['last_activity'] > SESSION_TIMEOUT) {
            session_unset(); session_destroy(); session_start();
            header('Location: ' . BASE_URL . '/index.php?timeout=1');
            exit;
        }
    }
    $_SESSION['last_activity'] = time();
}

function isLoggedIn(): bool {
    sessionStart();
    return !empty($_SESSION['user_id']);
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . '/index.php');
        exit;
    }
}

function requireAdmin(): void {
    requireLogin();
    if (authUser()['role'] !== 'admin') {
        header('Location: ' . BASE_URL . '/dashboard.php');
        exit;
    }
}

function requireType(array $types): void {
    requireLogin();
    $u = authUser();
    if ($u['role'] === 'admin') return;  // admin bypasses all type checks
    if (!in_array($u['user_type'], $types)) {
        header('Location: ' . BASE_URL . '/dashboard.php?err=unauthorized');
        exit;
    }
}

function authUser(): array {
    sessionStart();
    static $cache = null;
    if ($cache === null && !empty($_SESSION['user_id'])) {
        $cache = dbFetch('SELECT * FROM users WHERE id=?', [$_SESSION['user_id']]);
    }
    return $cache ?? [];
}

function login(string $identifier, string $password): bool {
    $identifier = trim($identifier);
    // Allow login by email OR by name (for ADMIN username login)
    $u = dbFetch(
        'SELECT * FROM users WHERE (email = ? OR name = ?) AND active = 1',
        [$identifier, $identifier]
    );
    if ($u && password_verify($password, $u['password'])) {
        sessionStart();
        session_regenerate_id(true);
        $_SESSION['user_id'] = $u['id'];
        $_SESSION['last_activity'] = time();
        return true;
    }
    return false;
}

function logout(): void {
    sessionStart();
    session_unset(); session_destroy();
}

function currentUserId(): int {
    return (int)($_SESSION['user_id'] ?? 0);
}

function isAdmin(): bool {
    return authUser()['role'] === 'admin';
}

function userType(): string {
    return authUser()['user_type'] ?? '';
}

<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/logger.php';

startSecureSession();
requirePostMethod();
verifyCsrfToken();

$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($userId > 0) {
    try { logUserEvent(getDBConnection(), $userId, 'security', 'Signed Out', 'User signed out'); }
    catch (Throwable $e) { error_log('Could not write logout log.'); }
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}
session_destroy();

jsonResponse(true, 'Logged out successfully.', ['redirect' => 'index.php']);

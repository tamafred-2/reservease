<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/response.php';

requireGetMethod();
$authUser = requireAuth();

$pdo = getDBConnection();
ensureUserSettingsSchema($pdo);

$securityLogs = [];
$activityLogs = [];

try {
    $secStmt = $pdo->prepare(
        'SELECT id, category, action, details, ip_address, created_at
         FROM user_logs
         WHERE user_id = :user_id AND category = \'security\'
         ORDER BY id DESC
         LIMIT 15'
    );
    $secStmt->execute([':user_id' => $authUser['user_id']]);
    $securityLogs = $secStmt->fetchAll();

    $actStmt = $pdo->prepare(
        'SELECT id, category, action, details, ip_address, created_at
         FROM user_logs
         WHERE user_id = :user_id AND category = \'activity\'
         ORDER BY id DESC
         LIMIT 20'
    );
    $actStmt->execute([':user_id' => $authUser['user_id']]);
    $activityLogs = $actStmt->fetchAll();
} catch (Throwable $e) {
    error_log('Could not query user_logs: ' . $e->getMessage());
}

jsonResponse(true, 'Logs loaded.', [
    'security_logs' => $securityLogs,
    'activity_logs' => $activityLogs,
]);

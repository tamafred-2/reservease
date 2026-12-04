<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/response.php';

requireGetMethod();
$authUser = requireAuth();
closeSecureSession();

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

    $declinedStmt = $pdo->prepare(
        'SELECT r.id, r.purpose, r.rejection_reason, r.reviewed_at, reviewer.full_name AS reviewed_by_name
         FROM reservations r
         LEFT JOIN users reviewer ON reviewer.id = r.reviewed_by
         WHERE r.user_id = :user_id AND r.status = \'declined\' AND r.rejection_reason IS NOT NULL
         ORDER BY r.reviewed_at DESC, r.id DESC
         LIMIT 20'
    );
    $declinedStmt->execute([':user_id' => $authUser['user_id']]);
    foreach ($declinedStmt->fetchAll() as $declined) {
        $activityLogs[] = [
            'id' => 'reservation-declined-' . $declined['id'],
            'category' => 'activity',
            'action' => 'Reservation Declined',
            'details' => 'Reservation #' . $declined['id'] . ': ' . $declined['purpose'],
            'ip_address' => null,
            'created_at' => $declined['reviewed_at'],
            'rejection_reason' => $declined['rejection_reason'],
            'reviewed_by_name' => $declined['reviewed_by_name'],
        ];
    }
    usort($activityLogs, static fn (array $left, array $right): int => strcmp((string) $right['created_at'], (string) $left['created_at']));
    $activityLogs = array_slice($activityLogs, 0, 20);
} catch (Throwable $e) {
    error_log('Could not query user_logs: ' . $e->getMessage());
}

$formatLogAddresses = static function (array $logs): array {
    foreach ($logs as &$logEntry) {
        $formattedAddress = formatActivityAddress(isset($logEntry['ip_address']) ? (string) $logEntry['ip_address'] : null);
        $logEntry['ip_address'] = $formattedAddress['address'];
        if ($formattedAddress['note'] !== null) {
            $logEntry['address_note'] = $formattedAddress['note'];
        }
    }
    unset($logEntry);
    return $logs;
};
$securityLogs = $formatLogAddresses($securityLogs);
$activityLogs = $formatLogAddresses($activityLogs);

jsonResponse(true, 'Logs loaded.', [
    'security_logs' => $securityLogs,
    'activity_logs' => $activityLogs,
    'is_vercel_deployment' => isVercelDeployment(),
]);

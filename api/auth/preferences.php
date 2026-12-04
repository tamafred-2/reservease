<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/response.php';

$user = requireAuth();
$pdo = getDBConnection();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    closeSecureSession();
    $stmt = $pdo->prepare('SELECT time_format, table_density FROM user_preferences WHERE user_id = :user_id');
    $stmt->execute([':user_id' => $user['user_id']]);
    $prefs = $stmt->fetch() ?: ['time_format' => '12h', 'table_density' => 'comfortable'];
    jsonResponse(true, 'Preferences loaded.', $prefs);
}

requirePostMethod();
verifyCsrfToken();
$input = getJsonInput();
$timeFormat = (string) ($input['time_format'] ?? '');
$density = (string) ($input['table_density'] ?? '');
if (!in_array($timeFormat, ['12h', '24h'], true) || !in_array($density, ['comfortable', 'compact'], true)) {
    jsonResponse(false, 'Invalid preference value.', null, 422);
}
$stmt = $pdo->prepare('INSERT INTO user_preferences (user_id, time_format, table_density) VALUES (:user_id, :time_format, :density) ON DUPLICATE KEY UPDATE time_format = VALUES(time_format), table_density = VALUES(table_density)');
$stmt->execute([':user_id' => $user['user_id'], ':time_format' => $timeFormat, ':density' => $density]);
jsonResponse(true, 'Preferences saved.', ['time_format' => $timeFormat, 'table_density' => $density]);

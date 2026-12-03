<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/response.php';

requirePostMethod();
$authUser = requireAuth();
verifyCsrfToken();

$input           = getJsonInput();
$currentPassword = (string) ($input['current_password'] ?? '');
$newPassword     = (string) ($input['new_password'] ?? '');
$confirmPassword = (string) ($input['confirm_password'] ?? '');

if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
    jsonResponse(false, 'All password fields are required.', null, 422);
}

if (strlen($newPassword) < 8) {
    jsonResponse(false, 'New password must be at least 8 characters.', null, 422);
}

if ($newPassword !== $confirmPassword) {
    jsonResponse(false, 'New password and confirmation do not match.', null, 422);
}

if ($currentPassword === $newPassword) {
    jsonResponse(false, 'New password must be different from your current password.', null, 422);
}

$pdo = getDBConnection();

$stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $authUser['user_id']]);
$user = $stmt->fetch();

if (!$user || !password_verify($currentPassword, $user['password_hash'])) {
    jsonResponse(false, 'Current password is incorrect.', null, 401);
}

$newHash = password_hash($newPassword, PASSWORD_DEFAULT);
$updateStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
$updateStmt->execute([
    ':hash' => $newHash,
    ':id'   => $authUser['user_id'],
]);

logUserEvent($pdo, $authUser['user_id'], 'security', 'Password Changed', 'Account password updated');

jsonResponse(true, 'Password updated successfully.');

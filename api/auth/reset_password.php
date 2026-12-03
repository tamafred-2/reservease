<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/logger.php';

requirePostMethod();
verifyCsrfToken();
$input = getJsonInput();
$token = trim((string) ($input['token'] ?? ''));
$password = (string) ($input['password'] ?? '');
$confirm = (string) ($input['confirm_password'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $token) || strlen($password) < 8 || $password !== $confirm) {
    jsonResponse(false, 'Use a valid reset link and matching password of at least 8 characters.', null, 422);
}
$pdo = getDBConnection();
$pdo->beginTransaction();
$stmt = $pdo->prepare('SELECT id, user_id FROM password_reset_tokens WHERE token_hash = :hash AND used_at IS NULL AND expires_at > NOW() LIMIT 1 FOR UPDATE');
$stmt->execute([':hash' => hash('sha256', $token)]);
$record = $stmt->fetch();
if (!$record) { $pdo->rollBack(); jsonResponse(false, 'This password reset link is invalid or expired.', null, 400); }
$update = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id AND is_active = 1');
$update->execute([':hash' => password_hash($password, PASSWORD_DEFAULT), ':id' => $record['user_id']]);
if (!$update->rowCount()) { $pdo->rollBack(); jsonResponse(false, 'Account is unavailable.', null, 400); }
$pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = :user_id')->execute([':user_id' => $record['user_id']]);
$log = $pdo->prepare('INSERT INTO user_logs (user_id, category, action, details, ip_address) VALUES (:user_id, \'security\', \'Password Reset\', \'Password reset via one-time email link\', :ip)');
$log->execute([':user_id' => $record['user_id'], ':ip' => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
$pdo->commit();
jsonResponse(true, 'Password reset. You can now sign in with your new password.');

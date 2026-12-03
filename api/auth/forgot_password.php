<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/mailer.php';
require_once __DIR__ . '/../../includes/response.php';

requirePostMethod();
verifyCsrfToken();
$email = trim((string) (getJsonInput()['email'] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) jsonResponse(false, 'Enter a valid email address.', null, 422);
$pdo = getDBConnection();
$pdo->exec("DELETE FROM password_reset_tokens WHERE expires_at < NOW() OR (used_at IS NOT NULL AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY))");
$stmt = $pdo->prepare('SELECT id, full_name, email FROM users WHERE email = :email AND is_active = 1 LIMIT 1');
$stmt->execute([':email' => $email]);
$user = $stmt->fetch();
if ($user) {
    $recent = $pdo->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id = :user_id AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    $recent->execute([':user_id' => $user['id']]);
    if ((int) $recent->fetchColumn() < 3) {
        $token = bin2hex(random_bytes(32));
        $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL')->execute([':user_id' => $user['id']]);
        $insert = $pdo->prepare('INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (:user_id, :token_hash, DATE_ADD(NOW(), INTERVAL 1 HOUR))');
        $insert->execute([':user_id' => $user['id'], ':token_hash' => hash('sha256', $token)]);
        if (!sendAccountLink($user['email'], $user['full_name'], $token, 'Reset your ReservEase password')) {
            error_log('Password reset email could not be delivered. Check PHP mail configuration.');
        }
    }
}
jsonResponse(true, 'If the email belongs to an active account, a password reset link will be sent.');

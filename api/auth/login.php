<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/response.php';

startSecureSession();
requirePostMethod();
verifyCsrfToken();

$input = getJsonInput();
$identifier = trim((string) ($input['identifier'] ?? $input['email'] ?? ''));
$password   = (string) ($input['password'] ?? '');

if ($identifier === '' || $password === '') {
    jsonResponse(false, 'Please enter your email or school ID and password.', null, 422);
}

$pdo = getDBConnection();
ensureUserSettingsSchema($pdo);
$identifierHash = hash('sha256', mb_strtolower($identifier));
$ipAddress = mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
$pdo->exec('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
$attemptCount = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE identifier_hash = :identifier_hash AND ip_address = :ip AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
$attemptCount->execute([':identifier_hash' => $identifierHash, ':ip' => $ipAddress]);
if ((int) $attemptCount->fetchColumn() >= 5) {
    jsonResponse(false, 'Too many sign-in attempts. Try again in 15 minutes.', null, 429);
}
$stmt = $pdo->prepare(
    'SELECT id, school_id, username, first_name, middle_name, last_name, full_name, email, password_hash, role, department, is_active, avatar_mime
     FROM users
     WHERE (email = :email OR school_id = :school_id OR username = :username)
     LIMIT 1'
);
$stmt->execute([
    ':email'     => $identifier,
    ':school_id' => $identifier,
    ':username'  => $identifier,
]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password_hash'])) {
    $attempt = $pdo->prepare('INSERT INTO login_attempts (identifier_hash, ip_address) VALUES (:identifier_hash, :ip)');
    $attempt->execute([':identifier_hash' => $identifierHash, ':ip' => $ipAddress]);
    if ($user) logUserEvent($pdo, (int) $user['id'], 'security', 'Failed Sign In', 'Invalid password');
    jsonResponse(false, 'Invalid credentials. Please check your email/ID and password.', null, 401);
}

if ((int) $user['is_active'] !== 1) {
    $attempt = $pdo->prepare('INSERT INTO login_attempts (identifier_hash, ip_address) VALUES (:identifier_hash, :ip)');
    $attempt->execute([':identifier_hash' => $identifierHash, ':ip' => $ipAddress]);
    jsonResponse(false, 'Your account is inactive. Please contact the administrator.', null, 403);
}

$clearAttempts = $pdo->prepare('DELETE FROM login_attempts WHERE identifier_hash = :identifier_hash AND ip_address = :ip');
$clearAttempts->execute([':identifier_hash' => $identifierHash, ':ip' => $ipAddress]);

session_regenerate_id(true);
$_SESSION['user_id']     = (int) $user['id'];
$_SESSION['school_id']   = $user['school_id'];
$_SESSION['username']    = $user['username'] ?? '';
$_SESSION['first_name']  = $user['first_name'] ?? '';
$_SESSION['middle_name'] = $user['middle_name'] ?? '';
$_SESSION['last_name']   = $user['last_name'] ?? '';
$_SESSION['full_name']   = $user['full_name'];
$_SESSION['email']       = $user['email'];
$_SESSION['role']        = $user['role'];
$_SESSION['department']  = $user['department'];
$_SESSION['avatar_available'] = !empty($user['avatar_mime']);
$_SESSION['avatar_version'] = time();
$_SESSION['authenticated_at'] = time();

// Rotate CSRF token on login
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

logUserEvent($pdo, (int) $user['id'], 'security', 'Signed In', 'Successful login');

$redirect = $user['role'] === 'admin' ? 'admin.php' : 'dashboard.php';

jsonResponse(true, 'Login successful.', [
    'user' => [
        'id'         => (int) $user['id'],
        'school_id'  => $user['school_id'],
        'full_name'  => $user['full_name'],
        'email'      => $user['email'],
        'role'       => $user['role'],
        'department' => $user['department'],
    ],
    'csrf_token' => $_SESSION['csrf_token'],
    'redirect'   => $redirect,
]);

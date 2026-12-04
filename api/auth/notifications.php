<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/response.php';

$authUser = requireAuth();
$pdo = getDBConnection();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    closeSecureSession();
    $stmt = $pdo->prepare(
        'SELECT id, title, message, link, read_at, created_at FROM notifications
         WHERE user_id = :user_id ORDER BY id DESC LIMIT 20'
    );
    $stmt->execute([':user_id' => $authUser['user_id']]);
    $items = $stmt->fetchAll();
    $count = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND read_at IS NULL');
    $count->execute([':user_id' => $authUser['user_id']]);
    jsonResponse(true, 'Notifications loaded.', ['items' => $items, 'unread_count' => (int) $count->fetchColumn()]);
}

requirePostMethod();
verifyCsrfToken();
$input = getJsonInput();
$id = (int) ($input['id'] ?? 0);
if ($id > 0) {
    $stmt = $pdo->prepare('UPDATE notifications SET read_at = COALESCE(read_at, NOW()) WHERE id = :id AND user_id = :user_id');
    $stmt->execute([':id' => $id, ':user_id' => $authUser['user_id']]);
} else {
    $stmt = $pdo->prepare('UPDATE notifications SET read_at = COALESCE(read_at, NOW()) WHERE user_id = :user_id');
    $stmt->execute([':user_id' => $authUser['user_id']]);
}
jsonResponse(true, 'Notifications marked as read.');

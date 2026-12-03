<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/response.php';

requireGetMethod();
$user = requireAuth();
$stmt = getDBConnection()->prepare('SELECT avatar_mime, avatar_data FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $user['user_id']]);
$avatar = $stmt->fetch();
if (!$avatar || !$avatar['avatar_data'] || !in_array($avatar['avatar_mime'], ['image/jpeg', 'image/png'], true)) {
    jsonResponse(false, 'No profile picture has been uploaded.', null, 404);
}

header('Content-Type: ' . $avatar['avatar_mime']);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-cache, must-revalidate');
header('Content-Length: ' . strlen($avatar['avatar_data']));
echo $avatar['avatar_data'];
exit;

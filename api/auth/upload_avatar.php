<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/response.php';

requirePostMethod();
$user = requireAuth();
verifyCsrfToken();
$file = $_FILES['profile_picture'] ?? null;
if (!$file && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > (5 * 1024 * 1024 + 262144)) {
    jsonResponse(false, 'Profile image must be 5 MB or smaller. Check the server upload limit if this continues.', null, 413);
}
if (!$file || !isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
    $status = $file && ($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? 413 : 422;
    jsonResponse(false, $status === 413 ? 'Image exceeds the server upload limit.' : 'Choose a JPG or PNG image to upload.', null, $status);
}

$maxBytes = 5 * 1024 * 1024;
if ((int) $file['size'] > $maxBytes) jsonResponse(false, 'Profile image must be 5 MB or smaller.', null, 413);
$tmpPath = (string) $file['tmp_name'];
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($tmpPath);
if (!in_array($mime, ['image/jpeg', 'image/png'], true)) jsonResponse(false, 'Only JPG and PNG images are allowed.', null, 422);
$imageInfo = @getimagesize($tmpPath);
if (!$imageInfo || ($imageInfo['mime'] ?? '') !== $mime || $imageInfo[0] < 1 || $imageInfo[1] < 1 || $imageInfo[0] > 10000 || $imageInfo[1] > 10000 || $imageInfo[0] * $imageInfo[1] > 25000000) {
    jsonResponse(false, 'The selected file is not a valid JPG or PNG image.', null, 422);
}
$imageData = file_get_contents($tmpPath);
if ($imageData === false || strlen($imageData) > $maxBytes) jsonResponse(false, 'Could not read the image. Please try another file.', null, 422);

$pdo = getDBConnection();
$stmt = $pdo->prepare('UPDATE users SET avatar_mime = :mime, avatar_data = :image WHERE id = :id');
$stmt->bindValue(':mime', $mime, PDO::PARAM_STR);
$stmt->bindValue(':image', $imageData, PDO::PARAM_LOB);
$stmt->bindValue(':id', $user['user_id'], PDO::PARAM_INT);
$stmt->execute();
$_SESSION['avatar_available'] = true;
$_SESSION['avatar_version'] = time();
logUserEvent($pdo, $user['user_id'], 'activity', 'Updated Profile Picture', 'Uploaded a profile image');
jsonResponse(true, 'Profile picture updated.', ['mime_type' => $mime]);

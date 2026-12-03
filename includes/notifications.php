<?php
declare(strict_types=1);

function createNotification(PDO $pdo, int $userId, string $title, string $message, ?string $link = null): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, title, message, link) VALUES (:user_id, :title, :message, :link)'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':title' => mb_substr($title, 0, 120),
        ':message' => mb_substr($message, 0, 500),
        ':link' => $link,
    ]);
}

function notifyAdmins(PDO $pdo, string $title, string $message, ?string $link = null): void
{
    $ids = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        createNotification($pdo, (int) $id, $title, $message, $link);
    }
}

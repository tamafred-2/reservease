<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/notifications.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/response.php';

requirePostMethod();
$admin = requireAuth('admin');
verifyCsrfToken();
$id = (int) (getJsonInput()['reservation_id'] ?? 0);
if ($id <= 0) jsonResponse(false, 'A valid reservation is required.', null, 422);
$pdo = getDBConnection();
$pdo->beginTransaction();
$stmt = $pdo->prepare('SELECT id, user_id, status, reservation_date, end_time FROM reservations WHERE id = :id LIMIT 1 FOR UPDATE');
$stmt->execute([':id' => $id]);
$reservation = $stmt->fetch();
if (!$reservation) { $pdo->rollBack(); jsonResponse(false, 'Reservation not found.', null, 404); }
if ($reservation['status'] !== 'approved') { $pdo->rollBack(); jsonResponse(false, 'Only approved reservations can be completed.', null, 409); }
if ($reservation['reservation_date'] > date('Y-m-d') || ($reservation['reservation_date'] === date('Y-m-d') && $reservation['end_time'] > date('H:i:s'))) {
    $pdo->rollBack(); jsonResponse(false, 'A reservation can be completed after its scheduled end time.', null, 422);
}
$update = $pdo->prepare("UPDATE reservations SET status = 'completed' WHERE id = :id");
$update->execute([':id' => $id]);
$pdo->commit();
logUserEvent($pdo, $admin['user_id'], 'activity', 'Completed Reservation', "Reservation #{$id}");
createNotification($pdo, (int) $reservation['user_id'], 'Reservation completed', 'Your facility reservation has been marked complete.', 'dashboard.php');
jsonResponse(true, 'Reservation marked complete.');

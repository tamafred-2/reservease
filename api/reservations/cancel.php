<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/notifications.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/response.php';

requirePostMethod();
$user = requireAuth();
verifyCsrfToken();
$input = getJsonInput();
$id = (int) ($input['reservation_id'] ?? 0);
if ($id <= 0) jsonResponse(false, 'A valid reservation is required.', null, 422);
$pdo = getDBConnection();
$pdo->beginTransaction();
$stmt = $pdo->prepare('SELECT r.id, r.status, r.reservation_date, r.start_time, f.name AS facility_name FROM reservations r JOIN facilities f ON f.id = r.facility_id WHERE r.id = :id AND r.user_id = :user_id LIMIT 1 FOR UPDATE');
$stmt->execute([':id' => $id, ':user_id' => $user['user_id']]);
$reservation = $stmt->fetch();
if (!$reservation) { $pdo->rollBack(); jsonResponse(false, 'Reservation not found.', null, 404); }
if (!in_array($reservation['status'], ['pending', 'approved'], true)) { $pdo->rollBack(); jsonResponse(false, 'This reservation can no longer be cancelled.', null, 409); }
if ($reservation['status'] === 'approved' && ($reservation['reservation_date'] < date('Y-m-d') || ($reservation['reservation_date'] === date('Y-m-d') && $reservation['start_time'] <= date('H:i:s')))) {
    $pdo->rollBack(); jsonResponse(false, 'A reservation that has already started cannot be cancelled.', null, 409);
}
$update = $pdo->prepare("UPDATE reservations SET status = 'cancelled', cancelled_at = NOW() WHERE id = :id AND user_id = :user_id");
$update->execute([':id' => $id, ':user_id' => $user['user_id']]);
$pdo->commit();
logUserEvent($pdo, $user['user_id'], 'activity', 'Cancelled Reservation', "Reservation #{$id}");
notifyAdmins($pdo, 'Reservation cancelled', "{$user['full_name']} cancelled a reservation for {$reservation['facility_name']}.", 'admin.php');
jsonResponse(true, 'Reservation cancelled.');

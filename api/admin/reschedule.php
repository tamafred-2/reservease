<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/conflict.php';
require_once __DIR__ . '/../../includes/notifications.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/response.php';

requirePostMethod();
$admin = requireAuth('admin');
verifyCsrfToken();
$input = getJsonInput();
$id = (int) ($input['reservation_id'] ?? 0);
$facilityId = (int) ($input['facility_id'] ?? 0);
$date = trim((string) ($input['reservation_date'] ?? ''));
$start = normalizeTimeString((string) ($input['start_time'] ?? ''));
$end = normalizeTimeString((string) ($input['end_time'] ?? ''));
if ($id <= 0 || $facilityId <= 0 || !isValidDateString($date) || $start === null || $end === null || $start >= $end) {
    jsonResponse(false, 'Enter a valid reservation, facility, date, and time window.', null, 422);
}
$today = (new DateTimeImmutable('today'))->format('Y-m-d');
if ($date < $today || ($date === $today && $start <= date('H:i:s'))) jsonResponse(false, 'The new reservation time must be in the future.', null, 422);

$pdo = getDBConnection();
try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare('SELECT id, user_id, status, attendees_count, purpose, reservation_date, start_time FROM reservations WHERE id = :id LIMIT 1 FOR UPDATE');
    $lock->execute([':id' => $id]);
    $reservation = $lock->fetch();
    if (!$reservation) { $pdo->rollBack(); jsonResponse(false, 'Reservation not found.', null, 404); }
    if ($reservation['status'] !== 'approved') { $pdo->rollBack(); jsonResponse(false, 'Only approved reservations can be rescheduled.', null, 409); }
    if ($reservation['reservation_date'] < $today || ($reservation['reservation_date'] === $today && $reservation['start_time'] <= date('H:i:s'))) { $pdo->rollBack(); jsonResponse(false, 'A reservation that has already started cannot be rescheduled.', null, 409); }
    $facilityStmt = $pdo->prepare('SELECT id, name, capacity FROM facilities WHERE id = :id AND is_active = 1 LIMIT 1 FOR UPDATE');
    $facilityStmt->execute([':id' => $facilityId]);
    $facility = $facilityStmt->fetch();
    if (!$facility) { $pdo->rollBack(); jsonResponse(false, 'Selected facility is inactive or unavailable.', null, 404); }
    if ((int) $reservation['attendees_count'] > (int) $facility['capacity']) { $pdo->rollBack(); jsonResponse(false, 'The new facility capacity is below the attendee count.', null, 422); }
    $scheduleViolation = findScheduleViolation($pdo, $facilityId, $date, $start, $end);
    if ($scheduleViolation !== null) { $pdo->rollBack(); jsonResponse(false, $scheduleViolation, null, 422); }
    $conflict = findApprovedConflict($pdo, $facilityId, $date, $start, $end, $id, true);
    if ($conflict !== null) { $pdo->rollBack(); jsonResponse(false, 'The new time conflicts with another approved reservation.', ['conflicting_slot' => $conflict], 409); }
    $update = $pdo->prepare('UPDATE reservations SET facility_id = :facility_id, reservation_date = :date, start_time = :start_time, end_time = :end_time WHERE id = :id');
    $update->execute([':facility_id' => $facilityId, ':date' => $date, ':start_time' => $start, ':end_time' => $end, ':id' => $id]);
    $pdo->commit();
    logUserEvent($pdo, $admin['user_id'], 'activity', 'Rescheduled Reservation', "Reservation #{$id}");
    createNotification($pdo, (int) $reservation['user_id'], 'Reservation rescheduled', "Your reservation is now scheduled for {$date}, {$start}–{$end} at {$facility['name']}.", 'dashboard.php');
    jsonResponse(true, 'Reservation rescheduled. The existing pass code remains valid.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Reschedule reservation failed: ' . $e->getMessage());
    jsonResponse(false, 'Unable to reschedule reservation.', null, 500);
}

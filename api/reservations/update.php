<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/conflict.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/notifications.php';

requirePostMethod();
$user = requireAuth();
verifyCsrfToken();
$input = getJsonInput();
$id = (int) ($input['reservation_id'] ?? 0);
$facilityId = (int) ($input['facility_id'] ?? 0);
$date = trim((string) ($input['reservation_date'] ?? ''));
$start = normalizeTimeString((string) ($input['start_time'] ?? ''));
$end = normalizeTimeString((string) ($input['end_time'] ?? ''));
$purpose = trim((string) ($input['purpose'] ?? ''));
$attendees = (int) ($input['attendees_count'] ?? 0);

if ($id <= 0 || $facilityId <= 0 || !isValidDateString($date) || $start === null || $end === null || $start >= $end || mb_strlen($purpose) < 3 || mb_strlen($purpose) > 255 || $attendees < 1) {
    jsonResponse(false, 'Enter a valid facility, date, time, purpose, and attendee count.', null, 422);
}
$today = (new DateTimeImmutable('today'))->format('Y-m-d');
if ($date < $today || ($date === $today && $start <= date('H:i:s'))) {
    jsonResponse(false, 'Reservation must be scheduled in the future.', null, 422);
}

$pdo = getDBConnection();
try {
    $pdo->beginTransaction();
    $userLock = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
    $userLock->execute([':id' => $user['user_id']]);
    $lock = $pdo->prepare('SELECT id, status FROM reservations WHERE id = :id AND user_id = :user_id LIMIT 1 FOR UPDATE');
    $lock->execute([':id' => $id, ':user_id' => $user['user_id']]);
    $reservation = $lock->fetch();
    if (!$reservation) { $pdo->rollBack(); jsonResponse(false, 'Reservation not found.', null, 404); }
    if ($reservation['status'] !== 'pending') { $pdo->rollBack(); jsonResponse(false, 'Only pending reservations can be edited.', null, 409); }

    $facilityStmt = $pdo->prepare('SELECT id, name, capacity FROM facilities WHERE id = :id AND is_active = 1 LIMIT 1 FOR UPDATE');
    $facilityStmt->execute([':id' => $facilityId]);
    $facility = $facilityStmt->fetch();
    if (!$facility) { $pdo->rollBack(); jsonResponse(false, 'Selected facility is inactive or unavailable.', null, 404); }
    if ($attendees > (int) $facility['capacity']) { $pdo->rollBack(); jsonResponse(false, 'Attendees exceed facility capacity.', null, 422); }

    $duplicate = $pdo->prepare('SELECT id FROM reservations WHERE facility_id = :facility_id AND reservation_date = :date AND start_time = :start_time AND end_time = :end_time AND status IN (\'pending\', \'approved\') AND id != :id LIMIT 1');
    $duplicate->execute([':facility_id' => $facilityId, ':date' => $date, ':start_time' => $start, ':end_time' => $end, ':id' => $id]);
    if ($duplicate->fetch()) { $pdo->rollBack(); jsonResponse(false, 'This exact schedule already has an active request. Choose another time or facility.', null, 409); }

    $scheduleViolation = findScheduleViolation($pdo, $facilityId, $date, $start, $end);
    if ($scheduleViolation !== null) { $pdo->rollBack(); jsonResponse(false, $scheduleViolation, null, 422); }
    $conflict = findApprovedConflict($pdo, $facilityId, $date, $start, $end, $id, true);
    if ($conflict !== null) { $pdo->rollBack(); jsonResponse(false, 'Time slot conflicts with an approved reservation.', ['conflicting_slot' => $conflict], 409); }

    $update = $pdo->prepare('UPDATE reservations SET facility_id = :facility_id, reservation_date = :date, start_time = :start_time, end_time = :end_time, purpose = :purpose, attendees_count = :attendees WHERE id = :id');
    $update->execute([':facility_id' => $facilityId, ':date' => $date, ':start_time' => $start, ':end_time' => $end, ':purpose' => $purpose, ':attendees' => $attendees, ':id' => $id]);
    $pdo->commit();
    logUserEvent($pdo, $user['user_id'], 'activity', 'Updated Reservation', "Reservation #{$id}");
    notifyAdmins($pdo, 'Reservation request updated', "{$user['full_name']} updated reservation #{$id}.", 'admin.php');
    jsonResponse(true, 'Reservation updated.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Update reservation failed: ' . $e->getMessage());
    jsonResponse(false, 'Unable to update reservation.', null, 500);
}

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
$authUser = requireAuth();
verifyCsrfToken();

$input           = getJsonInput();
$facilityId      = (int) ($input['facility_id'] ?? 0);
$reservationDate = trim((string) ($input['reservation_date'] ?? ''));
$startTimeRaw    = (string) ($input['start_time'] ?? '');
$endTimeRaw      = (string) ($input['end_time'] ?? '');
$purpose         = trim((string) ($input['purpose'] ?? ''));
$attendeesCount  = (int) ($input['attendees_count'] ?? 1);

if ($facilityId <= 0 || $reservationDate === '' || $purpose === '') {
    jsonResponse(false, 'Facility, reservation date, and purpose are required.', null, 422);
}

if (!isValidDateString($reservationDate)) {
    jsonResponse(false, 'Invalid reservation date format. Use YYYY-MM-DD.', null, 422);
}

$today = (new DateTimeImmutable('today'))->format('Y-m-d');
if ($reservationDate < $today) {
    jsonResponse(false, 'Reservations cannot be made for past dates.', null, 422);
}

$startTime = normalizeTimeString($startTimeRaw);
$endTime   = normalizeTimeString($endTimeRaw);
if ($startTime === null || $endTime === null) {
    jsonResponse(false, 'Invalid start or end time format.', null, 422);
}

if ($startTime >= $endTime) {
    jsonResponse(false, 'End time must be after start time.', null, 422);
}

if ($reservationDate === $today && $startTime <= date('H:i:s')) {
    jsonResponse(false, 'Start time for today must be in the future.', null, 422);
}

if (mb_strlen($purpose) < 3 || mb_strlen($purpose) > 255) {
    jsonResponse(false, 'Purpose must be between 3 and 255 characters.', null, 422);
}

if ($attendeesCount < 1) {
    jsonResponse(false, 'Attendees count must be at least 1.', null, 422);
}

$pdo = getDBConnection();

// Verify facility exists and check capacity
$facStmt = $pdo->prepare('SELECT id, name, capacity FROM facilities WHERE id = :id AND is_active = 1 LIMIT 1');
$facStmt->execute([':id' => $facilityId]);
$facility = $facStmt->fetch();
if (!$facility) {
    jsonResponse(false, 'Selected facility does not exist or is inactive.', null, 404);
}

if ($attendeesCount > (int) $facility['capacity']) {
    jsonResponse(
        false,
        "Attendees count ({$attendeesCount}) exceeds facility capacity ({$facility['capacity']}).",
        null,
        422
    );
}

$pdo->beginTransaction();
$userLock = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
$userLock->execute([':id' => $authUser['user_id']]);
$facilityLock = $pdo->prepare('SELECT id, name, capacity FROM facilities WHERE id = :id AND is_active = 1 LIMIT 1 FOR UPDATE');
$facilityLock->execute([':id' => $facilityId]);
$facility = $facilityLock->fetch();
if (!$facility) { $pdo->rollBack(); jsonResponse(false, 'Selected facility does not exist or is inactive.', null, 404); }
if ($attendeesCount > (int) $facility['capacity']) { $pdo->rollBack(); jsonResponse(false, 'Attendees exceed facility capacity.', null, 422); }

$scheduleViolation = findScheduleViolation($pdo, $facilityId, $reservationDate, $startTime, $endTime);
if ($scheduleViolation !== null) { $pdo->rollBack(); jsonResponse(false, $scheduleViolation, null, 422); }

$duplicateStmt = $pdo->prepare(
    'SELECT id FROM reservations WHERE facility_id = :facility_id
     AND reservation_date = :reservation_date AND start_time = :start_time AND end_time = :end_time
     AND status IN (\'pending\', \'approved\') LIMIT 1'
);
$duplicateStmt->execute([
    ':facility_id' => $facilityId,
    ':reservation_date' => $reservationDate, ':start_time' => $startTime, ':end_time' => $endTime,
]);
if ($duplicateStmt->fetch()) { $pdo->rollBack(); jsonResponse(false, 'This exact schedule already has an active request. Choose another time or facility.', null, 409); }

// Layer 1 (Submission Check): Block only if an APPROVED booking overlaps.
// Pending requests do NOT block new requests.
$conflict = findApprovedConflict($pdo, $facilityId, $reservationDate, $startTime, $endTime);
if ($conflict !== null) {
    $pdo->rollBack();
    jsonResponse(
        false,
        'Time slot conflict: this facility already has an approved reservation during that window.',
        ['conflicting_slot' => $conflict],
        409
    );
}

$insertStmt = $pdo->prepare(
    'INSERT INTO reservations (user_id, facility_id, reservation_date, start_time, end_time, purpose, attendees_count, status)
     VALUES (:user_id, :facility_id, :reservation_date, :start_time, :end_time, :purpose, :attendees_count, \'pending\')'
);
$insertStmt->execute([
    ':user_id'          => $authUser['user_id'],
    ':facility_id'      => $facilityId,
    ':reservation_date' => $reservationDate,
    ':start_time'       => $startTime,
    ':end_time'         => $endTime,
    ':purpose'          => $purpose,
    ':attendees_count'  => $attendeesCount,
]);

$newId = (int) $pdo->lastInsertId();
$pdo->commit();

notifyAdmins($pdo, 'New reservation request', "{$authUser['full_name']} requested {$facility['name']} on {$reservationDate}.", 'admin.php');

logUserEvent(
    $pdo,
    $authUser['user_id'],
    'activity',
    'Submitted Reservation',
    "{$facility['name']} on {$reservationDate} ({$startTime}–{$endTime})"
);

jsonResponse(true, 'Reservation request submitted and is now pending approval.', [
    'reservation_id' => $newId,
    'status'         => 'pending',
], 201);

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
$authUser = requireAuth('admin');
verifyCsrfToken();

$input         = getJsonInput();
$reservationId = (int) ($input['reservation_id'] ?? 0);

if ($reservationId <= 0) {
    jsonResponse(false, 'A valid reservation_id is required.', null, 422);
}

$pdo = getDBConnection();

try {
    // Layer 3 (Atomic Transaction): Begin transaction & acquire row-level locks
    $pdo->beginTransaction();

    $lockStmt = $pdo->prepare(
        'SELECT id, user_id, facility_id, reservation_date, start_time, end_time, status
         FROM reservations
         WHERE id = :id
         LIMIT 1
         FOR UPDATE'
    );
    $lockStmt->execute([':id' => $reservationId]);
    $reservation = $lockStmt->fetch();

    if (!$reservation) {
        $pdo->rollBack();
        jsonResponse(false, 'Reservation not found.', null, 404);
    }

    if ($reservation['status'] !== 'pending') {
        $pdo->rollBack();
        jsonResponse(
            false,
            "Reservation has already been {$reservation['status']}.",
            null,
            409
        );
    }

    $today = date('Y-m-d');
    if (
        $reservation['reservation_date'] < $today ||
        ($reservation['reservation_date'] === $today && $reservation['start_time'] <= date('H:i:s'))
    ) {
        $pdo->rollBack();
        jsonResponse(
            false,
            'Cannot approve a reservation whose scheduled date or start time has already passed.',
            null,
            422
        );
    }

    $facilityLock = $pdo->prepare('SELECT id FROM facilities WHERE id = :id AND is_active = 1 LIMIT 1 FOR UPDATE');
    $facilityLock->execute([':id' => (int) $reservation['facility_id']]);
    if (!$facilityLock->fetch()) {
        $pdo->rollBack();
        jsonResponse(false, 'Approval blocked: this facility is inactive.', null, 409);
    }

    $scheduleViolation = findScheduleViolation($pdo, (int) $reservation['facility_id'], $reservation['reservation_date'], $reservation['start_time'], $reservation['end_time']);
    if ($scheduleViolation !== null) {
        $pdo->rollBack();
        jsonResponse(false, 'Approval blocked: ' . $scheduleViolation, null, 409);
    }

    // Layer 2 (Pre-Approval Re-Check): Lock & verify no approved booking overlaps
    $conflict = findApprovedConflict(
        $pdo,
        (int) $reservation['facility_id'],
        $reservation['reservation_date'],
        $reservation['start_time'],
        $reservation['end_time'],
        (int) $reservation['id'],
        true
    );

    if ($conflict !== null) {
        $pdo->rollBack();
        jsonResponse(
            false,
            'Approval blocked: another reservation was already approved for this facility and time slot.',
            ['conflicting_slot' => $conflict],
            409
        );
    }

    // Generate unique digital receipt reference code
    $referenceCode = sprintf(
        'FEUR-%s-%s',
        date('Ymd'),
        strtoupper(bin2hex(random_bytes(3)))
    );
    $passToken = bin2hex(random_bytes(32));

    $updateStmt = $pdo->prepare(
        'UPDATE reservations
         SET status = \'approved\',
             rejection_reason = NULL,
             reference_code = :reference_code,
             pass_token = :pass_token,
             reviewed_by = :reviewed_by,
             reviewed_at = NOW()
         WHERE id = :id'
    );
    $updateStmt->execute([
        ':reference_code' => $referenceCode,
        ':pass_token'     => $passToken,
        ':reviewed_by'    => $authUser['user_id'],
        ':id'             => $reservationId,
    ]);

    $pdo->commit();

    logUserEvent($pdo, $authUser['user_id'], 'activity', 'Approved Reservation', "Reservation #{$reservationId} ({$referenceCode})");
    createNotification($pdo, (int) $reservation['user_id'], 'Reservation approved', "Your reservation was approved. Pass code: {$referenceCode}", 'dashboard.php');

    jsonResponse(true, 'Reservation approved and digital receipt generated.', [
        'reservation_id' => $reservationId,
        'status'         => 'approved',
        'reference_code' => $referenceCode,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Approve reservation failed: ' . $e->getMessage());
    jsonResponse(false, 'Unable to approve reservation due to a server error.', null, 500);
}

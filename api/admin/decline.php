<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/notifications.php';

requirePostMethod();
$authUser = requireAuth('admin');
verifyCsrfToken();

$input           = getJsonInput();
$reservationId   = (int) ($input['reservation_id'] ?? 0);
$rejectionReason = trim((string) ($input['rejection_reason'] ?? $input['decline_reason'] ?? ''));

if ($reservationId <= 0) {
    jsonResponse(false, 'A valid reservation_id is required.', null, 422);
}

// Mandatory Decline Reason
if ($rejectionReason === '') {
    jsonResponse(false, 'A rejection reason is required when declining a reservation.', null, 422);
}

if (mb_strlen($rejectionReason) > 1000) {
    jsonResponse(false, 'Rejection reason must not exceed 1000 characters.', null, 422);
}

$pdo = getDBConnection();

try {
    $pdo->beginTransaction();

    $lockStmt = $pdo->prepare(
        'SELECT id, user_id, status FROM reservations WHERE id = :id LIMIT 1 FOR UPDATE'
    );
    $lockStmt->execute([':id' => $reservationId]);
    $reservation = $lockStmt->fetch();

    if (!$reservation) {
        $pdo->rollBack();
        jsonResponse(false, 'Reservation not found.', null, 404);
    }

    if ($reservation['status'] !== 'pending') {
        $pdo->rollBack();
        jsonResponse(false, "Reservation has already been {$reservation['status']}.", null, 409);
    }

    $updateStmt = $pdo->prepare(
        'UPDATE reservations
         SET status = \'declined\',
             rejection_reason = :rejection_reason,
             reference_code = NULL,
             pass_token = NULL,
             reviewed_by = :reviewed_by,
             reviewed_at = NOW()
         WHERE id = :id'
    );
    $updateStmt->execute([
        ':rejection_reason' => $rejectionReason,
        ':reviewed_by'      => $authUser['user_id'],
        ':id'               => $reservationId,
    ]);

    $pdo->commit();

    logUserEvent($pdo, $authUser['user_id'], 'activity', 'Declined Reservation', "Reservation #{$reservationId}. Reason: {$rejectionReason}");
    createNotification($pdo, (int) $reservation['user_id'], 'Reservation declined', "Your reservation was declined: {$rejectionReason}", 'dashboard.php');

    jsonResponse(true, 'Reservation declined.', [
        'reservation_id'   => $reservationId,
        'status'           => 'declined',
        'rejection_reason' => $rejectionReason,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Decline reservation failed: ' . $e->getMessage());
    jsonResponse(false, 'Unable to decline reservation due to a server error.', null, 500);
}

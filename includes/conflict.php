<?php
declare(strict_types=1);

/**
 * Check if an approved reservation overlaps the requested time window.
 * Uses strict overlap condition: (start_time < :end_time AND end_time > :start_time).
 * When $forUpdate is true, locks matching rows inside an active InnoDB transaction.
 */
function findApprovedConflict(
    PDO $pdo,
    int $facilityId,
    string $reservationDate,
    string $startTime,
    string $endTime,
    ?int $excludeReservationId = null,
    bool $forUpdate = false
): ?array {
    $sql = 'SELECT id, start_time, end_time, reference_code
            FROM reservations
            WHERE facility_id = :facility_id
              AND reservation_date = :reservation_date
              AND status = \'approved\'
              AND start_time < :end_time
              AND end_time > :start_time';

    $params = [
        ':facility_id'      => $facilityId,
        ':reservation_date' => $reservationDate,
        ':start_time'       => $startTime,
        ':end_time'         => $endTime,
    ];

    if ($excludeReservationId !== null) {
        $sql .= ' AND id != :exclude_id';
        $params[':exclude_id'] = $excludeReservationId;
    }

    $sql .= ' LIMIT 1';
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $conflict = $stmt->fetch();

    return $conflict ?: null;
}

/**
 * Normalize HH:MM or HH:MM:SS time string to HH:MM:SS, or return null if invalid.
 */
function normalizeTimeString(string $time): ?string
{
    $time = trim($time);
    if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time)) {
        return $time . ':00';
    }
    if (preg_match('/^([01]\d|2[0-3]):([0-5]\d):([0-5]\d)$/', $time)) {
        return $time;
    }
    return null;
}

/**
 * Validate YYYY-MM-DD date string.
 */
function isValidDateString(string $date): bool
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

/** Return a validation message when a requested window falls outside hours or overlaps a closure. */
function findScheduleViolation(PDO $pdo, int $facilityId, string $date, string $startTime, string $endTime): ?string
{
    $weekday = (int) (new DateTimeImmutable($date))->format('w');
    $hoursStmt = $pdo->prepare('SELECT opens_at, closes_at, is_closed FROM facility_hours WHERE facility_id = :facility_id AND weekday = :weekday LIMIT 1');
    $hoursStmt->execute([':facility_id' => $facilityId, ':weekday' => $weekday]);
    $hours = $hoursStmt->fetch();
    if ($hours) {
        if ((int) $hours['is_closed'] === 1) return 'This facility is closed on the selected weekday.';
        if ($startTime < $hours['opens_at'] || $endTime > $hours['closes_at']) return 'Reservation time must be within the facility operating hours.';
    }

    $blockStmt = $pdo->prepare(
        'SELECT reason FROM facility_blocks
         WHERE facility_id = :facility_id AND starts_at < :requested_end AND ends_at > :requested_start
         ORDER BY starts_at LIMIT 1'
    );
    $blockStmt->execute([
        ':facility_id' => $facilityId,
        ':requested_start' => $date . ' ' . $startTime,
        ':requested_end' => $date . ' ' . $endTime,
    ]);
    $block = $blockStmt->fetch();
    return $block ? 'This facility is unavailable during that window: ' . $block['reason'] : null;
}

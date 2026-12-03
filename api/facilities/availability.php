<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/conflict.php';
require_once __DIR__ . '/../../includes/response.php';

requireGetMethod();
$authUser = requireAuth();

$facilityId = isset($_GET['facility_id']) ? (int) $_GET['facility_id'] : 0;
$date       = isset($_GET['date']) ? trim((string) $_GET['date']) : '';
$month      = isset($_GET['month']) ? trim((string) $_GET['month']) : '';

if ($facilityId <= 0) {
    jsonResponse(false, 'A valid facility_id is required.', null, 422);
}

$pdo = getDBConnection();

// Verify facility exists
$facStmt = $pdo->prepare('SELECT id, name, room_code, capacity FROM facilities WHERE id = :id AND is_active = 1 LIMIT 1');
$facStmt->execute([':id' => $facilityId]);
$facility = $facStmt->fetch();
if (!$facility) {
    jsonResponse(false, 'Facility not found.', null, 404);
}

$sql = 'SELECT id, reservation_date, start_time, end_time, status,
               (user_id = :current_user_id) AS is_mine
        FROM reservations
        WHERE facility_id = :facility_id
          AND status IN (\'approved\', \'pending\')';
$params = [
    ':current_user_id' => $authUser['user_id'],
    ':facility_id'     => $facilityId,
];

if ($date !== '') {
    if (!isValidDateString($date)) {
        jsonResponse(false, 'Invalid date format. Use YYYY-MM-DD.', null, 422);
    }
    $sql .= ' AND reservation_date = :reservation_date';
    $params[':reservation_date'] = $date;
} elseif ($month !== '') {
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        jsonResponse(false, 'Invalid month format. Use YYYY-MM.', null, 422);
    }
    $startOfMonth = $month . '-01';
    $endOfMonth   = (new DateTimeImmutable($startOfMonth))->format('Y-m-t');
    $sql .= ' AND reservation_date BETWEEN :start_date AND :end_date';
    $params[':start_date'] = $startOfMonth;
    $params[':end_date']   = $endOfMonth;
} else {
    $sql .= ' AND reservation_date >= CURDATE()';
}

$sql .= ' ORDER BY reservation_date ASC, start_time ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$slots = $stmt->fetchAll();

$hoursStmt = $pdo->prepare('SELECT weekday, opens_at, closes_at, is_closed FROM facility_hours WHERE facility_id = :facility_id');
$hoursStmt->execute([':facility_id' => $facilityId]);
$hours = $hoursStmt->fetchAll();

$blockSql = 'SELECT id, starts_at, ends_at, reason FROM facility_blocks WHERE facility_id = :facility_id';
$blockParams = [':facility_id' => $facilityId];
if ($date !== '') {
    $blockSql .= ' AND starts_at < :day_end AND ends_at > :day_start';
    $blockParams[':day_start'] = $date . ' 00:00:00';
    $blockParams[':day_end'] = (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d 00:00:00');
} elseif ($month !== '') {
    $blockSql .= ' AND starts_at < :month_end AND ends_at > :month_start';
    $blockParams[':month_start'] = $month . '-01 00:00:00';
    $blockParams[':month_end'] = (new DateTimeImmutable($month . '-01'))->modify('first day of next month')->format('Y-m-d 00:00:00');
} else {
    $blockSql .= ' AND ends_at >= NOW()';
}
$blockSql .= ' ORDER BY starts_at';
$blockStmt = $pdo->prepare($blockSql);
$blockStmt->execute($blockParams);
$blocks = $blockStmt->fetchAll();

jsonResponse(true, 'Availability loaded.', [
    'facility' => $facility,
    'slots'    => $slots,
    'hours'    => $hours,
    'blocks'   => $blocks,
]);

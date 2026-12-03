<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/response.php';

requireGetMethod();
requireAuth();
$facilityId = (int) ($_GET['facility_id'] ?? 0);
$minutes = (int) ($_GET['minutes'] ?? 60);
$afterRaw = trim((string) ($_GET['after'] ?? ''));
if ($facilityId <= 0 || $minutes < 15 || $minutes > 1439) jsonResponse(false, 'Choose a valid facility and duration.', null, 422);

$after = null;
if ($afterRaw !== '') {
    $afterRaw = str_replace('T', ' ', $afterRaw);
    foreach (['!Y-m-d H:i:s', '!Y-m-d H:i'] as $format) {
        $candidate = DateTimeImmutable::createFromFormat($format, $afterRaw);
        if ($candidate && $candidate->format(strlen($afterRaw) === 16 ? 'Y-m-d H:i' : 'Y-m-d H:i:s') === $afterRaw) { $after = $candidate; break; }
    }
    if (!$after) jsonResponse(false, 'Invalid search time.', null, 422);
}

$pdo = getDBConnection();
$facility = $pdo->prepare('SELECT id FROM facilities WHERE id = :id AND is_active = 1 LIMIT 1');
$facility->execute([':id' => $facilityId]);
if (!$facility->fetch()) jsonResponse(false, 'Facility not found.', null, 404);

$now = new DateTimeImmutable('now');
if ($after === null || $after < $now) $after = $now;
$stepMinutes = 15;
$roundedTimestamp = (int) (ceil($after->getTimestamp() / ($stepMinutes * 60)) * ($stepMinutes * 60));
$cursor = (new DateTimeImmutable('@' . $roundedTimestamp))->setTimezone($after->getTimezone());
$limit = $cursor->modify('+90 days');

$hoursStmt = $pdo->prepare('SELECT weekday, opens_at, closes_at, is_closed FROM facility_hours WHERE facility_id = :facility_id');
$hoursStmt->execute([':facility_id' => $facilityId]);
$hours = [];
foreach ($hoursStmt->fetchAll() as $row) $hours[(int) $row['weekday']] = $row;

$blocksStmt = $pdo->prepare('SELECT starts_at, ends_at FROM facility_blocks WHERE facility_id = :facility_id AND starts_at < :to_date AND ends_at > :from_date ORDER BY starts_at');
$blocksStmt->execute([':facility_id' => $facilityId, ':from_date' => $cursor->format('Y-m-d H:i:s'), ':to_date' => $limit->format('Y-m-d H:i:s')]);
$blocks = $blocksStmt->fetchAll();

$bookingsStmt = $pdo->prepare(
    'SELECT reservation_date, start_time, end_time FROM reservations
     WHERE facility_id = :facility_id AND status = \'approved\'
       AND reservation_date BETWEEN :from_date AND :to_date
     ORDER BY reservation_date, start_time'
);
$bookingsStmt->execute([':facility_id' => $facilityId, ':from_date' => $cursor->format('Y-m-d'), ':to_date' => $limit->format('Y-m-d')]);
$bookingsByDate = [];
foreach ($bookingsStmt->fetchAll() as $booking) $bookingsByDate[$booking['reservation_date']][] = $booking;

while ($cursor < $limit) {
    $end = $cursor->modify('+' . $minutes . ' minutes');
    if ($end->format('Y-m-d') !== $cursor->format('Y-m-d')) { $cursor = $cursor->modify('+15 minutes'); continue; }

    $dayHours = $hours[(int) $cursor->format('w')] ?? null;
    $withinHours = !$dayHours || ((int) $dayHours['is_closed'] !== 1 && $cursor->format('H:i:s') >= $dayHours['opens_at'] && $end->format('H:i:s') <= $dayHours['closes_at']);
    $startText = $cursor->format('Y-m-d H:i:s');
    $endText = $end->format('Y-m-d H:i:s');
    $blocked = false;
    if ($withinHours) {
        foreach ($blocks as $block) {
            if ($block['starts_at'] < $endText && $block['ends_at'] > $startText) { $blocked = true; break; }
        }
        if (!$blocked) {
            foreach ($bookingsByDate[$cursor->format('Y-m-d')] ?? [] as $booking) {
                if ($booking['start_time'] < $end->format('H:i:s') && $booking['end_time'] > $cursor->format('H:i:s')) { $blocked = true; break; }
            }
        }
    }
    if ($withinHours && !$blocked) {
        jsonResponse(true, 'Next available time found.', [
            'date' => $cursor->format('Y-m-d'),
            'start_time' => $cursor->format('H:i:s'),
            'end_time' => $end->format('H:i:s'),
        ]);
    }
    $cursor = $cursor->modify('+15 minutes');
}

jsonResponse(true, 'No available time found in the next 90 days.', ['slot' => null]);

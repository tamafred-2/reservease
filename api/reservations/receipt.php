<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/response.php';

requireGetMethod();
$authUser = requireAuth();
closeSecureSession();

$reservationId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($reservationId <= 0) {
    jsonResponse(false, 'A valid reservation id is required.', null, 422);
}

$pdo = getDBConnection();

$sql = 'SELECT r.id, r.user_id, u.full_name AS requester_name, u.school_id, u.department,
               b.name AS building_name, f.floor_label, f.facility_type,
               f.name AS facility_name, f.room_code,
               r.reservation_date, r.start_time, r.end_time, r.purpose, r.attendees_count,
               r.status, r.reference_code, r.pass_token, r.reviewed_at,
               rev.full_name AS approved_by_name
        FROM reservations r
        INNER JOIN users u ON u.id = r.user_id
        INNER JOIN facilities f ON f.id = r.facility_id
        INNER JOIN buildings b ON b.id = f.building_id
        LEFT JOIN users rev ON rev.id = r.reviewed_by
        WHERE r.id = :id';

$params = [':id' => $reservationId];

// Requesters can only view their own receipts
if ($authUser['role'] !== 'admin') {
    $sql .= ' AND r.user_id = :current_user_id';
    $params[':current_user_id'] = $authUser['user_id'];
}

$sql .= ' LIMIT 1';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$receipt = $stmt->fetch();

if (!$receipt) {
    jsonResponse(false, 'Reservation not found.', null, 404);
}

if (!in_array($receipt['status'], ['approved', 'completed'], true) || empty($receipt['reference_code'])) {
    jsonResponse(false, 'Digital receipt is only available for approved reservations.', null, 400);
}

jsonResponse(true, 'Digital receipt loaded.', ['receipt' => $receipt]);

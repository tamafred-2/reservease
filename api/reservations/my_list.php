<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/response.php';

requireGetMethod();
$authUser = requireAuth();
closeSecureSession();

$pdo = getDBConnection();

$statusFilter = isset($_GET['status']) ? trim((string) $_GET['status']) : '';
$allowedStatuses = ['pending', 'approved', 'declined', 'completed', 'cancelled'];

$sql = 'SELECT r.id, r.facility_id, f.name AS facility_name, f.room_code, f.floor_label, f.facility_type,
               b.name AS building_name,
               r.reservation_date, r.start_time, r.end_time, r.purpose, r.attendees_count,
               r.status, r.rejection_reason, r.reference_code, r.reviewed_at, r.created_at
        FROM reservations r
        INNER JOIN facilities f ON f.id = r.facility_id
        INNER JOIN buildings b ON b.id = f.building_id
        WHERE r.user_id = :current_user_id';

$params = [':current_user_id' => $authUser['user_id']];

if ($statusFilter !== '' && in_array($statusFilter, $allowedStatuses, true)) {
    $sql .= ' AND r.status = :status';
    $params[':status'] = $statusFilter;
}

$sql .= ' ORDER BY r.reservation_date DESC, r.start_time DESC, r.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reservations = $stmt->fetchAll();

jsonResponse(true, 'Your reservations loaded.', [
    'reservations' => $reservations,
]);

<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/response.php';

requireGetMethod();
requireAuth('admin');

$pdo = getDBConnection();

$status = isset($_GET['status']) ? trim((string) $_GET['status']) : 'pending';
$allowedStatuses = ['pending', 'approved', 'declined', 'completed', 'cancelled', 'all'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'pending';
}

$sql = 'SELECT r.id, r.user_id, u.full_name AS requester_name, u.school_id, u.department, u.email,
               r.facility_id, f.name AS facility_name, f.room_code, f.floor_label, f.facility_type,
               b.name AS building_name,
               r.reservation_date, r.start_time, r.end_time, r.purpose, r.attendees_count,
               r.status, r.rejection_reason, r.reference_code, r.reviewed_at, r.created_at
        FROM reservations r
        INNER JOIN users u ON u.id = r.user_id
        INNER JOIN facilities f ON f.id = r.facility_id
        INNER JOIN buildings b ON b.id = f.building_id';

$params = [];
if ($status !== 'all') {
    $sql .= ' WHERE r.status = :status';
    $params[':status'] = $status;
}

$sql .= ' ORDER BY
            CASE WHEN r.status = \'pending\' THEN 0 ELSE 1 END ASC,
            r.reservation_date ASC,
            r.start_time ASC,
            r.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reservations = $stmt->fetchAll();

// Summary counts for admin dashboard cards
$countsStmt = $pdo->query(
    'SELECT status, COUNT(*) AS total FROM reservations GROUP BY status'
);
$counts = ['pending' => 0, 'approved' => 0, 'declined' => 0, 'completed' => 0, 'cancelled' => 0];
foreach ($countsStmt->fetchAll() as $row) {
    $counts[$row['status']] = (int) $row['total'];
}

jsonResponse(true, 'Admin reservation queue loaded.', [
    'reservations' => $reservations,
    'counts'       => $counts,
]);

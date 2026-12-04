<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/response.php';

requireGetMethod();
requireAuth();
closeSecureSession();

$pdo = getDBConnection();

$buildingId   = isset($_GET['building_id']) && $_GET['building_id'] !== '' ? (int) $_GET['building_id'] : null;
$floorLabel   = isset($_GET['floor_label']) ? trim((string) $_GET['floor_label']) : '';
$facilityType = isset($_GET['facility_type']) ? trim((string) $_GET['facility_type']) : '';

$buildings = $pdo->query('SELECT id, name, code, description FROM buildings ORDER BY id ASC')->fetchAll();

$sql = 'SELECT f.id, f.building_id, b.name AS building_name, b.code AS building_code,
               f.floor_label, f.facility_type, f.name, f.room_code, f.capacity, f.description
        FROM facilities f
        INNER JOIN buildings b ON b.id = f.building_id
        WHERE f.is_active = 1';
$params = [];

if ($buildingId !== null) {
    $sql .= ' AND f.building_id = :building_id';
    $params[':building_id'] = $buildingId;
}
if ($floorLabel !== '') {
    $sql .= ' AND f.floor_label = :floor_label';
    $params[':floor_label'] = $floorLabel;
}
if ($facilityType !== '') {
    $sql .= ' AND f.facility_type = :facility_type';
    $params[':facility_type'] = $facilityType;
}

$sql .= ' ORDER BY b.id ASC, f.floor_label ASC, f.name ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$facilities = $stmt->fetchAll();

jsonResponse(true, 'Facilities loaded.', [
    'buildings'  => $buildings,
    'facilities' => $facilities,
]);

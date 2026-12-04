<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/pass_pdf.php';
require_once __DIR__ . '/../../includes/response.php';

requireGetMethod();
$authUser = requireAuth();
closeSecureSession();
$reservationId = (int) ($_GET['id'] ?? 0);
if ($reservationId <= 0) jsonResponse(false, 'A valid reservation id is required.', null, 422);

$sql = 'SELECT r.id, r.user_id, u.full_name AS requester_name, u.school_id, u.department,
               b.name AS building_name, f.floor_label, f.facility_type,
               f.name AS facility_name, f.room_code, r.reservation_date, r.start_time,
               r.end_time, r.purpose, r.attendees_count, r.status, r.reference_code,
               r.pass_token, rev.full_name AS approved_by_name
        FROM reservations r
        INNER JOIN users u ON u.id = r.user_id
        INNER JOIN facilities f ON f.id = r.facility_id
        INNER JOIN buildings b ON b.id = f.building_id
        LEFT JOIN users rev ON rev.id = r.reviewed_by
        WHERE r.id = :id';
$params = [':id' => $reservationId];
if ($authUser['role'] !== 'admin') {
    $sql .= ' AND r.user_id = :user_id';
    $params[':user_id'] = $authUser['user_id'];
}
$stmt = getDBConnection()->prepare($sql . ' LIMIT 1');
$stmt->execute($params);
$pass = $stmt->fetch();
if (!$pass) jsonResponse(false, 'Reservation not found.', null, 404);
if (!in_array($pass['status'], ['approved', 'completed'], true) || empty($pass['reference_code']) || empty($pass['pass_token'])) {
    jsonResponse(false, 'A downloadable pass is only available for approved or completed reservations.', null, 409);
}

$appUrl = rtrim((string) (getenv('APP_URL') ?: ($_ENV['APP_URL'] ?? '')), '/');
$vercelUrl = getenv('VERCEL_PROJECT_PRODUCTION_URL') ?: getenv('VERCEL_URL');
if ($vercelUrl && ($appUrl === '' || preg_match('~^https?://(localhost|127\.0\.0\.1)(:\d+)?(?:/|$)~i', $appUrl))) {
    $appUrl = 'https://' . $vercelUrl;
} elseif ($appUrl === '') {
    $appUrl = 'http://localhost:8000';
}
$pass['verification_url'] = $appUrl . '/public/verify_pass.php?token=' . rawurlencode((string) $pass['pass_token']);
try {
    $pdf = buildReservationPassPdf($pass, __DIR__ . '/../../public/assets/images/feu-logo.jpg');
} catch (Throwable $error) {
    error_log('Reservation pass PDF generation failed: ' . $error->getMessage());
    jsonResponse(false, 'Unable to generate this pass right now.', null, 500);
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $pass['reference_code']) . '.pdf"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $pdf;

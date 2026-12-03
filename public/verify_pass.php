<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
$token = strtolower(trim((string) ($_GET['token'] ?? '')));
$validFormat = preg_match('/^[a-f0-9]{64}$/', $token) === 1;
$pass = null;
if ($validFormat) {
    $stmt = getDBConnection()->prepare(
        "SELECT r.reference_code, r.status, r.reservation_date, r.start_time, r.end_time,
                u.full_name AS requester_name, f.name AS facility_name, f.room_code, b.name AS building_name
         FROM reservations r
         INNER JOIN users u ON u.id = r.user_id
         INNER JOIN facilities f ON f.id = r.facility_id
         INNER JOIN buildings b ON b.id = f.building_id
         WHERE r.pass_token = :token AND r.status IN ('approved', 'completed') LIMIT 1"
    );
    $stmt->execute([':token' => $token]);
    $pass = $stmt->fetch() ?: null;
}
$h = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$isValid = $pass !== null;
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pass Verification | ReservEase</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body { min-height: 100vh; display: grid; place-items: center; padding: 1rem; background: #eef4f0; }
        .verify-card { width: min(100%, 560px); padding: 1.5rem; background: #fff; border: 1px solid #d9e5de; border-radius: 18px; box-shadow: 0 14px 40px rgba(9, 54, 36, .12); }
        .verify-brand { display: flex; align-items: center; gap: 1rem; margin-bottom: 1.5rem; }
        .verify-brand img { width: 64px; height: 64px; object-fit: cover; border-radius: 50%; }
        .verify-brand strong { color: #07563c; }
        .verify-state { padding: .85rem 1rem; border-radius: 10px; background: <?= $isValid ? '#e8f5ed' : '#fff0ef' ?>; color: <?= $isValid ? '#07563c' : '#a32323' ?>; font-weight: 800; }
        .verify-details { display: grid; grid-template-columns: 1fr 1fr; gap: .9rem; margin-top: 1.25rem; }
        .verify-details span { display: block; color: #64736a; font-size: .75rem; text-transform: uppercase; font-weight: 700; }
        .verify-details strong { display: block; margin-top: .2rem; overflow-wrap: anywhere; }
        @media (max-width: 480px) { .verify-details { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<main class="verify-card">
    <div class="verify-brand"><img src="assets/images/feu-logo.jpg" alt="FEU Roosevelt logo"><div><strong>FEU Roosevelt Marikina</strong><br><span>ReservEase Pass Verification</span></div></div>
    <div class="verify-state"><?= $isValid ? 'VALID PASS — ' . strtoupper($h((string) $pass['status'])) : 'INVALID OR INACTIVE PASS' ?></div>
    <?php if ($isValid): ?>
        <div class="verify-details">
            <div><span>Reference</span><strong><?= $h((string) $pass['reference_code']) ?></strong></div>
            <div><span>Requester</span><strong><?= $h((string) $pass['requester_name']) ?></strong></div>
            <div><span>Facility</span><strong><?= $h((string) $pass['facility_name']) ?> (<?= $h((string) $pass['room_code']) ?>)</strong></div>
            <div><span>Location</span><strong><?= $h((string) $pass['building_name']) ?></strong></div>
            <div><span>Date</span><strong><?= $h((string) $pass['reservation_date']) ?></strong></div>
            <div><span>Time</span><strong><?= $h(date('g:i A', strtotime((string) $pass['start_time']))) ?>–<?= $h(date('g:i A', strtotime((string) $pass['end_time']))) ?></strong></div>
        </div>
        <p class="facility-meta" style="margin-top:1.25rem">This result checks the pass against the current reservation record.</p>
    <?php else: ?>
        <p>This code does not match an active approved or completed reservation. Ask the reservation office to check the pass.</p>
    <?php endif; ?>
</main>
</body>
</html>

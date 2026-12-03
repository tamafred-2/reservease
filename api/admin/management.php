<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/mailer.php';
require_once __DIR__ . '/../../includes/conflict.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/response.php';

$admin = requireAuth('admin');
$pdo = getDBConnection();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $buildings = $pdo->query('SELECT id, name, code, description FROM buildings ORDER BY name')->fetchAll();
    $facilities = $pdo->query(
        'SELECT f.id, f.building_id, b.name AS building_name, f.floor_label, f.facility_type,
                f.name, f.room_code, f.capacity, f.description, f.is_active
         FROM facilities f JOIN buildings b ON b.id = f.building_id ORDER BY b.name, f.floor_label, f.name'
    )->fetchAll();
    $users = $pdo->query('SELECT id, school_id, username, first_name, last_name, full_name, email, role, department, is_active FROM users ORDER BY full_name')->fetchAll();
    $hours = $pdo->query(
        'SELECT h.id, h.facility_id, f.name AS facility_name, h.weekday, h.opens_at, h.closes_at, h.is_closed
         FROM facility_hours h JOIN facilities f ON f.id = h.facility_id ORDER BY f.name, h.weekday'
    )->fetchAll();
    $blocks = $pdo->query(
        'SELECT b.id, b.facility_id, f.name AS facility_name, b.starts_at, b.ends_at, b.reason
         FROM facility_blocks b JOIN facilities f ON f.id = b.facility_id WHERE b.ends_at >= NOW() ORDER BY b.starts_at'
    )->fetchAll();
    jsonResponse(true, 'Management data loaded.', compact('buildings', 'facilities', 'users', 'hours', 'blocks'));
}

requirePostMethod();
verifyCsrfToken();
$data = getJsonInput();
$action = (string) ($data['action'] ?? '');

try {
    if ($action === 'save_building') {
        $id = (int) ($data['id'] ?? 0);
        $name = trim((string) ($data['name'] ?? ''));
        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        $description = trim((string) ($data['description'] ?? ''));
        if ($name === '' || $code === '' || mb_strlen($name) > 80 || mb_strlen($code) > 20 || mb_strlen($description) > 255) {
            jsonResponse(false, 'Building name, code, and description must be valid.', null, 422);
        }
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE buildings SET name = :name, code = :code, description = :description WHERE id = :id');
            $stmt->execute([':name' => $name, ':code' => $code, ':description' => $description ?: null, ':id' => $id]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO buildings (name, code, description) VALUES (:name, :code, :description)');
            $stmt->execute([':name' => $name, ':code' => $code, ':description' => $description ?: null]);
        }
        jsonResponse(true, 'Building saved.');
    }

    if ($action === 'save_facility') {
        $id = (int) ($data['id'] ?? 0);
        $buildingId = (int) ($data['building_id'] ?? 0);
        $floor = trim((string) ($data['floor_label'] ?? ''));
        $type = (string) ($data['facility_type'] ?? '');
        $name = trim((string) ($data['name'] ?? ''));
        $code = strtoupper(trim((string) ($data['room_code'] ?? '')));
        $capacity = (int) ($data['capacity'] ?? 0);
        $description = trim((string) ($data['description'] ?? ''));
        $types = ['Computer Laboratory', 'Chemistry Laboratory', 'Physics Laboratory', 'TLE Laboratory', 'Library', 'Gymnasium', 'Classroom'];
        if ($buildingId <= 0 || $floor === '' || !in_array($type, $types, true) || $name === '' || $code === '' || $capacity < 1 || mb_strlen($floor) > 40 || mb_strlen($name) > 100 || mb_strlen($code) > 30 || mb_strlen($description) > 255) {
            jsonResponse(false, 'Complete all facility fields with valid values.', null, 422);
        }
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE facilities SET building_id = :building_id, floor_label = :floor, facility_type = :type, name = :name, room_code = :code, capacity = :capacity, description = :description WHERE id = :id');
            $stmt->execute([':building_id' => $buildingId, ':floor' => $floor, ':type' => $type, ':name' => $name, ':code' => $code, ':capacity' => $capacity, ':description' => $description ?: null, ':id' => $id]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO facilities (building_id, floor_label, facility_type, name, room_code, capacity, description) VALUES (:building_id, :floor, :type, :name, :code, :capacity, :description)');
            $stmt->execute([':building_id' => $buildingId, ':floor' => $floor, ':type' => $type, ':name' => $name, ':code' => $code, ':capacity' => $capacity, ':description' => $description ?: null]);
        }
        jsonResponse(true, 'Facility saved.');
    }

    if ($action === 'set_facility_active') {
        $id = (int) ($data['id'] ?? 0);
        $active = (int) ($data['is_active'] ?? 0) === 1 ? 1 : 0;
        if ($id <= 0) jsonResponse(false, 'A valid facility is required.', null, 422);
        $stmt = $pdo->prepare('UPDATE facilities SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active, ':id' => $id]);
        jsonResponse(true, $active ? 'Facility activated.' : 'Facility deactivated.');
    }

    if ($action === 'create_user') {
        $schoolId = trim((string) ($data['school_id'] ?? ''));
        $username = strtolower(trim((string) ($data['username'] ?? '')));
        $first = trim((string) ($data['first_name'] ?? ''));
        $last = trim((string) ($data['last_name'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $role = (string) ($data['role'] ?? 'requester');
        $department = trim((string) ($data['department'] ?? ''));
        if ($schoolId === '' || !preg_match('/^[a-z0-9._-]{3,40}$/', $username) || $first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ['requester', 'admin'], true) || mb_strlen($schoolId) > 30 || mb_strlen($first) > 60 || mb_strlen($last) > 60 || mb_strlen($department) > 80) {
            jsonResponse(false, 'Enter a valid username, school ID, name, email, role, and department.', null, 422);
        }
        $fullName = $first . ' ' . $last;
        $token = bin2hex(random_bytes(32));
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO users (school_id, username, first_name, last_name, full_name, email, password_hash, role, department) VALUES (:school_id, :username, :first, :last, :full_name, :email, :password_hash, :role, :department)');
        $stmt->execute([
            ':school_id' => $schoolId, ':username' => $username, ':first' => $first, ':last' => $last, ':full_name' => $fullName,
            ':email' => $email, ':password_hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
            ':role' => $role, ':department' => $department ?: null,
        ]);
        $userId = (int) $pdo->lastInsertId();
        $tokenStmt = $pdo->prepare('INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (:user_id, :token_hash, DATE_ADD(NOW(), INTERVAL 1 HOUR))');
        $tokenStmt->execute([':user_id' => $userId, ':token_hash' => hash('sha256', $token)]);
        if (!sendAccountLink($email, $fullName, $token, 'Set up your ReservEase account')) {
            $pdo->rollBack();
            jsonResponse(false, 'Account was not created because PHP mail could not send the setup link. Configure mail delivery and try again.', null, 503);
        }
        $pdo->commit();
        logUserEvent($pdo, $admin['user_id'], 'activity', 'Created Account', "Created {$role} account for {$email}");
        jsonResponse(true, 'Account created. A password setup link was emailed to the user.', null, 201);
    }

    if ($action === 'save_user') {
        $id = (int) ($data['id'] ?? 0);
        $schoolId = trim((string) ($data['school_id'] ?? ''));
        $username = strtolower(trim((string) ($data['username'] ?? '')));
        $first = trim((string) ($data['first_name'] ?? ''));
        $last = trim((string) ($data['last_name'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $role = (string) ($data['role'] ?? 'requester');
        $department = trim((string) ($data['department'] ?? ''));
        if ($id <= 0 || $schoolId === '' || !preg_match('/^[a-z0-9._-]{3,40}$/', $username) || $first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ['requester', 'admin'], true) || mb_strlen($schoolId) > 30 || mb_strlen($first) > 60 || mb_strlen($last) > 60 || mb_strlen($department) > 80) {
            jsonResponse(false, 'Enter a valid username, school ID, name, email, role, and department.', null, 422);
        }
        $current = $pdo->prepare('SELECT role FROM users WHERE id = :id AND is_active = 1');
        $current->execute([':id' => $id]);
        $currentRole = $current->fetchColumn();
        if ($currentRole === false) jsonResponse(false, 'Active user account not found.', null, 404);
        if ($id === $admin['user_id'] && $role !== 'admin') jsonResponse(false, 'You cannot remove administrator access from your own account.', null, 422);
        if ($currentRole === 'admin' && $role !== 'admin') {
            $activeAdmins = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
            if ($activeAdmins <= 1) jsonResponse(false, 'At least one active administrator must remain.', null, 422);
        }
        $stmt = $pdo->prepare('UPDATE users SET school_id = :school_id, username = :username, first_name = :first, last_name = :last, full_name = :full_name, email = :email, role = :role, department = :department WHERE id = :id');
        $stmt->execute([':school_id' => $schoolId, ':username' => $username, ':first' => $first, ':last' => $last, ':full_name' => $first . ' ' . $last, ':email' => $email, ':role' => $role, ':department' => $department ?: null, ':id' => $id]);
        logUserEvent($pdo, $admin['user_id'], 'activity', 'Updated Account', "Updated account #{$id}");
        jsonResponse(true, 'Account updated.');
    }

    if ($action === 'set_user_active') {
        $id = (int) ($data['id'] ?? 0);
        $active = (int) ($data['is_active'] ?? 0) === 1 ? 1 : 0;
        if ($id <= 0) jsonResponse(false, 'A valid user is required.', null, 422);
        if ($id === $admin['user_id'] && !$active) jsonResponse(false, 'You cannot deactivate your own account.', null, 422);
        if (!$active) {
            $stmt = $pdo->prepare("SELECT role FROM users WHERE id = :id AND is_active = 1");
            $stmt->execute([':id' => $id]);
            if ($stmt->fetchColumn() === 'admin') {
                $activeAdmins = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
                if ($activeAdmins <= 1) jsonResponse(false, 'At least one active administrator must remain.', null, 422);
            }
        }
        $stmt = $pdo->prepare('UPDATE users SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active, ':id' => $id]);
        logUserEvent($pdo, $admin['user_id'], 'activity', $active ? 'Activated Account' : 'Deactivated Account', "User #{$id}");
        jsonResponse(true, $active ? 'User activated.' : 'User deactivated.');
    }

    if ($action === 'save_hours') {
        $facilityId = (int) ($data['facility_id'] ?? 0);
        $weekday = (int) ($data['weekday'] ?? -1);
        $opens = normalizeTimeString((string) ($data['opens_at'] ?? ''));
        $closes = normalizeTimeString((string) ($data['closes_at'] ?? ''));
        $closed = !empty($data['closed']);
        $unrestricted = !empty($data['unrestricted']);
        if ($facilityId <= 0 || $weekday < 0 || $weekday > 6 || (!$closed && !$unrestricted && ($opens === null || $closes === null || $opens >= $closes))) {
            jsonResponse(false, 'Choose a facility and weekday and enter a valid opening window.', null, 422);
        }
        $pdo->beginTransaction();
        $facilityLock = $pdo->prepare('SELECT id FROM facilities WHERE id = :id LIMIT 1 FOR UPDATE');
        $facilityLock->execute([':id' => $facilityId]);
        if (!$facilityLock->fetch()) { $pdo->rollBack(); jsonResponse(false, 'Facility not found.', null, 404); }
        if ($unrestricted) {
            $stmt = $pdo->prepare('DELETE FROM facility_hours WHERE facility_id = :facility_id AND weekday = :weekday');
            $stmt->execute([':facility_id' => $facilityId, ':weekday' => $weekday]);
            $pdo->commit();
            jsonResponse(true, 'Operating-hours restriction removed for that weekday.');
        }
        $affected = $pdo->prepare(
            'SELECT id FROM reservations WHERE facility_id = :facility_id AND status = \'approved\'
             AND reservation_date >= CURDATE() AND DAYOFWEEK(reservation_date) - 1 = :weekday
             AND (:closed = 1 OR start_time < :opens OR end_time > :closes) LIMIT 1'
        );
        $affected->execute([':facility_id' => $facilityId, ':weekday' => $weekday, ':closed' => $closed ? 1 : 0, ':opens' => $opens ?? '00:00:00', ':closes' => $closes ?? '00:00:00']);
        if ($affected->fetch()) { $pdo->rollBack(); jsonResponse(false, 'These hours would invalidate an existing approved reservation. Resolve that booking first.', null, 409); }
        $stmt = $pdo->prepare('INSERT INTO facility_hours (facility_id, weekday, opens_at, closes_at, is_closed) VALUES (:facility_id, :weekday, :opens, :closes, :is_closed) ON DUPLICATE KEY UPDATE opens_at = VALUES(opens_at), closes_at = VALUES(closes_at), is_closed = VALUES(is_closed)');
        $stmt->execute([':facility_id' => $facilityId, ':weekday' => $weekday, ':opens' => $closed ? '00:00:00' : $opens, ':closes' => $closed ? '00:00:01' : $closes, ':is_closed' => $closed ? 1 : 0]);
        $pdo->commit();
        jsonResponse(true, $closed ? 'Facility marked closed for that weekday.' : 'Operating hours saved.');
    }

    if ($action === 'create_block') {
        $facilityId = (int) ($data['facility_id'] ?? 0);
        $start = str_replace('T', ' ', trim((string) ($data['starts_at'] ?? '')));
        $end = str_replace('T', ' ', trim((string) ($data['ends_at'] ?? '')));
        $reason = trim((string) ($data['reason'] ?? ''));
        $startDate = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $start);
        $endDate = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $end);
        if ($facilityId <= 0 || !$startDate || !$endDate || $startDate->format('Y-m-d H:i') !== $start || $endDate->format('Y-m-d H:i') !== $end || $startDate < new DateTimeImmutable('now') || $startDate >= $endDate || $reason === '' || mb_strlen($reason) > 255) {
            jsonResponse(false, 'Enter a future closure interval and a reason.', null, 422);
        }
        $pdo->beginTransaction();
        $facilityLock = $pdo->prepare('SELECT id FROM facilities WHERE id = :id AND is_active = 1 LIMIT 1 FOR UPDATE');
        $facilityLock->execute([':id' => $facilityId]);
        if (!$facilityLock->fetch()) { $pdo->rollBack(); jsonResponse(false, 'Facility not found or inactive.', null, 404); }
        $duplicateBlock = $pdo->prepare('SELECT id FROM facility_blocks WHERE facility_id = :facility_id AND starts_at < :ends_at AND ends_at > :starts_at LIMIT 1');
        $duplicateBlock->execute([':facility_id' => $facilityId, ':ends_at' => $endDate->format('Y-m-d H:i:s'), ':starts_at' => $startDate->format('Y-m-d H:i:s')]);
        if ($duplicateBlock->fetch()) { $pdo->rollBack(); jsonResponse(false, 'This time overlaps an existing maintenance or closure schedule.', null, 409); }
        $conflict = $pdo->prepare(
            'SELECT id FROM reservations WHERE facility_id = :facility_id AND status = \'approved\'
             AND TIMESTAMP(reservation_date, start_time) < :ends_at
             AND TIMESTAMP(reservation_date, end_time) > :starts_at LIMIT 1'
        );
        $conflict->execute([':facility_id' => $facilityId, ':ends_at' => $endDate->format('Y-m-d H:i:s'), ':starts_at' => $startDate->format('Y-m-d H:i:s')]);
        if ($conflict->fetch()) { $pdo->rollBack(); jsonResponse(false, 'This closure overlaps an approved reservation. Resolve that booking first.', null, 409); }
        $stmt = $pdo->prepare('INSERT INTO facility_blocks (facility_id, starts_at, ends_at, reason, created_by) VALUES (:facility_id, :starts_at, :ends_at, :reason, :created_by)');
        $stmt->execute([':facility_id' => $facilityId, ':starts_at' => $startDate->format('Y-m-d H:i:s'), ':ends_at' => $endDate->format('Y-m-d H:i:s'), ':reason' => $reason, ':created_by' => $admin['user_id']]);
        $pdo->commit();
        jsonResponse(true, 'Closure or maintenance window added.');
    }

    if ($action === 'delete_block') {
        $stmt = $pdo->prepare('DELETE FROM facility_blocks WHERE id = :id');
        $stmt->execute([':id' => (int) ($data['id'] ?? 0)]);
        jsonResponse(true, 'Closure removed.');
    }

    jsonResponse(false, 'Unknown management action.', null, 422);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ((string) $e->getCode() === '23000') jsonResponse(false, 'That username, email, school ID, room code, building code, or building name is already in use.', null, 409);
    error_log('Admin management operation failed: ' . $e->getMessage());
    jsonResponse(false, 'Unable to save management changes.', null, 500);
}

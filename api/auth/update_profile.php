<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/response.php';

requirePostMethod();
$authUser = requireAuth();
verifyCsrfToken();

$input      = getJsonInput();
$firstName  = trim((string) ($input['first_name'] ?? ''));
$middleName = trim((string) ($input['middle_name'] ?? ''));
$lastName   = trim((string) ($input['last_name'] ?? ''));
$department = trim((string) ($input['department'] ?? ''));

if ($firstName === '' || $lastName === '') {
    jsonResponse(false, 'First name and last name are required.', null, 422);
}

if (mb_strlen($firstName) > 60 || mb_strlen($middleName) > 60 || mb_strlen($lastName) > 60) {
    jsonResponse(false, 'Name fields must not exceed 60 characters.', null, 422);
}

if (mb_strlen($department) > 80) {
    jsonResponse(false, 'Department must not exceed 80 characters.', null, 422);
}

$nameParts = array_filter([$firstName, $middleName, $lastName], static fn(string $p): bool => $p !== '');
$fullName  = implode(' ', $nameParts);

$pdo = getDBConnection();
ensureUserSettingsSchema($pdo);

$stmt = $pdo->prepare(
    'UPDATE users
     SET first_name = :first_name,
         middle_name = :middle_name,
         last_name = :last_name,
         full_name = :full_name,
         department = :department
     WHERE id = :id'
);
$stmt->execute([
    ':first_name'  => $firstName,
    ':middle_name' => $middleName !== '' ? $middleName : null,
    ':last_name'   => $lastName,
    ':full_name'   => $fullName,
    ':department'  => $department !== '' ? $department : null,
    ':id'          => $authUser['user_id'],
]);

$_SESSION['first_name']  = $firstName;
$_SESSION['middle_name'] = $middleName;
$_SESSION['last_name']   = $lastName;
$_SESSION['full_name']   = $fullName;
$_SESSION['department']  = $department;

logUserEvent($pdo, $authUser['user_id'], 'security', 'Profile Updated', "Updated name to {$fullName}");

jsonResponse(true, 'Profile updated successfully.', [
    'first_name'  => $firstName,
    'middle_name' => $middleName,
    'last_name'   => $lastName,
    'full_name'   => $fullName,
    'department'  => $department,
]);

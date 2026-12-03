<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/response.php';

requireGetMethod();
$authUser = requireAuth();

jsonResponse(true, 'Active session.', [
    'user' => [
        'id'         => $authUser['user_id'],
        'school_id'  => $_SESSION['school_id'] ?? '',
        'username'   => $_SESSION['username'] ?? '',
        'full_name'  => $authUser['full_name'],
        'email'      => $_SESSION['email'] ?? '',
        'role'       => $authUser['role'],
        'department' => $_SESSION['department'] ?? '',
    ],
    'csrf_token' => generateCsrfToken(),
]);

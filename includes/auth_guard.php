<?php
declare(strict_types=1);

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();
    }
}

function requireAuth(string $requiredRole = ''): array
{
    startSecureSession();

    if (empty($_SESSION['user_id'])) {
        if (str_contains($_SERVER['REQUEST_URI'], '/api/')) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Unauthorized. Please log in.']);
            exit;
        }
        header('Location: index.php');
        exit;
    }

    if ($requiredRole !== '' && ($_SESSION['role'] ?? '') !== $requiredRole) {
        if (str_contains($_SERVER['REQUEST_URI'], '/api/')) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Forbidden: Insufficient permissions.']);
            exit;
        }
        header('Location: dashboard.php');
        exit;
    }

    return [
        'user_id'   => (int) $_SESSION['user_id'],
        'role'      => $_SESSION['role'],
        'full_name' => $_SESSION['full_name'],
    ];
}
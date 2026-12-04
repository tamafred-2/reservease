<?php
declare(strict_types=1);

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        // Load .env locally and read Vercel's process environment before selecting
        // a session backend. Vercel instances do not share their local session files.
        require_once __DIR__ . '/../config/database.php';
        $sessionStore = getenv('SESSION_STORE') ?: ($_ENV['SESSION_STORE'] ?? 'file');

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => (isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);

        if ($sessionStore === 'database') {
            require_once __DIR__ . '/database_session_handler.php';
            session_set_save_handler(new DatabaseSessionHandler(getDBConnection()), true);
        }

        session_start();
    }
}

/** Release the database-backed session lock once a read-only API has its user context. */
function closeSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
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

    $authenticatedAt = (int) ($_SESSION['authenticated_at'] ?? time());
    if (time() - $authenticatedAt > 43200) {
        $_SESSION = [];
        session_destroy();
        if (str_contains($_SERVER['REQUEST_URI'], '/api/')) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
        } else {
            header('Location: index.php');
        }
        exit;
    }

    // Re-check account status and role so deactivated accounts lose access immediately.
    require_once __DIR__ . '/../config/database.php';
    try {
        $stmt = getDBConnection()->prepare('SELECT role, full_name, email, school_id, username, department, avatar_mime, is_active FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $_SESSION['user_id']]);
        $account = $stmt->fetch();
    } catch (Throwable $e) {
        error_log('Authentication account check failed: ' . $e->getMessage());
        http_response_code(503);
        if (str_contains($_SERVER['REQUEST_URI'], '/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Account verification is temporarily unavailable.']);
        } else {
            echo 'Account verification is temporarily unavailable.';
        }
        exit;
    }
    if (!$account || (int) $account['is_active'] !== 1) {
        $_SESSION = [];
        session_destroy();
        if (str_contains($_SERVER['REQUEST_URI'], '/api/')) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Account is inactive. Please contact an administrator.']);
        } else {
            header('Location: index.php');
        }
        exit;
    }
    $_SESSION['role'] = $account['role'];
    $_SESSION['full_name'] = $account['full_name'];
    $_SESSION['email'] = $account['email'];
    $_SESSION['school_id'] = $account['school_id'];
    $_SESSION['username'] = $account['username'] ?? '';
    $_SESSION['department'] = $account['department'];
    $_SESSION['avatar_available'] = !empty($account['avatar_mime']);
    $_SESSION['avatar_version'] = (int) ($_SESSION['avatar_version'] ?? time());
    $_SESSION['authenticated_at'] = $authenticatedAt;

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

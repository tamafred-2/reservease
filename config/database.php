<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

// Simple .env loader for zero-dependency PHP setups
$envPath = __DIR__ . '/../.env';
if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $_ENV[trim($key)] = trim($value);
    }
}

function getDBConnection(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $env = static function (string $key, string $default): string {
            $value = getenv($key);
            if ($value !== false) {
                return $value;
            }
            return $_ENV[$key] ?? $default;
        };

        $host = $env('DB_HOST', '127.0.0.1');
        $port = $env('DB_PORT', '3306');
        $db   = $env('DB_NAME', 'reservease_db');
        $user = $env('DB_USER', 'root');
        $pass = $env('DB_PASS', '');

        $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        // TiDB Cloud public endpoints require TLS. FrankenPHP's Alpine image
        // provides the system CA bundle at /etc/ssl/cert.pem.
        $caPath = $env('DB_SSL_CA', '/etc/ssl/cert.pem');
        if (is_readable($caPath)) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = $caPath;
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }

        try {
            $pdo = new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Internal database connection error.']);
            exit;
        }
    }

    return $pdo;
}

<?php
declare(strict_types=1);

/**
 * Send a standardized JSON response and terminate execution.
 */
function jsonResponse(bool $success, string $message, mixed $data = null, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    $payload = [
        'success' => $success,
        'message' => $message,
        'data'    => $data,
    ];
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Enforce HTTP POST method on state-changing endpoints.
 */
function requirePostMethod(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        jsonResponse(false, 'Method not allowed. Use POST.', null, 405);
    }
}

/**
 * Enforce HTTP GET method on read endpoints.
 */
function requireGetMethod(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        jsonResponse(false, 'Method not allowed. Use GET.', null, 405);
    }
}

/**
 * Parse JSON request body safely.
 */
function getJsonInput(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        jsonResponse(false, 'Invalid JSON payload.', null, 400);
    }
    return $decoded;
}

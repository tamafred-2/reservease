<?php
declare(strict_types=1);

/** Return true when this request is running in a Vercel deployment. */
function isVercelDeployment(): bool
{
    return getenv('VERCEL') === '1' || getenv('VERCEL_URL') !== false;
}

/**
 * Resolve the visitor IP from Vercel's trusted forwarded header in production.
 * Never trust client-supplied forwarding headers in local or non-Vercel hosting.
 */
function getClientIpAddress(): ?string
{
    if (isVercelDeployment()) {
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_VERCEL_FORWARDED_FOR', 'HTTP_X_REAL_IP'] as $header) {
            $forwarded = trim((string) ($_SERVER[$header] ?? ''));
            if ($forwarded !== '') {
                foreach (explode(',', $forwarded) as $candidate) {
                    $candidate = trim($candidate);
                    if (filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                        return $candidate;
                    }
                }
            }
        }

        // Vercel may not provide the public address for every request path.
        // In that case, do not mistake the container's REMOTE_ADDR for the visitor.
        return null;
    }

    $remoteAddress = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    return filter_var($remoteAddress, FILTER_VALIDATE_IP) !== false ? $remoteAddress : null;
}

/** Return only a privacy-masked address and any context needed by the activity view. */
function formatActivityAddress(?string $address): array
{
    if ($address === null || trim($address) === '') {
        return ['address' => null, 'note' => null];
    }

    $address = trim($address);
    if (in_array(strtolower($address), ['::1', '127.0.0.1', '::ffff:127.0.0.1'], true)) {
        return isVercelDeployment()
            ? ['address' => 'Unavailable (server loopback)', 'note' => 'This older activity recorded the deployment server address instead of the visitor address.']
            : ['address' => 'Local device (localhost)', 'note' => 'This is the local loopback address from the development server.'];
    }

    if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
        $octets = explode('.', $address);
        return ['address' => $octets[0] . '.' . $octets[1] . '.xxx.xxx (masked)', 'note' => null];
    }

    if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
        $packed = inet_pton($address);
        $groups = $packed === false ? false : unpack('n*', $packed);
        if (is_array($groups)) {
            $prefix = implode(':', array_map(static fn (int $group): string => dechex($group), array_slice(array_values($groups), 0, 2)));
            return ['address' => $prefix . ':… (masked)', 'note' => null];
        }
    }

    return ['address' => 'Address recorded (masked)', 'note' => null];
}

/**
 * Ensure users table has first/middle/last name columns and user_logs exists.
 * Safe for databases imported before settings/profile fields were added.
 */
function ensureUserSettingsSchema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $colCheck = $pdo->query("SHOW COLUMNS FROM users LIKE 'first_name'")->fetch();
        if (!$colCheck) {
            $pdo->exec(
                "ALTER TABLE users
                 ADD COLUMN first_name VARCHAR(60) NOT NULL DEFAULT '' AFTER school_id,
                 ADD COLUMN middle_name VARCHAR(60) DEFAULT NULL AFTER first_name,
                 ADD COLUMN last_name VARCHAR(60) NOT NULL DEFAULT '' AFTER middle_name"
            );
            $pdo->exec(
                "UPDATE users
                 SET first_name = SUBSTRING_INDEX(full_name, ' ', 1),
                     last_name = IF(LOCATE(' ', full_name) > 0, SUBSTRING_INDEX(full_name, ' ', -1), '')
                 WHERE first_name = ''"
            );
        }

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS user_logs (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                category ENUM('security', 'activity') NOT NULL,
                action VARCHAR(80) NOT NULL,
                details VARCHAR(255) DEFAULT NULL,
                ip_address VARCHAR(45) DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_user_logs_user
                    FOREIGN KEY (user_id) REFERENCES users(id)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                INDEX idx_user_logs_lookup (user_id, category, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
        error_log('Schema sync skipped: ' . $e->getMessage());
    }
}

/**
 * Record a security or activity event for a user.
 * Fails silently if the log table is not yet migrated so core flows never break.
 */
function logUserEvent(PDO $pdo, int $userId, string $category, string $action, string $details = ''): void
{
    if (!in_array($category, ['security', 'activity'], true)) {
        return;
    }

    $ip = getClientIpAddress();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO user_logs (user_id, category, action, details, ip_address)
             VALUES (:user_id, :category, :action, :details, :ip_address)'
        );
        $stmt->execute([
            ':user_id'    => $userId,
            ':category'   => $category,
            ':action'     => mb_substr($action, 0, 80),
            ':details'    => $details !== '' ? mb_substr($details, 0, 255) : null,
            ':ip_address' => $ip !== null ? mb_substr($ip, 0, 45) : null,
        ]);
    } catch (Throwable $e) {
        error_log('User log insert skipped: ' . $e->getMessage());
    }
}

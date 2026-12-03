<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';
$migrationPath = __DIR__ . '/migrations/2026_12_feature_completion.sql';
$sql = file_get_contents($migrationPath);
if ($sql === false) {
    fwrite(STDERR, "Could not read feature migration.\n");
    exit(1);
}
$sql = preg_replace('/^--.*$/m', '', $sql) ?? $sql;
$sql = preg_replace('/^USE\s+reservease_db\s*;/im', '', $sql) ?? $sql;

try {
    $pdo = getDBConnection();
    $cancelledAtColumn = $pdo->query("SHOW COLUMNS FROM reservations LIKE 'cancelled_at'")->fetch();
    $passTokenColumn = $pdo->query("SHOW COLUMNS FROM reservations LIKE 'pass_token'")->fetch();
    $avatarMimeColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'avatar_mime'")->fetch();
    $avatarDataColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'avatar_data'")->fetch();
    $usernameColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'username'")->fetch();
    foreach (explode(';', $sql) as $statement) {
        $statement = trim($statement);
        if ($statement === '') continue;
        if ($cancelledAtColumn && preg_match('/^ALTER\s+TABLE\s+reservations\s+ADD\s+COLUMN\s+cancelled_at\b/i', $statement)) {
            continue;
        }
        if ($passTokenColumn && preg_match('/^ALTER\s+TABLE\s+reservations\s+ADD\s+COLUMN\s+pass_token\b/i', $statement)) continue;
        if ($avatarMimeColumn && preg_match('/^ALTER\s+TABLE\s+users\s+ADD\s+COLUMN\s+avatar_mime\b/i', $statement)) continue;
        if ($avatarDataColumn && preg_match('/^ALTER\s+TABLE\s+users\s+ADD\s+COLUMN\s+avatar_data\b/i', $statement)) continue;
        if ($usernameColumn && preg_match('/^ALTER\s+TABLE\s+users\s+ADD\s+COLUMN\s+username\b/i', $statement)) continue;
        $pdo->exec($statement);
    }
    $legacyPasses = $pdo->query("SELECT id FROM reservations WHERE status IN ('approved', 'completed') AND pass_token IS NULL")->fetchAll(PDO::FETCH_COLUMN);
    $backfillPass = $pdo->prepare('UPDATE reservations SET pass_token = :token WHERE id = :id AND pass_token IS NULL');
    foreach ($legacyPasses as $reservationId) {
        $backfillPass->execute([':token' => bin2hex(random_bytes(32)), ':id' => $reservationId]);
    }
    fwrite(STDOUT, "Feature migration applied.\n");
} catch (Throwable $e) {
    error_log('Feature migration failed: ' . $e->getMessage());
    fwrite(STDERR, "Feature migration failed. Check the database error log.\n");
    exit(1);
}

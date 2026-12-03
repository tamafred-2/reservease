<?php
declare(strict_types=1);

/**
 * Shared PHP session storage for serverless/container deployments.
 * A TiDB advisory lock serializes requests using the same session ID.
 */
final class DatabaseSessionHandler implements SessionHandlerInterface
{
    private string $lockName = '';
    private bool $lockAcquired = false;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        if (!$this->lockAcquired) {
            return true;
        }

        try {
            $statement = $this->pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $statement->execute([':lock_name' => $this->lockName]);
        } catch (Throwable $e) {
            error_log('Could not release database session lock: ' . $e->getMessage());
            return false;
        } finally {
            $this->lockAcquired = false;
        }

        return true;
    }

    public function read(string $id): string|false
    {
        try {
            // TiDB lock names are limited to 64 characters.
            $this->lockName = 'reservease_' . substr(hash('sha256', $id), 0, 53);
            $lock = $this->pdo->prepare('SELECT GET_LOCK(:lock_name, 5)');
            $lock->execute([':lock_name' => $this->lockName]);
            if ((int) $lock->fetchColumn() !== 1) {
                return false;
            }
            $this->lockAcquired = true;

            $statement = $this->pdo->prepare(
                'SELECT session_data FROM php_sessions WHERE session_id = :session_id AND expires_at > UTC_TIMESTAMP() LIMIT 1'
            );
            $statement->execute([':session_id' => $id]);
            $data = $statement->fetchColumn();

            return $data === false ? '' : (string) $data;
        } catch (Throwable $e) {
            error_log('Could not read database session: ' . $e->getMessage());
            return false;
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            $lifetime = max(1, (int) ini_get('session.gc_maxlifetime'));
            $expiresAt = gmdate('Y-m-d H:i:s', time() + $lifetime);
            $statement = $this->pdo->prepare(
                'INSERT INTO php_sessions (session_id, session_data, expires_at)
                 VALUES (:session_id, :session_data, :expires_at)
                 ON DUPLICATE KEY UPDATE session_data = VALUES(session_data), expires_at = VALUES(expires_at)'
            );
            $statement->bindValue(':session_id', $id, PDO::PARAM_STR);
            $statement->bindValue(':session_data', $data, PDO::PARAM_LOB);
            $statement->bindValue(':expires_at', $expiresAt, PDO::PARAM_STR);
            return $statement->execute();
        } catch (Throwable $e) {
            error_log('Could not write database session: ' . $e->getMessage());
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            $statement = $this->pdo->prepare('DELETE FROM php_sessions WHERE session_id = :session_id');
            return $statement->execute([':session_id' => $id]);
        } catch (Throwable $e) {
            error_log('Could not destroy database session: ' . $e->getMessage());
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $statement = $this->pdo->prepare('DELETE FROM php_sessions WHERE expires_at <= UTC_TIMESTAMP()');
            $statement->execute();
            return $statement->rowCount();
        } catch (Throwable $e) {
            error_log('Could not clean expired database sessions: ' . $e->getMessage());
            return false;
        }
    }
}

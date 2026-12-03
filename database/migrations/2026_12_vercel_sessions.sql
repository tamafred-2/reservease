CREATE TABLE IF NOT EXISTS php_sessions (
    session_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    session_data MEDIUMBLOB NOT NULL,
    expires_at DATETIME NOT NULL,
    INDEX idx_php_sessions_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

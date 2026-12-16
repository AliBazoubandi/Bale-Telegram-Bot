-- Migration: add delivery retry tracking to message_logs.
SET NAMES utf8mb4;

SET @status_type = (
    SELECT COLUMN_TYPE
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'message_logs'
      AND COLUMN_NAME = 'status'
);
SET @sql_status = IF(
    @status_type IS NOT NULL AND LOCATE('retrying', @status_type) = 0,
    'ALTER TABLE message_logs MODIFY COLUMN status ENUM(''sent'', ''failed'', ''retrying'') NOT NULL',
    'SELECT 1'
);
PREPARE stmt_status FROM @sql_status;
EXECUTE stmt_status;
DEALLOCATE PREPARE stmt_status;

SET @col_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'message_logs'
      AND COLUMN_NAME = 'retry_count'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE message_logs ADD COLUMN retry_count TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER error_message',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'message_logs'
      AND COLUMN_NAME = 'retry_at'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE message_logs ADD COLUMN retry_at DATETIME NULL AFTER retry_count',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'message_logs'
      AND COLUMN_NAME = 'retry_started_at'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE message_logs ADD COLUMN retry_started_at DATETIME NULL AFTER retry_at',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @index_exists = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'message_logs'
      AND INDEX_NAME = 'idx_message_retry'
);
SET @sql = IF(@index_exists = 0,
    'CREATE INDEX idx_message_retry ON message_logs (status, retry_at)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Migration 012: Add settlement adjustment column to customers

START TRANSACTION;

SET @has_settlement_adjustment := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'customers'
      AND COLUMN_NAME = 'settlement_adjustment'
);

SET @add_settlement_adjustment_sql := IF(
    @has_settlement_adjustment = 0,
    'ALTER TABLE customers ADD COLUMN settlement_adjustment BIGINT NOT NULL DEFAULT 0 AFTER total_amount',
    'SELECT 1'
);

PREPARE stmt FROM @add_settlement_adjustment_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

COMMIT;


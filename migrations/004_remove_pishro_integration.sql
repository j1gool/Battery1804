-- Migration 004: Remove legacy Pishro integration artifacts
-- Run this once to clean up unused tables and columns.

START TRANSACTION;

-- Drop customer sync flags table if it exists
DROP TABLE IF EXISTS customer_sync_flags;

-- Drop cached product table if it exists
DROP TABLE IF EXISTS pishro_products_cache;

SET @drop_column_sql := (
    SELECT IF(
        EXISTS(
            SELECT 1
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'customers'
              AND COLUMN_NAME = 'pishro_invoice_id'
        ),
        'ALTER TABLE customers DROP COLUMN pishro_invoice_id',
        'SELECT 1'
    )
);

PREPARE stmt FROM @drop_column_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

COMMIT;


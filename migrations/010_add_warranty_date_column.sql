-- Migration 010: Ensure warranty_date column exists on customers
-- Adds the column if it is missing (some environments skipped earlier schema updates)

START TRANSACTION;

SET @warranty_col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'customers'
      AND COLUMN_NAME = 'warranty_date'
);

SET @add_warranty_col_sql := IF(
    @warranty_col_exists = 0,
    'ALTER TABLE customers ADD COLUMN warranty_date DATE NULL AFTER purchase_date',
    'SELECT 1'
);

PREPARE stmt FROM @add_warranty_col_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

COMMIT;


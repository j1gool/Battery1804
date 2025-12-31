-- Migration 011: Ensure customer_items and customer_used_batteries schema is up to date
-- Adds warranty_date column, drops legacy warranty_months, and ensures rate_per_amp exists

START TRANSACTION;

-- customer_items: add warranty_date if missing
SET @customer_items_has_warranty_date := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'customer_items'
      AND COLUMN_NAME = 'warranty_date'
);

SET @add_warranty_date_sql := IF(
    @customer_items_has_warranty_date = 0,
    'ALTER TABLE customer_items ADD COLUMN warranty_date VARCHAR(50) NULL AFTER ampere',
    'SELECT 1'
);
PREPARE stmt FROM @add_warranty_date_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- customer_items: drop old warranty_months column if still present
SET @customer_items_has_warranty_months := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'customer_items'
      AND COLUMN_NAME = 'warranty_months'
);

SET @drop_warranty_months_sql := IF(
    @customer_items_has_warranty_months = 1,
    'ALTER TABLE customer_items DROP COLUMN warranty_months',
    'SELECT 1'
);
PREPARE stmt FROM @drop_warranty_months_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- customer_used_batteries: ensure rate_per_amp column exists
SET @used_batteries_has_rate := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'customer_used_batteries'
      AND COLUMN_NAME = 'rate_per_amp'
);

SET @add_rate_per_amp_sql := IF(
    @used_batteries_has_rate = 0,
    'ALTER TABLE customer_used_batteries ADD COLUMN rate_per_amp BIGINT NULL DEFAULT 0 AFTER ampere',
    'SELECT 1'
);
PREPARE stmt FROM @add_rate_per_amp_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

COMMIT;


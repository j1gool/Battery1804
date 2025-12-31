-- Ensure invoices table has exported_at column and index
SET @schema := DATABASE();

SET @column_exists := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @schema
      AND TABLE_NAME = 'invoices'
      AND COLUMN_NAME = 'exported_at'
);

SET @sql := IF(
    @column_exists = 0,
    'ALTER TABLE invoices ADD COLUMN exported_at DATETIME NULL AFTER accountant_seen',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @index_exists := (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = @schema
      AND TABLE_NAME = 'invoices'
      AND INDEX_NAME = 'idx_invoices_exported'
);

SET @sql := IF(
    @index_exists = 0,
    'CREATE INDEX idx_invoices_exported ON invoices (exported_at)',
    'SELECT 1'
);

PREPARE stmt2 FROM @sql;
EXECUTE stmt2;
DEALLOCATE PREPARE stmt2;


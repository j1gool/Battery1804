START TRANSACTION;

SET @has_item_index := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'invoices'
      AND COLUMN_NAME = 'item_index'
);
SET @sql_add_item_index := IF(
    @has_item_index = 0,
    'ALTER TABLE invoices ADD COLUMN item_index INT UNSIGNED NOT NULL DEFAULT 1 AFTER customer_id',
    'SELECT 1'
);
PREPARE stmt FROM @sql_add_item_index;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_fk := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND CONSTRAINT_NAME = 'fk_invoices_customer'
      AND TABLE_NAME = 'invoices'
);
SET @sql_drop_fk := IF(
    @has_fk > 0,
    'ALTER TABLE invoices DROP FOREIGN KEY fk_invoices_customer',
    'SELECT 1'
);
PREPARE stmt FROM @sql_drop_fk;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_old_idx := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'invoices'
      AND INDEX_NAME = 'uk_invoices_customer'
);
SET @sql_drop_old_idx := IF(
    @has_old_idx > 0,
    'ALTER TABLE invoices DROP INDEX uk_invoices_customer',
    'SELECT 1'
);
PREPARE stmt FROM @sql_drop_old_idx;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_num_idx := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'invoices'
      AND INDEX_NAME = 'uk_invoices_number'
);
SET @sql_drop_num_idx := IF(
    @has_num_idx > 0,
    'ALTER TABLE invoices DROP INDEX uk_invoices_number',
    'SELECT 1'
);
PREPARE stmt FROM @sql_drop_num_idx;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_new_idx := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'invoices'
      AND INDEX_NAME = 'uk_invoices_customer_item'
);
SET @sql_create_new_idx := IF(
    @has_new_idx = 0,
    'CREATE UNIQUE INDEX uk_invoices_customer_item ON invoices (customer_id, item_index)',
    'SELECT 1'
);
PREPARE stmt FROM @sql_create_new_idx;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_invoice_idx := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'invoices'
      AND INDEX_NAME = 'idx_invoices_invoice_number'
);
SET @sql_create_invoice_idx := IF(
    @has_invoice_idx = 0,
    'CREATE INDEX idx_invoices_invoice_number ON invoices (invoice_number)',
    'SELECT 1'
);
PREPARE stmt FROM @sql_create_invoice_idx;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_fk_after := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND CONSTRAINT_NAME = 'fk_invoices_customer'
      AND TABLE_NAME = 'invoices'
);
SET @sql_add_fk := IF(
    @has_fk_after = 0,
    'ALTER TABLE invoices ADD CONSTRAINT fk_invoices_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE',
    'SELECT 1'
);
PREPARE stmt FROM @sql_add_fk;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

COMMIT;


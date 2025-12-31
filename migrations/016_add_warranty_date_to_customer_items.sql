SET @schema := DATABASE();

-- Ensure table exists before altering
SET @table_exists := (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = @schema
      AND TABLE_NAME = 'customer_items'
);

SET @sql := IF(
    @table_exists = 0,
    'CREATE TABLE customer_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        customer_id INT NOT NULL,
        item_name VARCHAR(255) NOT NULL,
        ampere VARCHAR(50) NULL,
        warranty_date VARCHAR(50) NULL,
        serial_number VARCHAR(255) NULL,
        price BIGINT NOT NULL DEFAULT 0,
        quantity INT NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_customer_items_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
        INDEX idx_customer_items_customer (customer_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Ensure customer_used_batteries table exists as well
SET @used_exists := (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = @schema
      AND TABLE_NAME = 'customer_used_batteries'
);

SET @sql := IF(
    @used_exists = 0,
    'CREATE TABLE customer_used_batteries (
        id INT AUTO_INCREMENT PRIMARY KEY,
        customer_id INT NOT NULL,
        ampere VARCHAR(50) NULL,
        price BIGINT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_used_batteries_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
        INDEX idx_used_batteries_customer (customer_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    'SELECT 1'
);

PREPARE stmt_used FROM @sql;
EXECUTE stmt_used;
DEALLOCATE PREPARE stmt_used;

-- Ensure warranty_date column exists
SET @has_warranty_date := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @schema
      AND TABLE_NAME = 'customer_items'
      AND COLUMN_NAME = 'warranty_date'
);

SET @sql := IF(
    @has_warranty_date = 0,
    'ALTER TABLE customer_items ADD COLUMN warranty_date VARCHAR(50) NULL AFTER ampere',
    'SELECT 1'
);

PREPARE stmt2 FROM @sql;
EXECUTE stmt2;
DEALLOCATE PREPARE stmt2;

-- Drop legacy warranty_months if it still exists
SET @has_warranty_months := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @schema
      AND TABLE_NAME = 'customer_items'
      AND COLUMN_NAME = 'warranty_months'
);

SET @sql := IF(
    @has_warranty_months = 1,
    'ALTER TABLE customer_items DROP COLUMN warranty_months',
    'SELECT 1'
);

PREPARE stmt3 FROM @sql;
EXECUTE stmt3;
DEALLOCATE PREPARE stmt3;


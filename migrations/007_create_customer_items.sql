-- Migration 007: Introduce customer_items and customer_used_batteries tables
-- Supports storing multiple products and multiple used batteries per invoice

START TRANSACTION;

CREATE TABLE IF NOT EXISTS customer_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    item_name VARCHAR(255) NOT NULL,
    ampere VARCHAR(50) NULL,
    warranty_months INT NULL,
    serial_number VARCHAR(255) NULL,
    price BIGINT NOT NULL DEFAULT 0,
    quantity INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_customer_items_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    INDEX idx_customer_items_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_used_batteries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    ampere VARCHAR(50) NULL,
    price BIGINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_used_batteries_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    INDEX idx_used_batteries_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill existing single-product data so legacy invoices continue to render
INSERT INTO customer_items (customer_id, item_name, ampere, warranty_months, serial_number, price, quantity)
SELECT
    id AS customer_id,
    COALESCE(NULLIF(new_battery_type, ''), 'بدون عنوان') AS item_name,
    NULLIF(new_battery_ampere, '') AS ampere,
    NULL AS warranty_months,
    NULLIF(battery_serial_number, '') AS serial_number,
    GREATEST(COALESCE(total_amount, 0) - COALESCE(discount_amount, 0), 0) AS price,
    1 AS quantity
FROM customers
WHERE (new_battery_ampere IS NOT NULL AND new_battery_ampere <> '')
   OR (new_battery_type IS NOT NULL AND new_battery_type <> '')
ON DUPLICATE KEY UPDATE
    item_name = VALUES(item_name),
    ampere = VALUES(ampere),
    serial_number = VALUES(serial_number),
    price = VALUES(price);

INSERT INTO customer_used_batteries (customer_id, ampere, price)
SELECT
    id AS customer_id,
    NULLIF(used_battery_ampere, '') AS ampere,
    0 AS price
FROM customers
WHERE used_battery_received = 1
  AND (used_battery_ampere IS NOT NULL AND used_battery_ampere <> '')
ON DUPLICATE KEY UPDATE
    ampere = VALUES(ampere),
    price = VALUES(price);

COMMIT;


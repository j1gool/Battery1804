DROP TABLE IF EXISTS invoices;

CREATE TABLE IF NOT EXISTS invoices (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT NOT NULL,
    invoice_number VARCHAR(100) NULL,
    customer_name VARCHAR(255) NOT NULL,
    phone VARCHAR(32) NOT NULL,
    battery_new_amps VARCHAR(50) NULL,
    battery_old_amps VARCHAR(50) NULL,
    battery_old_price BIGINT DEFAULT 0,
    date_gregorian DATE NOT NULL,
    payment_cash BIGINT DEFAULT 0,
    payment_card_to_card BIGINT DEFAULT 0,
    payment_pos BIGINT DEFAULT 0,
    payment_cheque_sayadi VARCHAR(255) NULL,
    payment_credit_note TEXT NULL,
    status ENUM('paid', 'pending', 'cancelled') NOT NULL DEFAULT 'pending',
    accountant_seen TINYINT(1) NOT NULL DEFAULT 0,
    exported_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_invoices_customer (customer_id),
    UNIQUE KEY uk_invoices_number (invoice_number),
    KEY idx_invoices_date (date_gregorian),
    KEY idx_invoices_status (status),
    KEY idx_invoices_exported (exported_at),
    KEY idx_invoices_seen (accountant_seen),
    CONSTRAINT fk_invoices_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS job_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_type VARCHAR(100) NOT NULL,
    run_at DATETIME NOT NULL,
    status VARCHAR(50) NOT NULL,
    message TEXT NULL,
    file_path VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_job_logs_type (job_type),
    KEY idx_job_logs_status (status),
    KEY idx_job_logs_run_at (run_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


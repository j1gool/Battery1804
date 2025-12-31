ALTER TABLE invoices
    ADD COLUMN source CHAR(1) NOT NULL DEFAULT 'H' AFTER invoice_number;


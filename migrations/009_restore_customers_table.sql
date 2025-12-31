-- Migration 009: Restore customers table from backup
-- This should be run after customers.sql import

START TRANSACTION;

-- Disable foreign key checks temporarily
SET FOREIGN_KEY_CHECKS = 0;

-- Drop existing customer_items and customer_used_batteries if they exist
-- (they will be recreated by migration 007)
DROP TABLE IF EXISTS customer_used_batteries;
DROP TABLE IF EXISTS customer_items;

-- Re-enable foreign key checks
SET FOREIGN_KEY_CHECKS = 1;

-- Remove pishro_invoice_id column if it exists (legacy)
ALTER TABLE customers DROP COLUMN IF EXISTS pishro_invoice_id;

COMMIT;



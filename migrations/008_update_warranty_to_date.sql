-- Migration 008: Change warranty_months to warranty_date in customer_items
-- Also add rate_per_amp to customer_used_batteries

START TRANSACTION;

-- Add warranty_date column
ALTER TABLE customer_items 
ADD COLUMN warranty_date VARCHAR(50) NULL AFTER warranty_months;

-- Migrate existing warranty_months to warranty_date if needed (optional, can be left empty)
-- This is a placeholder - actual migration logic would depend on business rules

-- Drop warranty_months after migration
ALTER TABLE customer_items 
DROP COLUMN warranty_months;

-- Add rate_per_amp to customer_used_batteries for per-row rate
ALTER TABLE customer_used_batteries 
ADD COLUMN rate_per_amp BIGINT NULL DEFAULT 0 AFTER ampere;

COMMIT;


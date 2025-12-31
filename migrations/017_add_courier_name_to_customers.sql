-- افزودن فیلد courier_name به جدول customers برای ذخیره نام پیک
-- تاریخ: 2025-01-04

ALTER TABLE `customers` 
ADD COLUMN `courier_name` VARCHAR(255) NULL DEFAULT NULL AFTER `notes`;


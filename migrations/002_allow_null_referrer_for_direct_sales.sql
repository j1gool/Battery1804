-- Migration: اجازه دادن به referrer_id برای NULL شدن (فروش مستقیم منیجر)
-- تاریخ: 2024-11-04
-- نسخه: 1.0.0

-- توضیحات:
-- برای پشتیبانی از قابلیت "فروش مستقیم منیجر"، ستون referrer_id باید بتواند NULL باشد
-- وقتی منیجر مستقیماً (بدون معرف) فروش می‌کند، referrer_id = NULL خواهد بود

-- تغییر ستون referrer_id به NULL-able
ALTER TABLE commissions 
MODIFY COLUMN referrer_id INT(11) NULL 
COMMENT 'شناسه معرف - NULL برای فروش مستقیم منیجر';

-- بررسی تغییرات
-- DESCRIBE commissions;


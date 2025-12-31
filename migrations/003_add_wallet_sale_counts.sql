-- Migration: اضافه کردن ستون‌های شمارش فروش به کیف پول
-- تاریخ: 2025-11-17
-- نسخه: 1.0.0

/* 
    user_wallets:
        - pending_sales_count: تعداد فروش‌هایی که هنوز تسویه نشده‌اند
        - lifetime_sales_count: مجموع فروش‌های ثبت‌شده برای گزارش‌گیری
        - notified_count_milestone: آخرین مضرب ۵ که برای آن پیامک هشدار ارسال شده
*/
ALTER TABLE user_wallets
    ADD COLUMN pending_sales_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER balance,
    ADD COLUMN lifetime_sales_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER pending_sales_count,
    ADD COLUMN notified_count_milestone INT UNSIGNED NOT NULL DEFAULT 0 AFTER lifetime_sales_count;

/*
    settlements:
        - settled_sales_count: تعداد فروش‌هایی که در این تسویه حساب پردازش شده‌اند
        - average_sale_amount: مبلغ تقریبی به‌ازای هر فروش در این تسویه
*/
ALTER TABLE settlements
    ADD COLUMN settled_sales_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER amount,
    ADD COLUMN average_sale_amount BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER settled_sales_count;

/*
    settlement_logs:
        - old_sales_count / new_sales_count: ردیابی تغییر تعداد فروش‌های در انتظار
*/
ALTER TABLE settlement_logs
    ADD COLUMN old_sales_count INT UNSIGNED DEFAULT NULL AFTER old_amount,
    ADD COLUMN new_sales_count INT UNSIGNED DEFAULT NULL AFTER new_amount;


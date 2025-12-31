-- Migration: افزودن نام و نقش به user_wallets
-- تاریخ: 2025-11-24
-- نسخه: 1.0.0

ALTER TABLE user_wallets
    ADD COLUMN user_name VARCHAR(191) NULL AFTER user_id,
    ADD COLUMN user_role VARCHAR(32) NULL AFTER user_name;

UPDATE user_wallets uw
LEFT JOIN users u ON u.id = uw.user_id AND u.role = 'manager'
LEFT JOIN referrers r ON r.id = uw.user_id
SET
    uw.user_name = COALESCE(u.name, r.name, uw.user_name),
    uw.user_role = CASE
        WHEN u.id IS NOT NULL THEN 'manager'
        WHEN r.id IS NOT NULL THEN 'introducer'
        ELSE uw.user_role
    END;


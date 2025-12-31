# راه‌اندازی کران و ایمیل حسابداری

## ۱. تنظیمات SMTP

مقادیر زیر در `config.php` خوانده می‌شوند (در صورت امکان آن‌ها را از طریق متغیرهای محیطی ست کنید):

```php
define('ACCOUNTING_EMAIL_TO', getenv('ACCOUNTING_EMAIL_TO') ?: 'accounting@example.com');
define('ACCOUNTING_EMAIL_FROM', getenv('ACCOUNTING_EMAIL_FROM') ?: 'reports@example.com');
define('SMTP_HOST', getenv('SMTP_HOST') ?: 'smtp.example.com');
define('SMTP_PORT', (int)(getenv('SMTP_PORT') ?: 587));
define('SMTP_USERNAME', getenv('SMTP_USERNAME') ?: 'username');
define('SMTP_PASSWORD', getenv('SMTP_PASSWORD') ?: 'password');
define('SMTP_ENCRYPTION', getenv('SMTP_ENCRYPTION') ?: 'tls');
```

1. مقدارها را در محیط سیستم‌عامل (یا فایل `.env` اختصاصی) قرار دهید.
2. پس از تغییرات، یک بار اسکریپت تستی اجرا کنید:

```bash
php jobs/daily_export.php
```

در صورت موفقیت، فایل اکسل در `storage/reports/` ذخیره و ایمیل ارسال می‌شود.

## ۲. فعال‌سازی کران در لینوکس

1. مسیر PHP را پیدا کنید (`which php`).
2. دستور زیر را وارد کنید:

```bash
crontab -e
```

3. خط زیر را اضافه کنید (هر روز ساعت ۰۸:۰۰ به وقت سرور):

```cron
0 8 * * * /usr/bin/php /var/www/battery-1804/jobs/daily_export.php >> /var/www/battery-1804/storage/logs/cron.log 2>&1
```

## ۳. فعال‌سازی در Windows Task Scheduler

1. Task Scheduler را باز کنید و یک Task جدید بسازید.
2. Trigger ➜ Daily ➜ 08:00 AM.
3. Action ➜ Start a program:
   - Program/script: `C:\laragon\bin\php\php-8.2.12-Win32-vs16-x64\php.exe`
   - Add arguments: `C:\laragon\www\battery-1804\jobs\daily_export.php`
   - Start in: `C:\laragon\www\battery-1804`
4. خروجی را در `storage\logs\cron.log` بررسی کنید.

## ۴. پاکسازی فایل‌های قدیمی

(اختیاری) برای حذف گزارش‌های قدیمی‌تر از ۹۰ روز، می‌توانید کران زیر را اضافه کنید:

```cron
0 3 * * 0 find /var/www/battery-1804/storage/reports -type f -mtime +90 -delete
```

در ویندوز می‌توانید از اسکریپت PowerShell مشابه استفاده کنید.


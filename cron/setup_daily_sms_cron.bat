@echo off
echo ============================================
echo نصب کران‌جاب روزانه پیامک‌های دوره‌ای
echo ============================================
echo.

REM حذف تسک قبلی (اگر وجود دارد)
schtasks /delete /tn "Daily SMS Reminder" /f 2>nul

REM ایجاد تسک جدید برای اجرا هر روز ساعت 10 صبح
schtasks /create /tn "Daily SMS Reminder" /tr "C:\xampp\php\php.exe C:\xampp\htdocs\battery-1804.ir\cron\daily_sms_reminder.php" /sc daily /st 10:00 /ru SYSTEM /f

echo.
echo ✅ کران‌جاب با موفقیت نصب شد!
echo.
echo 📋 جزئیات:
echo - نام تسک: Daily SMS Reminder
echo - زمان اجرا: هر روز ساعت 10:00 صبح
echo - فایل: cron/daily_sms_reminder.php
echo.
echo 📝 دستورات مدیریت:
echo - مشاهده تسک: schtasks /query /tn "Daily SMS Reminder"
echo - حذف تسک: schtasks /delete /tn "Daily SMS Reminder" /f
echo - اجرای دستی: schtasks /run /tn "Daily SMS Reminder"
echo.
echo 📊 لاگ‌ها در فایل ذخیره می‌شوند:
echo - logs/cron_sms.log
echo.
echo ============================================
pause

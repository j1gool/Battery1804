@echo off
echo Setting up SMS Queue Processor Cron Job...
echo.

REM Create Windows Task Scheduler task for SMS processing
schtasks /create /tn "SMS Queue Processor" /tr "C:\xampp\php\php.exe C:\xampp\htdocs\battery-1804.ir\cron\sms_queue_processor.php" /sc minute /mo 5 /ru SYSTEM

echo.
echo ✅ SMS Queue Processor Cron Job created successfully!
echo.
echo 📋 Task Details:
echo - Name: SMS Queue Processor
echo - Schedule: Every 5 minutes
echo - Command: php cron/sms_queue_processor.php
echo.
echo 🔧 To manage the task:
echo - View: schtasks /query /tn "SMS Queue Processor"
echo - Delete: schtasks /delete /tn "SMS Queue Processor" /f
echo - Run now: schtasks /run /tn "SMS Queue Processor"
echo.
pause

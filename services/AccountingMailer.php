<?php

use Morilog\Jalali\Jalalian;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

class AccountingMailer
{
    public function sendReport(string $filePath, int $invoiceCount, int $totalAmount, ?array $filters = null, ?array $summary = null): void
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_ENCRYPTION === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = SMTP_PORT;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom(ACCOUNTING_EMAIL_FROM, ACCOUNTING_EMAIL_FROM_NAME);
        $mail->addAddress(ACCOUNTING_EMAIL_TO);

        $jalaliToday = Jalalian::fromDateTime('now')->format('Y/m/d');
        $subject = "گزارش روزانه صورتحساب‌ها - {$jalaliToday}";
        $mail->Subject = $subject;

        $filtersText = '';
        if (!empty($filters['date_from']) || !empty($filters['date_to'])) {
            $filtersText = sprintf(
                "بازه تاریخ: %s تا %s\n",
                $filters['date_from'] ?? '-',
                $filters['date_to'] ?? '-'
            );
        }

        $body = "سلام وقت بخیر،\n\n";
        $body .= "تعداد فاکتورهای این گزارش: {$invoiceCount}\n";
        $body .= "مجموع مبالغ نقد+کارت: " . number_format($totalAmount) . " ریال\n";
        
        // اگر اطلاعات بیشتری در summary وجود دارد، نمایش بده
        if (isset($summary['total_items'])) {
            $body .= "\nجزئیات مالی:\n";
            $body .= "- مبلغ کل (بدون تخفیف): " . number_format($summary['total_items']) . " ریال\n";
            $body .= "- مجموع تخفیف: " . number_format($summary['total_discount']) . " ریال\n";
            $body .= "- قیمت باطری‌های فرسوده: " . number_format($summary['total_used']) . " ریال\n";
            $body .= "- مبلغ پرداختی: " . number_format($summary['total_paid']) . " ریال\n";
        }
        
        if ($filtersText) {
            $body .= "\n" . $filtersText;
        }
        $body .= "\nفایل اکسل گزارش به این ایمیل پیوست شده است.\n";
        $body .= "\nبا احترام\nسیستم مدیریت مشتری 1804";

        $mail->Body = $body;
        $mail->addAttachment($filePath, basename($filePath));
        $mail->send();
    }
}


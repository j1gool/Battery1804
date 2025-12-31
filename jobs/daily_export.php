<?php

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/services/AccountingInvoiceService.php';
require_once dirname(__DIR__) . '/services/AccountingReportService.php';
require_once dirname(__DIR__) . '/services/AccountingMailer.php';

date_default_timezone_set(DEFAULT_TIMEZONE);

$invoiceService = new AccountingInvoiceService();
$reportService = new AccountingReportService();
$mailer = new AccountingMailer();

$filters = [
    'only_new' => true,
];

$invoices = $invoiceService->fetchInvoices($filters);

if (empty($invoices)) {
    $invoiceService->logJob('daily_excel_email', 'skipped', 'هیچ فاکتور جدیدی برای ارسال وجود ندارد.');
    echo "[INFO] No unexported invoices found\n";
    return;
}

try {
    $filePath = $reportService->build($invoices);
    $summary = $invoiceService->summarize($invoices);
    $mailer->sendReport($filePath, $summary['count'], $summary['total_amount'], $filters, $summary);
    $invoiceService->markExported(array_column($invoices, 'id'));
    $invoiceService->logJob(
        'daily_excel_email',
        'success',
        sprintf('ارسال %d فاکتور به ایمیل حسابداری.', $summary['count']),
        $filePath
    );
    echo "[OK] Daily accounting email sent successfully.\n";
} catch (Throwable $e) {
    $invoiceService->logJob(
        'daily_excel_email',
        'failed',
        $e->getMessage()
    );
    echo "[ERROR] " . $e->getMessage() . "\n";
}


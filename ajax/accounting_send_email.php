<?php

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/services/AccountingInvoiceService.php';
require_once dirname(__DIR__) . '/services/AccountingReportService.php';
require_once dirname(__DIR__) . '/services/AccountingMailer.php';
require_once dirname(__DIR__) . '/includes/accounting_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'ابتدا وارد شوید.']);
    exit;
}

if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'توکن امنیتی نامعتبر است.']);
    exit;
}

$filters = accountingCollectFilters($_POST);
$shouldMark = !isset($_POST['mark_exported']) || !empty($_POST['mark_exported']);
$invoiceService = new AccountingInvoiceService();
$reportService = new AccountingReportService();
$mailer = new AccountingMailer();
$invoices = $invoiceService->fetchInvoices($filters);

if (empty($invoices)) {
    echo json_encode(['success' => false, 'message' => 'هیچ فاکتوری برای ارسال وجود ندارد.']);
    exit;
}

try {
    $filePath = $reportService->build($invoices);
    $summary = $invoiceService->summarize($invoices);
    $mailer->sendReport($filePath, $summary['count'], $summary['total_amount'], $filters, $summary);

    if ($shouldMark) {
        $invoiceService->markExported(array_column($invoices, 'id'));
    }

    $invoiceService->logJob(
        'manual_email_send',
        'success',
        sprintf('ارسال دستی ایمیل با %d فاکتور', $summary['count']),
        $filePath
    );

    echo json_encode(['success' => true, 'message' => 'ایمیل با موفقیت ارسال شد.']);
} catch (Throwable $e) {
    $invoiceService->logJob('manual_email_send', 'failed', $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}


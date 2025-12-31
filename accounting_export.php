<?php

require_once 'config.php';
require_once __DIR__ . '/services/AccountingInvoiceService.php';
require_once __DIR__ . '/services/AccountingReportService.php';
require_once __DIR__ . '/includes/accounting_helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isLoggedIn()) {
    http_response_code(401);
    exit('Unauthorized');
}

if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
    http_response_code(419);
    exit('توکن امنیتی نامعتبر است.');
}

$filters = accountingCollectFilters($_POST);
$limit = isset($_POST['limit']) ? (int)$_POST['limit'] : 0;
$offset = isset($_POST['offset']) ? (int)$_POST['offset'] : 0;
$exportCurrentPage = !empty($_POST['export_current_page']);
$markAfterExport = !isset($_POST['mark_exported']) || !empty($_POST['mark_exported']);

$invoiceService = new AccountingInvoiceService();
$reportService = new AccountingReportService();

$exportFilters = $filters;
if ($exportCurrentPage && $limit > 0) {
    $exportFilters['limit'] = $limit;
    $exportFilters['offset'] = max(0, $offset);
}

$invoices = $invoiceService->fetchInvoices($exportFilters);

if (empty($invoices)) {
    exit('هیچ داده‌ای برای خروجی وجود ندارد.');
}

$filePath = $reportService->build($invoices);
$fileName = basename($filePath);

if ($markAfterExport) {
    $invoiceService->markExported(array_column($invoices, 'id'));
}

$invoiceService->logJob(
    'manual_excel_download',
    'success',
    sprintf('دانلود دستی %d فاکتور', count($invoices)),
    $filePath
);

header('Content-Description: File Transfer');
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Content-Length: ' . filesize($filePath));
flush();
readfile($filePath);
exit;


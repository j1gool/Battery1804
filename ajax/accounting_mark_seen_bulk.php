<?php

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/services/AccountingInvoiceService.php';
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

$seen = isset($_POST['seen']) ? (int)$_POST['seen'] : 1;
$filters = accountingCollectFilters($_POST);
$invoiceService = new AccountingInvoiceService();

try {
    $count = $invoiceService->bulkSetAccountantSeen($filters, (bool)$seen);
    echo json_encode([
        'success' => true,
        'message' => sprintf('وضعیت %d فاکتور بروزرسانی شد.', $count)
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}


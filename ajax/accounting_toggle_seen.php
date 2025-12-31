<?php

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/services/AccountingInvoiceService.php';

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

$invoiceId = (int)($_POST['invoice_id'] ?? 0);
$seen = isset($_POST['seen']) ? (int)$_POST['seen'] : 0;

if ($invoiceId <= 0) {
    echo json_encode(['success' => false, 'message' => 'شناسه فاکتور نامعتبر است.']);
    exit;
}

$service = new AccountingInvoiceService();
$service->setAccountantSeen($invoiceId, (bool)$seen);

echo json_encode(['success' => true]);


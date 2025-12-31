<?php
require_once dirname(__DIR__) . '/config.php';
require_once '../api.php';

header('Content-Type: application/json');

$orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($orderId <= 0) {
    echo json_encode(['success' => false, 'message' => 'شناسه سفارش نامعتبر است']);
    exit;
}

$response = callApi("/api/orders/$orderId", ['days' => 30]);
if ($response['success']) {
    echo json_encode(['success' => true, 'order' => $response['data']]);
} else {
    echo json_encode(['success' => false, 'message' => $response['message'] ?? 'خطا در دریافت جزئیات سفارش']);
}

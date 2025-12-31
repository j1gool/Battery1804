<?php
require_once dirname(__DIR__) . '/config.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز']);
    exit;
}

$organization_id = (int)$_GET['organization_id'] ?? 0;
if ($organization_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'شناسه ارگان نامعتبر']);
    exit;
}

$db = Database::getInstance();
$db->query("SELECT id, name, phone, national_id, invoice_number, purchase_date FROM customers WHERE organization_id = :id ORDER BY purchase_date DESC", ['id' => $organization_id]);
$customers = $db->getAll();

echo json_encode(['success' => true, 'customers' => $customers]);

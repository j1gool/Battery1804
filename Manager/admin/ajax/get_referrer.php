<?php
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'شناسه نامعتبر']);
        exit;
    }
    $db = Database::getInstance();
    $db->query('SELECT id, name, phone, referral_code FROM referrers WHERE id = :id LIMIT 1', ['id' => $id]);
    $row = $db->getOne();
    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'یافت نشد']);
        exit;
    }
    echo json_encode($row);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

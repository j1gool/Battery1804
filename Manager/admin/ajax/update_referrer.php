<?php
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'روش نامعتبر']);
        exit;
    }
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $name = isset($_POST['name']) ? trim($_POST['name']) : '';
    $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
    $referralCode = isset($_POST['referral_code']) ? trim($_POST['referral_code']) : '';
    
    if ($id <= 0 || $name === '' || $phone === '') {
        echo json_encode(['success' => false, 'message' => 'داده‌های نامعتبر']);
        exit;
    }
    
    // اگر کد معرف خالی باشد، از شماره تماس استفاده کن
    if (empty($referralCode)) {
        $referralCode = $phone;
    }

    $db = Database::getInstance();
    
    // بررسی تکراری نبودن کد معرف
    $db->query('SELECT id FROM referrers WHERE referral_code = :code AND id != :id', [
        'code' => $referralCode,
        'id' => $id
    ]);
    if ($db->rowCount() > 0) {
        echo json_encode(['success' => false, 'message' => 'این کد معرف قبلاً استفاده شده است']);
        exit;
    }
    
    $db->query('UPDATE referrers SET name = :name, phone = :phone, referral_code = :code WHERE id = :id', [
        'name' => $name,
        'phone' => $phone,
        'code' => $referralCode,
        'id' => $id,
    ]);

    echo json_encode(['success' => true]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

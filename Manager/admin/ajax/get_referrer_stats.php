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

    // دریافت اطلاعات معرف اصلی
    $db->query('SELECT id, name, phone FROM referrers WHERE id = :id LIMIT 1', ['id' => $id]);
    $ref = $db->getOne();
    if (!$ref) {
        echo json_encode(['success' => false, 'message' => 'یافت نشد']);
        exit;
    }

    // تعداد کل فروش‌های این معرف
    $db->query('SELECT COUNT(*) AS cnt FROM customers WHERE referrer_id = :id', ['id' => $id]);
    $total = $db->getOne();
    $totalSales = (int)($total['cnt'] ?? 0);

    // آخرین فروش
    $db->query('SELECT created_at FROM customers WHERE referrer_id = :id ORDER BY created_at DESC LIMIT 1', ['id' => $id]);
    $lastSale = $db->getOne();
    $lastSaleDate = $lastSale ? date('Y/m/d', strtotime($lastSale['created_at'])) : null;

    // زیرمجموعه‌ها - بررسی وجود ستون parent_id
    $subReferrers = [];
    try {
        // ابتدا بررسی وجود ستون parent_id
        $db->query("SHOW COLUMNS FROM referrers LIKE 'parent_id'");
        $parentIdExists = $db->getOne();
        
        if ($parentIdExists) {
            $db->query('SELECT r.name, r.phone, COUNT(c.id) AS total_sales
                        FROM referrers r
                        LEFT JOIN customers c ON c.referrer_id = r.id
                        WHERE r.parent_id = :id
                        GROUP BY r.id, r.name, r.phone', ['id' => $id]);
            $subReferrers = $db->getAll();
        }
    } catch (Exception $ignored) {
        $subReferrers = [];
    }

    // مشتری‌های مرتبط با این معرف
    $customers = [];
    try {
        $db->query('SELECT c.name, c.phone, c.created_at AS last_purchase
                    FROM customers c
                    WHERE c.referrer_id = :id
                    ORDER BY c.created_at DESC
                    LIMIT 20', ['id' => $id]);
        $customers = $db->getAll();
    } catch (Exception $ignored) {
        $customers = [];
    }

    echo json_encode([
        'name' => $ref['name'],
        'phone' => $ref['phone'],
        'total_sales' => $totalSales,
        'last_sale' => $lastSaleDate,
        'sub_referrers' => $subReferrers,
        'customers' => $customers,
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

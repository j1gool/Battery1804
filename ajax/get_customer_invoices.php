<?php
/**
 * AJAX endpoint to get all invoices for a customer phone number
 */
// جلوگیری از خروجی ناخواسته
if (ob_get_level()) {
    ob_clean();
}

require_once dirname(__DIR__) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

// بررسی دسترسی
if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز']);
    exit;
}

// بررسی رول کاربر - منیجرها نباید دسترسی داشته باشند
if ($_SESSION['role'] === 'manager') {
    echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز']);
    exit;
}

$phone = Utils::sanitize($_GET['phone'] ?? '');

if (empty($phone)) {
    echo json_encode(['success' => false, 'message' => 'شماره تماس مشخص نشده است']);
    exit;
}

try {
    $db = Database::getInstance();
    
    // دریافت تمام فاکتورهای مشتری با این شماره تلفن
    $db->query("
        SELECT 
            id, 
            invoice_number, 
            purchase_date, 
            total_amount, 
            discount_amount,
            name,
            payment_cash,
            payment_card,
            payment_check,
            payment_credit,
            created_at
        FROM customers 
        WHERE phone = :phone 
        ORDER BY purchase_date DESC, id DESC
    ", ['phone' => $phone]);
    
    $invoices = $db->getAll();
    
    // تبدیل تاریخ‌ها به فرمت قابل نمایش
    foreach ($invoices as &$invoice) {
        if (!empty($invoice['purchase_date'])) {
            // اگر تاریخ شمسی است (YYYY/MM/DD)
            if (preg_match('/^\d{4}\/\d{2}\/\d{2}$/', $invoice['purchase_date'])) {
                $invoice['purchase_date_formatted'] = $invoice['purchase_date'];
            } else {
                $invoice['purchase_date_formatted'] = JalaliDate::toJalali($invoice['purchase_date']);
            }
        } else {
            $invoice['purchase_date_formatted'] = '-';
        }
        
        // فرمت کردن مبالغ
        $invoice['total_amount_formatted'] = number_format($invoice['total_amount']);
        $invoice['discount_amount_formatted'] = number_format($invoice['discount_amount']);
    }
    
    echo json_encode([
        'success' => true,
        'invoices' => $invoices,
        'count' => count($invoices)
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطا در دریافت اطلاعات: ' . $e->getMessage()
    ]);
}
exit;


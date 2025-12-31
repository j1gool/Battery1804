<?php
/**
 * حذف سفارش/فاکتور مشتری
 */
require_once(dirname(__DIR__) . '/config.php');

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی ادمین
if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    redirect('../login.php');
}

// دریافت شناسه مشتری
$customer_id = isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : 0;

if (!$customer_id) {
    redirect('dashboard.php?error=invalid_customer_id');
}

try {
    $db = Database::getInstance();
    
    // بررسی وجود مشتری
    $db->query("SELECT id, name FROM customers WHERE id = :id", ['id' => $customer_id]);
    $customer = $db->getOne();
    
    if (!$customer) {
        redirect('dashboard.php?error=customer_not_found');
    }
    
    // حذف مشتری از دیتابیس
    $db->query("DELETE FROM customers WHERE id = :id", ['id' => $customer_id]);
    
    if ($db->rowCount() > 0) {
        // لاگ حذف
        error_log("Customer deleted: ID {$customer_id}, Name: {$customer['name']} by admin: {$_SESSION['username']}");
        
        // برگشت به داشبورد با پیام موفقیت
        redirect('dashboard.php?success=customer_deleted');
    } else {
        redirect('dashboard.php?error=delete_failed');
    }
    
} catch (Exception $e) {
    error_log("Error deleting customer: " . $e->getMessage());
    redirect('dashboard.php?error=delete_error');
}
?>

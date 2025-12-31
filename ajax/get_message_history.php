<?php
/**
 * فایل Ajax برای دریافت تاریخچه پیام‌های ارسال شده به مشتری و پیام‌های آینده
 */

require_once dirname(__DIR__) . '/config.php';

// بررسی دسترسی کاربر
checkAccess();

// تنظیم هدر به JSON
header('Content-Type: application/json');

// بررسی وجود شناسه مشتری
if (!isset($_GET['id']) || empty($_GET['id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'شناسه مشتری مشخص نشده است.'
    ]);
    exit;
}

// دریافت شناسه مشتری
$customerId = (int)$_GET['id'];

try {
    $db = Database::getInstance();
    
    // دریافت اطلاعات پایه مشتری
    $db->query("
        SELECT id, name, phone, purchase_date, created_at 
        FROM customers 
        WHERE id = :id
    ", ['id' => $customerId]);
    
    $customer = $db->getOne();
    
    if (!$customer) {
        echo json_encode([
            'success' => false,
            'message' => 'مشتری مورد نظر یافت نشد.'
        ]);
        exit;
    }
    
    // دریافت پیام‌های ارسال شده به مشتری
    $db->query("
        SELECT 
            id, 
            message_type, 
            message_text, 
            sent_date, 
            status, 
            response_code, 
            response_message
        FROM messages
        WHERE customer_id = :customerId
        ORDER BY sent_date DESC
    ", ['customerId' => $customerId]);
    
    $sentMessages = $db->getAll();
    
    // تبدیل تاریخ‌ها و فرمت‌بندی داده‌ها
    $formattedMessages = [];
    $messageTypes = [];
    foreach ($sentMessages as $message) {
        // تبدیل تاریخ به قالب دلخواه
        $date = new DateTime($message['sent_date']);
        $jalaliDate = JalaliDate::toJalali($date->format('Y-m-d'));
        $time = $date->format('H:i');
        
        // نوع پیام به فارسی
        $messageTypes[$message['message_type']] = true; // برای ردیابی انواع پیام‌هایی که قبلاً ارسال شده‌اند
        
        $typeNames = [
            'purchase_day' => 'روز خرید',
            'month_3' => '3 ماهه',
            'month_6' => '6 ماهه',
            'month_12' => '12 ماهه',
            'month_18' => '18 ماهه'
        ];
        
        $formattedMessages[] = [
            'id' => $message['id'],
            'type' => $message['message_type'],
            'type_fa' => $typeNames[$message['message_type']] ?? $message['message_type'],
            'text' => $message['message_text'],
            'date' => $jalaliDate,
            'time' => $time,
            'status' => $message['status'],
            'response_code' => $message['response_code'],
            'response_message' => $message['response_message'],
            'is_future' => false
        ];
    }
    
    // محاسبه پیام‌های آینده
    $purchaseDate = new DateTime($customer['purchase_date']);
    $createdAt = new DateTime($customer['created_at']);
    $today = new DateTime();
    
    // تعریف دوره‌های زمانی برای ارسال پیام (به روز)
    $periods = [
        'purchase_day' => 0,
        'month_3' => 90,
        'month_6' => 180,
        'month_12' => 365,
        'month_18' => 540
    ];
    
    $futureMessages = [];
    
    foreach ($periods as $type => $days) {
        // بررسی کنیم آیا این نوع پیام قبلاً ارسال شده است
        if (isset($messageTypes[$type])) {
            continue;
        }
        
        // محاسبه تاریخ ارسال پیام
        $messageDate = clone $purchaseDate;
        $messageDate->modify("+$days days");
        
        // اگر تاریخ ارسال در گذشته است ولی بعد از ایجاد مشتری، نیازی به ارسال نیست
        if ($messageDate < $today && $messageDate > $createdAt) {
            continue;
        }
        
        // اگر تاریخ ارسال در آینده است، به لیست پیام‌های آینده اضافه کن
        if ($messageDate > $today) {
            // تبدیل تاریخ به شمسی
            $jalaliDate = JalaliDate::toJalali($messageDate->format('Y-m-d'));
            
            // متن نمونه پیام بر اساس نوع
            $sampleText = Messaging::generateMessageByPeriod($type, $customer);
            
            $futureMessages[] = [
                'id' => null,
                'type' => $type,
                'type_fa' => $typeNames[$type] ?? $type,
                'text' => $sampleText,
                'date' => $jalaliDate,
                'time' => '09:00',
                'status' => 'future',
                'is_future' => true,
                'days_remaining' => (int)$today->diff($messageDate)->format('%a')
            ];
        }
    }
    
    // مرتب‌سازی پیام‌های آینده بر اساس تاریخ
    usort($futureMessages, function($a, $b) {
        return $a['days_remaining'] - $b['days_remaining'];
    });
    
    // تبدیل تاریخ خرید به شمسی
    $customer['purchase_date_jalali'] = JalaliDate::toJalali($customer['purchase_date']);
    
    echo json_encode([
        'success' => true,
        'customer' => $customer,
        'messages' => $formattedMessages,
        'future_messages' => $futureMessages
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطا در دریافت تاریخچه پیام: ' . $e->getMessage()
    ]);
}

<?php
/**
 * دریافت اطلاعات فاکتور برای ویرایش
 */
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/jalali_date.php';

header('Content-Type: application/json; charset=utf-8');

/**
 * Helper function to safely convert dates
 */
function safeConvertDate($date) {
    // Return empty if date is null or invalid
    if (empty($date) || 
        $date === '0000-00-00' || 
        $date === '0000-00-00 00:00:00' || 
        $date === null ||
        $date === 'NULL' ||
        $date === false) {
        return '';
    }
    
    // Trim whitespace
    $date = trim((string)$date);
    
    // If empty after trimming, return empty
    if (empty($date)) {
        return '';
    }
    
    try {
        // Check if date is already in Jalali format (YYYY/MM/DD or YYYY/M/D)
        if (preg_match('/^\d{4}\/\d{1,2}\/\d{1,2}$/', $date)) {
            // Normalize to YYYY/MM/DD format
            $parts = explode('/', $date);
            if (count($parts) === 3) {
                $year = $parts[0];
                $month = str_pad($parts[1], 2, '0', STR_PAD_LEFT);
                $day = str_pad($parts[2], 2, '0', STR_PAD_LEFT);
                return $year . '/' . $month . '/' . $day;
            }
            return $date;
        }
        
        // Check if it's a Jalali date with dashes (YYYY-MM-DD where year > 1300)
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $date, $matches)) {
            $year = (int)$matches[1];
            // If year is between 1300-1500, it's likely a Jalali date, convert dashes to slashes
            if ($year >= 1300 && $year <= 1500) {
                $month = str_pad($matches[2], 2, '0', STR_PAD_LEFT);
                $day = str_pad($matches[3], 2, '0', STR_PAD_LEFT);
                return $year . '/' . $month . '/' . $day;
            }
        }
        
        // Check if it's a Gregorian date format (YYYY-MM-DD or YYYY-MM-DD HH:MM:SS)
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $date)) {
            // Extract just the date part (before space if datetime)
            $dateOnly = explode(' ', $date)[0];
            
            // Try to convert from Gregorian to Jalali
            $converted = gregorianToJalaliDateOnly($dateOnly);
            
            // Validate the converted date format (should be YYYY/MM/DD)
            if ($converted && 
                $converted !== 'نامشخص' && 
                preg_match('/^\d{4}\/\d{2}\/\d{2}$/', $converted)) {
                return $converted;
            }
        }
        
        // Try direct conversion (in case format is different)
        $converted = gregorianToJalaliDateOnly($date);
        
        // Validate the converted date format
        if ($converted && 
            $converted !== 'نامشخص' && 
            preg_match('/^\d{4}\/\d{2}\/\d{2}$/', $converted)) {
            return $converted;
        }
        
        // If conversion failed, log for debugging but return the original value if it looks like a date
        // This way users can see what was stored and edit it
        if (preg_match('/\d{4}[\-\/]\d{1,2}[\-\/]\d{1,2}/', $date)) {
            error_log("Date conversion warning - could not convert date: " . $date . " - returning as-is");
            // Return as-is if it looks like a date (user can see and edit it)
            return $date;
        }
        
        // If it doesn't look like a date at all, return empty
        return '';
    } catch (Exception $e) {
        // Log error for debugging
        error_log("Date conversion error: " . $e->getMessage() . " for date: " . $date);
        
        // If it looks like a date format, return as-is so user can see it
        if (preg_match('/\d{4}[\-\/]\d{1,2}[\-\/]\d{1,2}/', $date)) {
            return $date;
        }
        
        return '';
    }
}

// بررسی دسترسی
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isLoggedIn() || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'operator')) {
    echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز']);
    exit;
}

$response = ['success' => false, 'message' => '', 'data' => null];

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    $response['message'] = 'درخواست نامعتبر است.';
    echo json_encode($response);
    exit;
}

$customer_id = isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : 0;

if (!$customer_id) {
    $response['message'] = 'شناسه مشتری نامعتبر است.';
    echo json_encode($response);
    exit;
}

try {
    $db = Database::getInstance();
    
    // دریافت اطلاعات مشتری (با تمام فیلدهای باطری)
    $db->query("
        SELECT 
            c.*,
            r.name as referrer_name,
            r.referral_code,
            u.name as manager_name
        FROM customers c
        LEFT JOIN referrers r ON r.id = c.referrer_id
        LEFT JOIN users u ON u.id = r.manager_id
        WHERE c.id = :id
    ", ['id' => $customer_id]);
    
    $customer = $db->getOne();
    
    if (!$customer) {
        $response['message'] = 'مشتری یافت نشد.';
        echo json_encode($response);
        exit;
    }
    
    // تبدیل تاریخ‌ها به فرمت شمسی برای نمایش - استفاده از تابع safeConvertDate
    // Debug: Log raw dates from database before conversion
    $raw_warranty = $customer['warranty_date'] ?? null;
    $raw_birth = $customer['birth_date'] ?? null;
    
    $warranty_date_raw = safeConvertDate($raw_warranty);
    $birth_date_raw = safeConvertDate($raw_birth);
    
    // If conversion returned empty but we have a value, try to return it as-is
    // This ensures users can see dates that exist in the database
    if (empty($warranty_date_raw) && !empty($raw_warranty) && $raw_warranty !== '0000-00-00' && $raw_warranty !== '0000-00-00 00:00:00') {
        // If it looks like a date, return it as-is so user can see and edit it
        if (preg_match('/\d{4}[\-\/]\d{1,2}[\-\/]\d{1,2}/', (string)$raw_warranty)) {
            $warranty_date_raw = (string)$raw_warranty;
        }
    }
    
    if (empty($birth_date_raw) && !empty($raw_birth) && $raw_birth !== '0000-00-00' && $raw_birth !== '0000-00-00 00:00:00') {
        // If it looks like a date, return it as-is so user can see and edit it
        if (preg_match('/\d{4}[\-\/]\d{1,2}[\-\/]\d{1,2}/', (string)$raw_birth)) {
            $birth_date_raw = (string)$raw_birth;
        }
    }
    
    // محاسبه درصد تخفیف
    $discountPercentValue = '';
    if (!empty($customer['total_amount']) && $customer['total_amount'] > 0 && !empty($customer['discount_amount'])) {
        $discountPercentValue = round(($customer['discount_amount'] / $customer['total_amount']) * 100, 2);
    }
    
    // آماده‌سازی داده‌ها
    $response['success'] = true;
    $response['data'] = [
        'customer_id' => $customer['id'],
        'customer_name' => $customer['name'] ?? '',
        'customer_phone' => $customer['phone'] ?? '',
        'national_id' => $customer['national_id'] ?? '',
        'address' => $customer['address'] ?? '',
        'total_amount' => number_format($customer['total_amount'] ?? 0),
        'discount_amount' => number_format($customer['discount_amount'] ?? 0),
        'discount_percent' => $discountPercentValue,
        'warranty_date' => $warranty_date_raw,
        'birth_date' => $birth_date_raw,
        'new_battery_type' => $customer['new_battery_type'] ?? '',
        'new_battery_ampere' => $customer['new_battery_ampere'] ?? '',
        'battery_serial_number' => $customer['battery_serial_number'] ?? '',
        'used_battery_received' => (int)($customer['used_battery_received'] ?? 0),
        'used_battery_type' => $customer['used_battery_type'] ?? '',
        'used_battery_ampere' => $customer['used_battery_ampere'] ?? '',
        'used_battery_desc' => $customer['used_battery_desc'] ?? '',
        'payment_cash' => number_format($customer['payment_cash'] ?? 0),
        'payment_card' => number_format($customer['payment_card'] ?? 0),
        'payment_check' => number_format($customer['payment_check'] ?? 0),
        'payment_credit' => number_format($customer['payment_credit'] ?? 0),
        'notes' => $customer['notes'] ?? '',
        'referrer_name' => $customer['referrer_name'] ?? '',
        'referral_code' => $customer['referral_code'] ?? '',
        'manager_name' => $customer['manager_name'] ?? 'مدیر سیستم',
        'created_at' => gregorianToJalaliDateOnly($customer['created_at'] ?? date('Y-m-d')),
        // اطلاعات چک‌ها
        'check_1_amount' => number_format($customer['check_1_amount'] ?? 0),
        'check_1_bank_name' => $customer['check_1_bank_name'] ?? '',
        'check_1_serial_number' => $customer['check_1_serial_number'] ?? '',
        // Check dates - safely convert
        'check_1_received_date' => safeConvertDate($customer['check_1_received_date'] ?? null),
        'check_1_due_date' => safeConvertDate($customer['check_1_due_date'] ?? null),
        'check_2_amount' => number_format($customer['check_2_amount'] ?? 0),
        'check_2_bank_name' => $customer['check_2_bank_name'] ?? '',
        'check_2_serial_number' => $customer['check_2_serial_number'] ?? '',
        'check_2_received_date' => safeConvertDate($customer['check_2_received_date'] ?? null),
        'check_2_due_date' => safeConvertDate($customer['check_2_due_date'] ?? null),
        'check_3_amount' => number_format($customer['check_3_amount'] ?? 0),
        'check_3_bank_name' => $customer['check_3_bank_name'] ?? '',
        'check_3_serial_number' => $customer['check_3_serial_number'] ?? '',
        'check_3_received_date' => safeConvertDate($customer['check_3_received_date'] ?? null),
        'check_3_due_date' => safeConvertDate($customer['check_3_due_date'] ?? null),
        'check_4_amount' => number_format($customer['check_4_amount'] ?? 0),
        'check_4_bank_name' => $customer['check_4_bank_name'] ?? '',
        'check_4_serial_number' => $customer['check_4_serial_number'] ?? '',
        'check_4_received_date' => safeConvertDate($customer['check_4_received_date'] ?? null),
        'check_4_due_date' => safeConvertDate($customer['check_4_due_date'] ?? null),
        'check_5_amount' => number_format($customer['check_5_amount'] ?? 0),
        'check_5_bank_name' => $customer['check_5_bank_name'] ?? '',
        'check_5_serial_number' => $customer['check_5_serial_number'] ?? '',
        'check_5_received_date' => safeConvertDate($customer['check_5_received_date'] ?? null),
        'check_5_due_date' => safeConvertDate($customer['check_5_due_date'] ?? null),
    ];
    
} catch (Exception $e) {
    $response['message'] = 'خطا در دریافت اطلاعات: ' . $e->getMessage();
    Utils::logSystem("Get invoice data error: " . $e->getMessage(), 'error');
}

echo json_encode($response);
?>


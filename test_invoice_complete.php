<?php
/**
 * فایل تست کامل برای invoice_new.php
 * این فایل تمام فیلدهای فاکتور را تست می‌کند و یک فاکتور کامل ثبت می‌کند
 * 
 * استفاده: 
 * - باز کردن در مرورگر: https://battery-1804.ir/test_invoice_complete.php
 * - یا اجرا از خط فرمان: php test_invoice_complete.php
 * 
 * این فایل:
 * - تمام فیلدهای مشتری را پر می‌کند
 * - چندین محصول/باطری را تست می‌کند
 * - چندین باطری فرسوده را تست می‌کند
 * - تمام روش‌های پرداخت را تست می‌کند
 * - تا 5 چک را با تمام جزئیات تست می‌کند
 * - معرف و سازمان را تست می‌کند
 * - لاگ و دیباگ کامل دارد
 */

require_once 'config.php';

// شروع session برای CSRF token
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی ورود کاربر (برای تست، می‌توانید این بخش را غیرفعال کنید)
if (!isset($_SESSION['user_id'])) {
    // برای تست، یک session موقت ایجاد می‌کنیم
    $_SESSION['user_id'] = 1;
    $_SESSION['name'] = 'تست کاربر';
    $_SESSION['role'] = 'user';
}

$db = Database::getInstance();
$testResults = [];
$errors = [];

// تابع تبدیل تاریخ شمسی به فرمت استاندارد (کپی از invoice_new.php)
function toStandardJalaliFormat($dateStr)
{
    if (empty($dateStr)) return null;
    $parts = explode('/', $dateStr);
    if (count($parts) === 3) {
         if (strlen($parts[0]) <= 2) { // DD/MM/YYYY
            return $parts[2] . '/' . $parts[1] . '/' . $parts[0];
         } else { // YYYY/MM/DD
            return $dateStr;
         }
    }
    return $dateStr;
}

// تابع تولید شماره فاکتور (کپی از invoice_new.php)
function generateInvoiceNumber($db) {
    $db->query("SELECT MAX(CAST(invoice_number AS UNSIGNED)) as last_num FROM customers WHERE invoice_number REGEXP '^[0-9]+$'");
    $result = $db->getOne();
    $lastInvoiceNum = ($result && isset($result['last_num'])) ? $result['last_num'] : 0;
    $nextNum = $lastInvoiceNum + 1;
    
    if ($nextNum < 100) {
        return str_pad($nextNum, 2, '0', STR_PAD_LEFT);
    } else {
        return '0' . $nextNum;
    }
}

// تولید CSRF token
$csrfToken = Utils::generateCSRFToken();

// دریافت سازمان‌ها
try {
    $db->query("SELECT id, name FROM organizations ORDER BY name ASC LIMIT 1");
    $testOrg = $db->getOne();
    $testOrgId = $testOrg ? $testOrg['id'] : null;
} catch (PDOException $e) {
    $testOrgId = null;
    $errors[] = "خطا در دریافت سازمان‌ها: " . $e->getMessage();
}

// دریافت یا ایجاد معرف با شماره 09123456788
$testReferrerPhone = '09123456788';
$testReferrerName = 'معرف تست';
$testReferrerId = null;

try {
    // بررسی وجود معرف با این شماره
    $db->query("SELECT id, name, phone, total_referrals FROM referrers WHERE phone = :phone LIMIT 1", ['phone' => $testReferrerPhone]);
    $testReferrer = $db->getOne();
    
    if ($testReferrer) {
        // معرف وجود دارد
        $testReferrerId = $testReferrer['id'];
        $testReferrerName = $testReferrer['name'];
        $currentTotalReferrals = (int)($testReferrer['total_referrals'] ?? 0);
        $testResults[] = "✓ معرف با شماره {$testReferrerPhone} یافت شد (ID: {$testReferrerId}, نام: {$testReferrerName})";
        $testResults[] = "  - تعداد فعلی total_referrals: {$currentTotalReferrals}";
    } else {
        // معرف وجود ندارد - ایجاد معرف جدید
        try {
            $db->query("
                INSERT INTO referrers (name, phone, referral_code, total_referrals, created_at) 
                VALUES (:name, :phone, :code, 0, NOW())
            ", [
                'name' => $testReferrerName,
                'phone' => $testReferrerPhone,
                'code' => $testReferrerPhone // استفاده از شماره تماس به عنوان کد معرف
            ]);
            $testReferrerId = $db->lastInsertId();
            $testResults[] = "✓ معرف جدید با شماره {$testReferrerPhone} ایجاد شد (ID: {$testReferrerId})";
            $testResults[] = "  - total_referrals اولیه: 0";
        } catch (PDOException $e) {
            $errors[] = "خطا در ایجاد معرف: " . $e->getMessage();
            $testResults[] = "⚠ نتوانست معرف ایجاد کند: " . $e->getMessage();
        }
    }
} catch (PDOException $e) {
    $testReferrerId = null;
    $testReferrerName = null;
    $errors[] = "خطا در بررسی معرف‌ها: " . $e->getMessage();
    $testResults[] = "❌ خطا در بررسی معرف: " . $e->getMessage();
}

// تولید شماره فاکتور تست
$testInvoiceNumber = 'TEST' . generateInvoiceNumber($db);

// لاگ اطلاعات معرف قبل از ساخت testData
$testResults[] = "";
$testResults[] = "=== اطلاعات معرف قبل از ساخت testData ===";
$testResults[] = "  - testReferrerId: " . ($testReferrerId ?? 'NULL');
$testResults[] = "  - testReferrerName: " . ($testReferrerName ?? 'NULL');
$testResults[] = "  - testReferrerPhone: " . $testReferrerPhone;

// تاریخ امروز به فرمت شمسی (برای تست)
$todayJalali = date('Y/m/d'); // می‌توانید از کتابخانه تبدیل تاریخ استفاده کنید

// ساخت داده‌های تست کامل
$testData = [
    // فیلدهای مخفی
    'add_invoice' => '1',
    'invoice_number' => $testInvoiceNumber,
    'csrf_token' => $csrfToken,
    'settlement_adjustment' => '0',
    
    // ۱. اطلاعات مشتری
    'name' => 'احمد محمدی تست',
    'phone' => '09939137367',
    'national_id' => '1234567890',
    'birth_date' => '1370/05/15',
    'address' => 'تهران، خیابان ولیعصر، پلاک 123',
    'car_type' => 'پراید 111',
    'purchase_date' => $todayJalali,
    
    // ۲. اطلاعات معرف
    'referrer_id' => $testReferrerId,
    'referrer_info' => $testReferrerName,
    'organization_id' => $testOrgId,
    
    // لاگ برای دیباگ
    // این بخش بعداً در کد استفاده می‌شود
    
    // ۳. محصولات/باطری‌ها (چند محصول)
    'items' => [
        [
            'item_name' => 'باطری اتمی 60 آمپر',
            'ampere' => '60',
            'price' => '5000000', // 5,000,000 ریال
            'quantity' => '1',
            'warranty_date' => '1404/12/29', // 24 ماه گارانتی
            'serial_number' => 'SN123456789'
        ],
        [
            'item_name' => 'باطری اتمی 70 آمپر',
            'ampere' => '70',
            'price' => '6000000', // 6,000,000 ریال
            'quantity' => '2',
            'warranty_date' => '1404/12/29',
            'serial_number' => 'SN987654321'
        ],
        [
            'item_name' => 'باطری اتمی 80 آمپر',
            'ampere' => '80',
            'price' => '7000000', // 7,000,000 ریال
            'quantity' => '1',
            'warranty_date' => '1404/12/29',
            'serial_number' => 'SN555666777'
        ]
    ],
    
    // ۴. باطری‌های فرسوده (چند باطری)
    // نکته: rate_per_amp فقط برای محاسبه قیمت است و در دیتابیس ذخیره نمی‌شود
    'used_batteries' => [
        [
            'ampere' => '60',
            'rate_per_amp' => '150000', // 150,000 تومان به ازای هر آمپر (فقط برای محاسبه)
            'price' => '9000000' // 9,000,000 ریال (60 * 150,000 * 10) - این ذخیره می‌شود
        ],
        [
            'ampere' => '70',
            'rate_per_amp' => '160000', // 160,000 تومان به ازای هر آمپر (فقط برای محاسبه)
            'price' => '11200000' // 11,200,000 ریال (70 * 160,000 * 10) - این ذخیره می‌شود
        ]
    ],
    
    // ۵. اطلاعات پرداخت
    'total_amount' => '0', // به صورت خودکار محاسبه می‌شود
    'discount_amount' => '500000', // 500,000 ریال تخفیف
    'discount_percent' => '', // یا می‌توانید درصد تخفیف بدهید
    
    // روش‌های پرداخت
    'payment_cash' => '5000000', // 5,000,000 ریال نقدی
    'payment_card' => '3000000', // 3,000,000 ریال کارتی
    
    // چک‌ها (تا 5 چک)
    'check_1_amount' => '2000000', // 2,000,000 ریال
    'check_1_bank_name' => 'بانک ملی',
    'check_1_branch_code' => '1234',
    'check_1_received_date' => $todayJalali,
    'check_1_due_date' => '1404/12/29',
    'check_1_serial_number' => 'CHK001',
    'check_1_sayadi_id' => 'SAY001',
    'check_1_account_number' => '1234567890123456',
    
    'check_2_amount' => '1500000', // 1,500,000 ریال
    'check_2_bank_name' => 'بانک صادرات',
    'check_2_branch_code' => '5678',
    'check_2_received_date' => $todayJalali,
    'check_2_due_date' => '1404/12/30',
    'check_2_serial_number' => 'CHK002',
    'check_2_sayadi_id' => 'SAY002',
    'check_2_account_number' => '9876543210987654',
    
    'check_3_amount' => '0',
    'check_3_bank_name' => '',
    'check_3_branch_code' => '',
    'check_3_received_date' => '',
    'check_3_due_date' => '',
    'check_3_serial_number' => '',
    'check_3_sayadi_id' => '',
    'check_3_account_number' => '',
    
    'check_4_amount' => '0',
    'check_4_bank_name' => '',
    'check_4_branch_code' => '',
    'check_4_received_date' => '',
    'check_4_due_date' => '',
    'check_4_serial_number' => '',
    'check_4_sayadi_id' => '',
    'check_4_account_number' => '',
    
    'check_5_amount' => '0',
    'check_5_bank_name' => '',
    'check_5_branch_code' => '',
    'check_5_received_date' => '',
    'check_5_due_date' => '',
    'check_5_serial_number' => '',
    'check_5_sayadi_id' => '',
    'check_5_account_number' => '',
    
    // اعتبار
    'credit_due_date' => '1404/12/31',
    'credit_notes' => 'تست اعتبار - پرداخت تا تاریخ سررسید',
    
    // یادداشت‌ها
    'notes' => 'این یک فاکتور تست کامل است که تمام فیلدها را پوشش می‌دهد. تاریخ تست: ' . date('Y-m-d H:i:s'),
    
    // تسویه مالی (اختیاری)
    'financial_settlement' => '0'
];

// محاسبه مبلغ کل محصولات
$itemsTotal = 0;
foreach ($testData['items'] as $item) {
    $itemsTotal += (int)$item['price'] * (int)$item['quantity'];
}

// محاسبه مبلغ کل باطری‌های فرسوده
$usedTotal = 0;
foreach ($testData['used_batteries'] as $used) {
    $usedTotal += (int)$used['price'];
}

// مبلغ کل پس از کسر فرسوده
$netTotal = max(0, $itemsTotal - $usedTotal);
$testData['total_amount'] = (string)$netTotal;

// محاسبه مبلغ نهایی پس از تخفیف
$finalAmount = $netTotal - (int)$testData['discount_amount'];

// محاسبه مجموع پرداختی
$totalPaid = (int)$testData['payment_cash'] + (int)$testData['payment_card'] + 
              (int)$testData['check_1_amount'] + (int)$testData['check_2_amount'];

// محاسبه اعتبار
$credit = max(0, $finalAmount - $totalPaid);

$testResults[] = "=== اطلاعات تست ===";
$testResults[] = "شماره فاکتور تست: " . $testInvoiceNumber;
$testResults[] = "جمع محصولات: " . number_format($itemsTotal) . " ریال";
$testResults[] = "ارزش باطری فرسوده: " . number_format($usedTotal) . " ریال";
$testResults[] = "مبلغ کل پس از کسر فرسوده: " . number_format($netTotal) . " ریال";
$testResults[] = "تخفیف: " . number_format((int)$testData['discount_amount']) . " ریال";
$testResults[] = "مبلغ نهایی: " . number_format($finalAmount) . " ریال";
$testResults[] = "مجموع پرداختی: " . number_format($totalPaid) . " ریال";
$testResults[] = "اعتبار: " . number_format($credit) . " ریال";
$testResults[] = "";

// بررسی اعتبارسنجی داده‌ها
$testResults[] = "=== بررسی اعتبارسنجی ===";
if (empty($testData['name'])) {
    $errors[] = "نام مشتری خالی است";
} else {
    $testResults[] = "✓ نام مشتری: " . $testData['name'];
}

if (empty($testData['phone'])) {
    $errors[] = "شماره تماس خالی است";
} elseif (!Utils::validatePhone($testData['phone'])) {
    $errors[] = "شماره تماس معتبر نیست";
} else {
    $testResults[] = "✓ شماره تماس: " . $testData['phone'];
}

if (!empty($testData['national_id']) && !Utils::validateNationalId($testData['national_id'])) {
    $errors[] = "کد ملی معتبر نیست";
} else {
    $testResults[] = "✓ کد ملی: " . ($testData['national_id'] ?: 'خالی');
}

if (empty($testData['items'])) {
    $errors[] = "هیچ محصولی تعریف نشده است";
} else {
    $testResults[] = "✓ تعداد محصولات: " . count($testData['items']);
    foreach ($testData['items'] as $idx => $item) {
        $testResults[] = "  - محصول " . ($idx + 1) . ": " . $item['item_name'] . " (" . $item['ampere'] . " آمپر) - " . number_format((int)$item['price'] * (int)$item['quantity']) . " ریال";
    }
}

if (!empty($testData['used_batteries'])) {
    $testResults[] = "✓ تعداد باطری‌های فرسوده: " . count($testData['used_batteries']);
    foreach ($testData['used_batteries'] as $idx => $used) {
        $testResults[] = "  - باطری فرسوده " . ($idx + 1) . ": " . $used['ampere'] . " آمپر - " . number_format((int)$used['price']) . " ریال";
    }
}

$testResults[] = "";

// شبیه‌سازی POST request
$_POST = $testData;
$_SERVER['REQUEST_METHOD'] = 'POST';

$testResults[] = "=== شروع ثبت فاکتور ===";

// ثبت لاگ شروع تست
Utils::logSystem("شروع تست کامل فاکتور - شماره فاکتور: " . $testInvoiceNumber, 'info');

// اجرای کد invoice_new.php
ob_start();
try {
    // کپی منطق invoice_new.php
    require_once __DIR__ . '/services/CustomerItemService.php';
    
    // اعتبارسنجی
    $validationErrors = [];
    
    if (empty($testData['name'])) {
        $validationErrors[] = 'نام و نام خانوادگی الزامی است.';
    }
    
    if (empty($testData['phone'])) {
        $validationErrors[] = 'شماره تماس الزامی است.';
    } elseif (!Utils::validatePhone($testData['phone'])) {
        $validationErrors[] = 'شماره تماس باید با 09 شروع شده و 11 رقم باشد.';
    }
    
    if (!empty($testData['national_id']) && !Utils::validateNationalId($testData['national_id'])) {
        $validationErrors[] = 'کد ملی وارد شده معتبر نیست.';
    }
    
    if (!empty($validationErrors)) {
        throw new Exception("خطاهای اعتبارسنجی: " . implode(', ', $validationErrors));
    }
    
    // ساخت پارامترها
    function buildInvoiceParams($post) {
        $params = [
            'name' => Utils::sanitize(isset($post['name']) ? $post['name'] : ''),
            'phone' => Utils::sanitize(isset($post['phone']) ? $post['phone'] : ''),
            'nationalId' => Utils::sanitize(isset($post['national_id']) ? $post['national_id'] : null),
            'birthDate' => empty($post['birth_date']) ? null : toStandardJalaliFormat(Utils::sanitize($post['birth_date'])),
            'address' => Utils::sanitize(isset($post['address']) ? $post['address'] : null),
            'carType' => Utils::sanitize(isset($post['car_type']) ? $post['car_type'] : null),
            'invoiceNumber' => Utils::sanitize(isset($post['invoice_number']) ? $post['invoice_number'] : null),
            'purchaseDate' => toStandardJalaliFormat(Utils::sanitize($post['purchase_date'])),
            'warrantyDate' => null,
            'new_battery_ampere' => null,
            'new_battery_type' => null,
            'battery_serial_number' => null,
            'used_battery_ampere' => null,
            'used_battery_type' => null,
            'used_battery_desc' => null,
            'used_battery_received' => 0,
            'total_amount' => filter_var(str_replace(',', '', isset($post['total_amount']) ? $post['total_amount'] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0,
            'discount_amount' => filter_var(str_replace(',', '', isset($post['discount_amount']) ? $post['discount_amount'] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0,
            'payment_cash' => filter_var(str_replace(',', '', isset($post['payment_cash']) ? $post['payment_cash'] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0,
            'payment_card' => filter_var(str_replace(',', '', isset($post['payment_card']) ? $post['payment_card'] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0,
            'referrerId' => !empty($post['referrer_id']) ? (int)$post['referrer_id'] : null,
            'referrerName' => Utils::sanitize(isset($post['referrer_info']) ? $post['referrer_info'] : null),
            'organizationId' => (isset($post['organization_id']) && !empty($post['organization_id'])) ? (int)$post['organization_id'] : null,
            'notes' => Utils::sanitize(isset($post['notes']) ? $post['notes'] : null),
        ];
        
        $discountPercentInput = isset($post['discount_percent']) ? str_replace(',', '.', $post['discount_percent']) : '';
        $discountPercent = is_numeric($discountPercentInput) ? (float)$discountPercentInput : 0.0;
        if ($discountPercent > 0) {
            if ($discountPercent > 100) {
                $discountPercent = 100;
            }
            $params['discount_amount'] = (int)round($params['total_amount'] * ($discountPercent / 100));
        }
        if ($params['discount_amount'] > $params['total_amount']) {
            $params['discount_amount'] = $params['total_amount'];
        }
        
        $totalCheckPayment = 0;
        for ($i = 1; $i <= 5; $i++) {
            $checkAmount = filter_var(str_replace(',', '', isset($post["check_{$i}_amount"]) ? $post["check_{$i}_amount"] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
            $totalCheckPayment += $checkAmount;
            $params["check_{$i}_amount"] = $checkAmount;
            $params["check_{$i}_bank_name"] = Utils::sanitize(isset($post["check_{$i}_bank_name"]) ? $post["check_{$i}_bank_name"] : null);
            $params["check_{$i}_branch_code"] = Utils::sanitize(isset($post["check_{$i}_branch_code"]) ? $post["check_{$i}_branch_code"] : null);
            $params["check_{$i}_received_date"] = empty($post["check_{$i}_received_date"]) ? null : toStandardJalaliFormat(Utils::sanitize($post["check_{$i}_received_date"]));
            $params["check_{$i}_due_date"] = empty($post["check_{$i}_due_date"]) ? null : toStandardJalaliFormat(Utils::sanitize($post["check_{$i}_due_date"]));
            $params["check_{$i}_serial_number"] = Utils::sanitize(isset($post["check_{$i}_serial_number"]) ? $post["check_{$i}_serial_number"] : null);
            $params["check_{$i}_sayadi_id"] = Utils::sanitize(isset($post["check_{$i}_sayadi_id"]) ? $post["check_{$i}_sayadi_id"] : null);
            $params["check_{$i}_account_number"] = Utils::sanitize(isset($post["check_{$i}_account_number"]) ? $post["check_{$i}_account_number"] : null);
        }
        $params['payment_check'] = $totalCheckPayment;
        
        $final_amount = $params['total_amount'] - $params['discount_amount'];
        $total_paid = $params['payment_cash'] + $params['payment_card'] + $params['payment_check'];
        $params['payment_credit'] = max(0, $final_amount - $total_paid);
        
        $params['credit_due_date'] = empty($post['credit_due_date']) ? null : toStandardJalaliFormat(Utils::sanitize($post['credit_due_date']));
        $params['credit_notes'] = Utils::sanitize(isset($post['credit_notes']) ? $post['credit_notes'] : null);
        
        return $params;
    }
    
    $params = buildInvoiceParams($testData);
    $testResults[] = "✓ پارامترها ساخته شدند";
    $testResults[] = "  - referrerId در params: " . ($params['referrerId'] ?? 'NULL');
    $testResults[] = "  - referrerName در params: " . ($params['referrerName'] ?? 'NULL');
    
    // آماده‌سازی items و used_batteries
    $itemService = new CustomerItemService();
    $rawItems = $testData['items'] ?? [];
    if (!is_array($rawItems)) {
        $rawItems = [];
    }
    
    $normalizedItems = $itemService->normalizeItems($rawItems);
    $testResults[] = "✓ " . count($normalizedItems) . " محصول نرمالایز شد";
    
    // محاسبه تعداد کل محصولات (برای به‌روزرسانی total_referrals)
    $totalProductCount = 0;
    foreach ($normalizedItems as $item) {
        $totalProductCount += max(1, (int)($item['quantity'] ?? 1));
    }
    $testResults[] = "✓ تعداد کل محصولات: {$totalProductCount}";
    
    $rawUsedBatteries = $testData['used_batteries'] ?? [];
    if (!is_array($rawUsedBatteries)) {
        $rawUsedBatteries = [];
    }
    $normalizedUsedBatteries = $itemService->normalizeUsedBatteries($rawUsedBatteries);
    $testResults[] = "✓ " . count($normalizedUsedBatteries) . " باطری فرسوده نرمالایز شد";
    
    // دریافت اطلاعات معرف
    $referrerInfo = null;
    if (!empty($params['referrerId'])) {
        $db->query("SELECT name, phone FROM referrers WHERE id = :referrerId", ['referrerId' => $params['referrerId']]);
        $referrerInfo = $db->getOne();
    }
    
    // شروع تراکنش
    $db->beginTransaction();
    $testResults[] = "✓ تراکنش شروع شد";
    
    try {
        // ثبت فاکتور
        $db->query("
            INSERT INTO customers (name, phone, national_id, birth_date, address, car_type, purchase_date, warranty_date, referrer_id, referrer_name, organization_id, invoice_number, new_battery_ampere, new_battery_type, battery_serial_number, used_battery_ampere, used_battery_type, used_battery_desc, used_battery_received, total_amount, discount_amount, payment_cash, payment_card, payment_check, notes, payment_credit, credit_due_date, credit_notes, check_1_amount, check_1_bank_name, check_1_branch_code, check_1_received_date, check_1_due_date, check_1_serial_number, check_1_sayadi_id, check_1_account_number, check_2_amount, check_2_bank_name, check_2_branch_code, check_2_received_date, check_2_due_date, check_2_serial_number, check_2_sayadi_id, check_2_account_number, check_3_amount, check_3_bank_name, check_3_branch_code, check_3_received_date, check_3_due_date, check_3_serial_number, check_3_sayadi_id, check_3_account_number, check_4_amount, check_4_bank_name, check_4_branch_code, check_4_received_date, check_4_due_date, check_4_serial_number, check_4_sayadi_id, check_4_account_number, check_5_amount, check_5_bank_name, check_5_branch_code, check_5_received_date, check_5_due_date, check_5_serial_number, check_5_sayadi_id, check_5_account_number) 
            VALUES (:name, :phone, :nationalId, :birthDate, :address, :carType, :purchaseDate, :warrantyDate, :referrerId, :referrerName, :organizationId, :invoiceNumber, :new_battery_ampere, :new_battery_type, :battery_serial_number, :used_battery_ampere, :used_battery_type, :used_battery_desc, :used_battery_received, :total_amount, :discount_amount, :payment_cash, :payment_card, :payment_check, :notes, :payment_credit, :credit_due_date, :credit_notes, :check_1_amount, :check_1_bank_name, :check_1_branch_code, :check_1_received_date, :check_1_due_date, :check_1_serial_number, :check_1_sayadi_id, :check_1_account_number, :check_2_amount, :check_2_bank_name, :check_2_branch_code, :check_2_received_date, :check_2_due_date, :check_2_serial_number, :check_2_sayadi_id, :check_2_account_number, :check_3_amount, :check_3_bank_name, :check_3_branch_code, :check_3_received_date, :check_3_due_date, :check_3_serial_number, :check_3_sayadi_id, :check_3_account_number, :check_4_amount, :check_4_bank_name, :check_4_branch_code, :check_4_received_date, :check_4_due_date, :check_4_serial_number, :check_4_sayadi_id, :check_4_account_number, :check_5_amount, :check_5_bank_name, :check_5_branch_code, :check_5_received_date, :check_5_due_date, :check_5_serial_number, :check_5_sayadi_id, :check_5_account_number)
        ", $params);
        
        $lastCustomerId = $db->lastInsertId();
        $testResults[] = "✓ فاکتور در جدول customers ثبت شد (ID: " . $lastCustomerId . ")";
        
        // ذخیره باطری‌ها
        $itemService->saveItems($lastCustomerId, $normalizedItems, true);
        $testResults[] = "✓ محصولات در جدول customer_items ثبت شدند";
        
        $itemService->saveUsedBatteries($lastCustomerId, $normalizedUsedBatteries, true);
        $testResults[] = "✓ باطری‌های فرسوده در جدول customer_used_batteries ثبت شدند";
        
        // به‌روزرسانی معرف (به تعداد محصولات خریداری شده)
        if (!empty($params['referrerId']) && $totalProductCount > 0) {
            // بررسی وجود معرف قبل از به‌روزرسانی
            $db->query("SELECT id, name, phone, total_referrals FROM referrers WHERE id = :referrerId", ['referrerId' => $params['referrerId']]);
            $referrerBefore = $db->getOne();
            $oldTotalReferrals = $referrerBefore ? (int)($referrerBefore['total_referrals'] ?? 0) : 0;
            
            $db->query(
                "UPDATE referrers 
                 SET total_referrals = total_referrals + :productCount, updated_at = NOW()
                 WHERE id = :referrerId",
                [
                    'productCount' => $totalProductCount,
                    'referrerId' => $params['referrerId']
                ]
            );
            
            // بررسی بعد از به‌روزرسانی
            $db->query("SELECT id, name, phone, total_referrals FROM referrers WHERE id = :referrerId", ['referrerId' => $params['referrerId']]);
            $referrerAfter = $db->getOne();
            $newTotalReferrals = $referrerAfter ? (int)($referrerAfter['total_referrals'] ?? 0) : 0;
            
            $testResults[] = "✓ تعداد معرفی‌های معرف به تعداد {$totalProductCount} محصول به‌روزرسانی شد";
            $testResults[] = "  - معرف: " . ($referrerAfter['name'] ?? 'نامشخص') . " (شماره: " . ($referrerAfter['phone'] ?? 'نامشخص') . ")";
            $testResults[] = "  - تعداد قبلی: {$oldTotalReferrals} → تعداد جدید: {$newTotalReferrals}";
            
            if ($newTotalReferrals != ($oldTotalReferrals + $totalProductCount)) {
                $errors[] = "⚠ هشدار: تعداد معرفی‌ها به درستی به‌روزرسانی نشد! (انتظار: " . ($oldTotalReferrals + $totalProductCount) . ", واقعی: {$newTotalReferrals})";
            }
        } else {
            if (empty($params['referrerId'])) {
                $testResults[] = "⚠ معرف تنظیم نشده است (referrerId خالی است)";
            }
            if ($totalProductCount <= 0) {
                $testResults[] = "⚠ تعداد محصولات صفر است";
            }
        }
        
        // Commit تراکنش
        $db->commit();
        $testResults[] = "✓ تراکنش با موفقیت commit شد";
        
        // بررسی نهایی total_referrals بعد از commit
        if (!empty($params['referrerId']) && $totalProductCount > 0) {
            $db->query("SELECT id, name, phone, total_referrals FROM referrers WHERE id = :referrerId", ['referrerId' => $params['referrerId']]);
            $referrerFinal = $db->getOne();
            if ($referrerFinal) {
                $finalTotalReferrals = (int)($referrerFinal['total_referrals'] ?? 0);
                $testResults[] = "";
                $testResults[] = "=== بررسی نهایی معرف ===";
                $testResults[] = "  - معرف: " . ($referrerFinal['name'] ?? 'نامشخص') . " (شماره: " . ($referrerFinal['phone'] ?? 'نامشخص') . ")";
                $testResults[] = "  - تعداد نهایی total_referrals: {$finalTotalReferrals}";
                $testResults[] = "  - تعداد محصولات اضافه شده: {$totalProductCount}";
                
                if ($finalTotalReferrals < $totalProductCount) {
                    $errors[] = "❌ خطا: total_referrals به درستی به‌روزرسانی نشد! (انتظار حداقل: {$totalProductCount}, واقعی: {$finalTotalReferrals})";
                }
            } else {
                $errors[] = "❌ خطا: معرف با ID {$params['referrerId']} یافت نشد!";
            }
        }
        
        // همگام‌سازی با سیستم حسابداری
        try {
            require_once __DIR__ . '/services/AccountingInvoiceService.php';
            $accountingService = new AccountingInvoiceService();
            $accountingService->syncFromCustomer($lastCustomerId);
            $testResults[] = "✓ همگام‌سازی با سیستم حسابداری انجام شد";
        } catch (Throwable $syncError) {
            $errors[] = "خطا در همگام‌سازی حسابداری: " . $syncError->getMessage();
            $testResults[] = "⚠ همگام‌سازی حسابداری با خطا مواجه شد (غیر بحرانی)";
        }
        
        // بررسی داده‌های ثبت شده
        $testResults[] = "";
        $testResults[] = "=== بررسی داده‌های ثبت شده ===";
        
        $db->query("SELECT * FROM customers WHERE id = :id", ['id' => $lastCustomerId]);
        $savedCustomer = $db->getOne();
        if ($savedCustomer) {
            $testResults[] = "✓ اطلاعات مشتری در دیتابیس یافت شد";
            $testResults[] = "  - نام: " . $savedCustomer['name'];
            $testResults[] = "  - تلفن: " . $savedCustomer['phone'];
            $testResults[] = "  - شماره فاکتور: " . $savedCustomer['invoice_number'];
            $testResults[] = "  - مبلغ کل: " . number_format($savedCustomer['total_amount']) . " ریال";
            $testResults[] = "  - نقدی: " . number_format($savedCustomer['payment_cash']) . " ریال";
            $testResults[] = "  - کارتی: " . number_format($savedCustomer['payment_card']) . " ریال";
            $testResults[] = "  - چک: " . number_format($savedCustomer['payment_check']) . " ریال";
            $testResults[] = "  - اعتبار: " . number_format($savedCustomer['payment_credit']) . " ریال";
        }
        
        $db->query("SELECT * FROM customer_items WHERE customer_id = :id", ['id' => $lastCustomerId]);
        $savedItems = $db->getAll();
        if ($savedItems) {
            $testResults[] = "✓ " . count($savedItems) . " محصول در customer_items ثبت شد";
            foreach ($savedItems as $item) {
                $testResults[] = "  - " . $item['item_name'] . " (" . $item['ampere'] . " آمپر) - " . number_format($item['price'] * $item['quantity']) . " ریال";
            }
        }
        
        $db->query("SELECT * FROM customer_used_batteries WHERE customer_id = :id", ['id' => $lastCustomerId]);
        $savedUsed = $db->getAll();
        if ($savedUsed) {
            $testResults[] = "✓ " . count($savedUsed) . " باطری فرسوده در customer_used_batteries ثبت شد";
            foreach ($savedUsed as $used) {
                $testResults[] = "  - " . $used['ampere'] . " آمپر - " . number_format($used['price']) . " ریال";
            }
        }
        
        $testResults[] = "";
        $testResults[] = "✅ تست با موفقیت انجام شد!";
        $testResults[] = "شماره فاکتور ثبت شده: " . $testInvoiceNumber;
        $testResults[] = "ID مشتری: " . $lastCustomerId;
        
        Utils::logSystem("تست کامل فاکتور با موفقیت انجام شد - ID: " . $lastCustomerId, 'info');
        
    } catch (PDOException $e) {
        $db->rollback();
        $errorMsg = "خطا در ثبت فاکتور: " . $e->getMessage();
        $errors[] = $errorMsg;
        $testResults[] = "❌ " . $errorMsg;
        $testResults[] = "Stack trace: " . $e->getTraceAsString();
        Utils::logSystem($errorMsg, 'error');
        Utils::logSystem("Stack trace: " . $e->getTraceAsString(), 'error');
    } catch (Exception $e) {
        $db->rollback();
        $errorMsg = "خطا: " . $e->getMessage();
        $errors[] = $errorMsg;
        $testResults[] = "❌ " . $errorMsg;
        Utils::logSystem($errorMsg, 'error');
    }
    
} catch (Exception $e) {
    $errorMsg = "خطا در اجرای تست: " . $e->getMessage();
    $errors[] = $errorMsg;
    $testResults[] = "❌ " . $errorMsg;
    Utils::logSystem($errorMsg, 'error');
}
$output = ob_get_clean();

?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تست کامل فاکتور - سیستم مدیریت باتری 1804</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: #f5f5f5;
            padding: 20px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .test-container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .test-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
        }
        .test-results {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            padding: 20px;
            margin: 20px 0;
            font-family: 'Courier New', monospace;
            font-size: 14px;
            line-height: 1.8;
            white-space: pre-wrap;
        }
        .success {
            color: #28a745;
            font-weight: bold;
        }
        .error {
            color: #dc3545;
            font-weight: bold;
        }
        .info {
            color: #17a2b8;
        }
        .warning {
            color: #ffc107;
        }
        .btn-test {
            margin: 10px 5px;
        }
        .summary-box {
            background: #e7f3ff;
            border-left: 4px solid #2196F3;
            padding: 15px;
            margin: 20px 0;
            border-radius: 5px;
        }
    </style>
</head>
<body>
    <div class="test-container">
        <div class="test-header">
            <h1><i class="fa-solid fa-flask"></i> تست کامل فاکتور</h1>
            <p class="mb-0">این صفحه تمام فیلدهای فاکتور را تست می‌کند و یک فاکتور کامل ثبت می‌کند</p>
        </div>
        
        <div class="summary-box">
            <h5><i class="fa-solid fa-info-circle"></i> خلاصه تست</h5>
            <ul>
                <li><strong>شماره فاکتور تست:</strong> <?php echo htmlspecialchars($testInvoiceNumber); ?></li>
                <li><strong>تعداد محصولات:</strong> <?php echo count($testData['items']); ?></li>
                <li><strong>تعداد باطری‌های فرسوده:</strong> <?php echo count($testData['used_batteries']); ?></li>
                <li><strong>روش‌های پرداخت:</strong> نقدی، کارتی، چک (2 عدد)، اعتبار</li>
                <li><strong>وضعیت:</strong> 
                    <?php if (empty($errors)): ?>
                        <span class="success">✅ موفق</span>
                    <?php else: ?>
                        <span class="error">❌ خطا</span>
                    <?php endif; ?>
                </li>
            </ul>
        </div>
        
        <div class="test-results">
<?php
foreach ($testResults as $result) {
    $class = 'info';
    if (strpos($result, '✓') !== false) {
        $class = 'success';
    } elseif (strpos($result, '❌') !== false || strpos($result, '⚠') !== false) {
        $class = strpos($result, '⚠') !== false ? 'warning' : 'error';
    }
    echo '<span class="' . $class . '">' . htmlspecialchars($result) . '</span>' . "\n";
}
?>
        </div>
        
        <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <h5><i class="fa-solid fa-exclamation-triangle"></i> خطاها:</h5>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?php echo htmlspecialchars($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
        
        <div class="text-center mt-4">
            <a href="invoice_new.php" class="btn btn-primary btn-test">
                <i class="fa-solid fa-file-invoice"></i> بازگشت به صفحه فاکتور
            </a>
            <a href="dashboard.php" class="btn btn-secondary btn-test">
                <i class="fa-solid fa-home"></i> داشبورد
            </a>
            <button onclick="location.reload()" class="btn btn-success btn-test">
                <i class="fa-solid fa-redo"></i> اجرای مجدد تست
            </button>
        </div>
        
        <?php if (!empty($output)): ?>
        <div class="test-results mt-4">
            <h5>خروجی اضافی:</h5>
            <?php echo htmlspecialchars($output); ?>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>


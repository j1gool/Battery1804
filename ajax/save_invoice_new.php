<?php
/**
 * فایل AJAX برای ثبت فاکتور جدید - نسخه مرتب
 * شامل تمام فیلدهای مورد نیاز
 */
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/services/AccountingInvoiceService.php';
require_once dirname(__DIR__) . '/services/CustomerItemService.php';
require_once dirname(__DIR__) . '/includes/SMSHelper.php';

// اطمینان از شروع سشن برای خواندن توکن CSRF
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی - کاربر باید لاگین باشد
if (!isLoggedIn()) {
    $response = ['success' => false, 'message' => 'لطفا ابتدا وارد شوید.'];
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($response);
    exit;
}

// بررسی رول کاربر - منیجرها نباید دسترسی داشته باشند
if (isset($_SESSION['role']) && $_SESSION['role'] === 'manager') {
    $response = ['success' => false, 'message' => 'دسترسی غیرمجاز.'];
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($response);
    exit;
}

// تابع تبدیل تاریخ به فرمت استاندارد شمسی
function toStandardJalaliFormat($dateStr)
{
    if (empty($dateStr)) return null;
    // This function expects DD/MM/YYYY and converts it to YYYY/MM/DD for backend processing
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

/**
 * تعیین نام و نقش صاحب کیف پول برای ذخیره در user_wallets
 *
 * @return array [user_name|null, user_role|null]
 */
function resolveWalletIdentity(Database $db, $userId, $userName = null, $userRole = null)
{
    $resolvedName = $userName;
    $resolvedRole = $userRole;
    
    if (empty($userId)) {
        return [null, null];
    }
    
    if (!$resolvedRole || !$resolvedName) {
        $db->query("SELECT name FROM users WHERE id = :id AND role = 'manager' LIMIT 1", ['id' => $userId]);
        $manager = $db->getOne();
        if ($manager) {
            $resolvedName = $resolvedName ?: $manager['name'];
            $resolvedRole = 'manager';
        } else {
            $db->query("SELECT name FROM referrers WHERE id = :id LIMIT 1", ['id' => $userId]);
            $referrer = $db->getOne();
            if ($referrer) {
                $resolvedName = $resolvedName ?: $referrer['name'];
                $resolvedRole = 'introducer';
            }
        }
    }
    
    return [$resolvedName, $resolvedRole];
}

// جلوگیری از نمایش مستقیم خطاها در خروجی JSON
if (function_exists('ini_set')) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

// تنظیم header قبل از هر چیز - برای جلوگیری از 403
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// بافر خروجی را فعال می‌کنیم تا هر خروجی ناخواسته جمع‌آوری شود
if (!ob_get_level()) {
    ob_start();
}

// لاگ برای بررسی اینکه درخواست به PHP رسیده است
if (function_exists('Utils::logSystem')) {
    Utils::logSystem("save_invoice_new: Request received - Method: " . $_SERVER['REQUEST_METHOD'] . ", Referrer: " . ($_POST['referrer_id'] ?? 'empty'), 'debug');
}

// هندلر برای خطاهای غیرقابل‌گرفتن (Fatal) تا همیشه JSON برگردد
$__jsonResponse = ['success' => false, 'message' => ''];
register_shutdown_function(function() use (&$__jsonResponse) {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        Utils::logSystem('save_invoice_new FATAL: ' . $error['message'] . ' in ' . $error['file'] . ':' . $error['line'], 'error');
        // پاکسازی خروجی قبلی
        while (ob_get_level() > 0) { ob_end_clean(); }
        $__jsonResponse['message'] = 'خطا در ثبت فاکتور: خطای سیستمی';
        echo json_encode($__jsonResponse);
    }
});

set_error_handler(function($severity, $message, $file, $line) {
    // تبدیل Warning/Notice به لاگ و جلوگیری از خروجی خام
    Utils::logSystem("save_invoice_new ERROR [$severity]: $message in $file:$line", 'error');
    return true; // جلوگیری از نمایش پیش‌فرض
});

/**
 * افزایش موجودی کیف پول و شمارنده فروش کاربر
 *
 * @param Database $db
 * @param int $userId
 * @param float $amount
 * @return array
 */
function incrementUserWallet(Database $db, $userId, $amount, int $count = 1, $userName = null, $userRole = null)
{
    $count = max(1, (int)$count);
    [$resolvedName, $resolvedRole] = resolveWalletIdentity($db, $userId, $userName, $userRole);
    $db->query("
        SELECT 
            COALESCE(balance, 0) AS balance,
            COALESCE(pending_sales_count, 0) AS pending_sales_count,
            COALESCE(lifetime_sales_count, 0) AS lifetime_sales_count,
            COALESCE(notified_count_milestone, 0) AS notified_count_milestone
        FROM user_wallets
        WHERE user_id = :user_id
        FOR UPDATE
    ", ['user_id' => $userId]);

    $previous = $db->getOne() ?: [
        'balance' => 0,
        'pending_sales_count' => 0,
        'lifetime_sales_count' => 0,
        'notified_count_milestone' => 0
    ];

    $db->query("
        INSERT INTO user_wallets (
            user_id, user_name, user_role, balance, pending_sales_count, lifetime_sales_count, notified_count_milestone, created_at, updated_at
        ) VALUES (
            :user_id, :user_name, :user_role, :balance_insert, :count_insert, :count_insert, 0, NOW(), NOW()
        )
        ON DUPLICATE KEY UPDATE 
            user_name = COALESCE(:user_name_update, user_name),
            user_role = COALESCE(:user_role_update, user_role),
            balance = balance + :balance_update,
            pending_sales_count = pending_sales_count + :count_update,
            lifetime_sales_count = lifetime_sales_count + :count_update,
            updated_at = NOW()
    ", [
        'user_id' => $userId,
        'user_name' => $resolvedName,
        'user_role' => $resolvedRole,
        'balance_insert' => $amount,
        'balance_update' => $amount,
        'count_insert' => $count,
        'count_update' => $count,
        'user_name_update' => $resolvedName,
        'user_role_update' => $resolvedRole
    ]);

    $db->query("
        SELECT 
            balance,
            pending_sales_count,
            lifetime_sales_count,
            notified_count_milestone
        FROM user_wallets
        WHERE user_id = :user_id
    ", ['user_id' => $userId]);

    $current = $db->getOne() ?: $previous;

$step = defined('SETTLEMENT_COUNT_STEP') ? max(1, (int)SETTLEMENT_COUNT_STEP) : 5;
$oldPending = (int)($previous['pending_sales_count'] ?? 0);
$newPending = (int)($current['pending_sales_count'] ?? 0);
$prevMilestoneRaw = (int)($previous['notified_count_milestone'] ?? 0);

// Thresholds for milestone notifications (default: 5, 10, 15, 20)
$milestoneThresholds = defined('SETTLEMENT_ALERT_THRESHOLDS')
    ? array_filter(array_map('intval', explode(',', SETTLEMENT_ALERT_THRESHOLDS)))
    : [5, 10, 15, 20];

// Ensure thresholds are unique and sorted
$milestoneThresholds = array_values(array_unique(array_filter($milestoneThresholds, function ($value) {
    return $value > 0;
})));
sort($milestoneThresholds);

// Backward compatibility: previous schema stored step counts (1 => 5, 2 => 10, ...)
$prevMilestone = $prevMilestoneRaw;
if (!empty($milestoneThresholds) && $prevMilestoneRaw > 0 && $prevMilestoneRaw <= 4) {
    $converted = $prevMilestoneRaw * $step;
    if (in_array($converted, $milestoneThresholds, true)) {
        $prevMilestone = $converted;
    }
}

$milestoneTriggered = false;
$triggeredMilestoneValue = null;
foreach ($milestoneThresholds as $threshold) {
    if ($newPending >= $threshold && $threshold > $prevMilestone) {
        $milestoneTriggered = true;
        $triggeredMilestoneValue = $threshold;
        break;
    }
}

if ($milestoneTriggered) {
    $db->query("
        UPDATE user_wallets
        SET notified_count_milestone = :milestone
        WHERE user_id = :user_id
    ", [
        'milestone' => $triggeredMilestoneValue,
        'user_id' => $userId
    ]);
}

    return [
        'previous' => $previous,
        'current' => $current,
        'milestone_triggered' => $milestoneTriggered,
    'milestone_value' => $triggeredMilestoneValue,
    'pending_count' => $newPending,
    'step_size' => $step
    ];
}

/**
 * به‌روزرسانی pending_sales_count برای معرف یا منیجر (همیشه، حتی اگر کمیسیون غیرفعال باشد)
 *
 * @param Database $db
 * @param int $userId
 * @param int $count تعداد باطری‌ها (پیش‌فرض 1)
 * @return void
 */
function incrementPendingSalesCount(Database $db, $userId, $count = 1, $userName = null, $userRole = null)
{
    if (empty($userId) || $count <= 0) {
        return;
    }
    
    $count = max(1, (int)$count);
    [$resolvedName, $resolvedRole] = resolveWalletIdentity($db, $userId, $userName, $userRole);
    
    $db->query("
        INSERT INTO user_wallets (
            user_id, user_name, user_role, pending_sales_count, lifetime_sales_count, created_at, updated_at
        ) VALUES (
            :user_id, :user_name, :user_role, :count_insert, :count_insert2, NOW(), NOW()
        )
        ON DUPLICATE KEY UPDATE 
            user_name = COALESCE(:user_name_update, user_name),
            user_role = COALESCE(:user_role_update, user_role),
            pending_sales_count = pending_sales_count + :count_update,
            lifetime_sales_count = lifetime_sales_count + :count_update2,
            updated_at = NOW()
    ", [
        'user_id' => $userId,
        'user_name' => $resolvedName,
        'user_role' => $resolvedRole,
        'count_insert' => $count,
        'count_insert2' => $count,
        'count_update' => $count,
        'count_update2' => $count,
        'user_name_update' => $resolvedName,
        'user_role_update' => $resolvedRole,
    ]);
}

/**
 * صف کردن ارسال پیامک هشدار تسویه
 *
 * @param string $referrerName
 * @param string $managerName
 * @param int $pendingCount
 */
function queueSettlementAlert($referrerName, $managerName, $pendingCount)
{
    register_shutdown_function(function() use ($referrerName, $managerName, $pendingCount) {
        try {
            $smsHelper = new SMSHelper();
            if ($smsHelper->isEnabled()) {
                $smsHelper->sendSettlementAlert($referrerName, $managerName, $pendingCount);
            }
        } catch (Exception $e) {
            Utils::logSystem("خطا در ارسال هشدار تسویه: " . $e->getMessage(), 'sms_error');
        }
    });
}

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'درخواست نامعتبر است.';
    $buffer = ob_get_clean();
    if (!empty($buffer)) { Utils::logSystem('save_invoice_new stray output: ' . trim($buffer), 'error'); }
    echo json_encode($response);
    exit;
}

// بررسی CSRF
if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
    $response['message'] = 'خطای امنیتی. لطفا صفحه را رفرش کنید.';
    $buffer = ob_get_clean();
    if (!empty($buffer)) { Utils::logSystem('CSRF stray output: ' . trim($buffer), 'error'); }
    echo json_encode($response);
    exit;
}

try {
    $db = Database::getInstance();
    $itemService = new CustomerItemService();
    
    // دریافت و اعتبارسنجی داده‌ها
    $name = Utils::sanitize($_POST['name'] ?? '');
    $phone = Utils::sanitize($_POST['phone'] ?? '');
    $nationalId = Utils::sanitize($_POST['national_id'] ?? '');
    $address = Utils::sanitize($_POST['address'] ?? '');
    $birthDate = Utils::sanitize($_POST['birth_date'] ?? '');
    $purchaseDate = Utils::sanitize($_POST['purchase_date'] ?? '');
    $warrantyDate = Utils::sanitize($_POST['warranty_date'] ?? '');
$discountAmount = filter_var(str_replace(',', '', $_POST['discount_amount'] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
$discountPercentInput = isset($_POST['discount_percent']) ? str_replace(',', '.', $_POST['discount_percent']) : '';
$discountPercent = is_numeric($discountPercentInput) ? (float)$discountPercentInput : 0.0;
if ($discountPercent < 0) {
    $discountPercent = 0;
} elseif ($discountPercent > 100) {
    $discountPercent = 100;
}
    $settlementAdjustment = isset($_POST['settlement_adjustment'])
        ? (int)filter_var(str_replace(',', '', $_POST['settlement_adjustment']), FILTER_SANITIZE_NUMBER_INT)
        : 0;
    
    // بررسی فروش مستقیم منیجر
    $referrerIdRaw = $_POST['referrer_id'] ?? '';
    $isDirectSale = false;
    $directSaleManagerId = null;
    $referrerId = null;
    
    // لاگ برای دیباگ (موقت)
    Utils::logSystem("save_invoice_new: referrer_id_raw='{$referrerIdRaw}'", 'debug');
    
    if (!empty($referrerIdRaw)) {
        // اگر با M_ شروع شود = فروش مستقیم منیجر
        if (strpos($referrerIdRaw, 'M_') === 0) {
            $isDirectSale = true;
            $directSaleManagerId = (int)str_replace('M_', '', $referrerIdRaw);
            $referrerId = null; // در فروش مستقیم، معرف نداریم
        } elseif (preg_match('/^09\d{9}$/', $referrerIdRaw)) {
            // شماره تماس است - باید به ID تبدیل شود
            $db->query("SELECT id FROM referrers WHERE phone = :phone LIMIT 1", ['phone' => $referrerIdRaw]);
            $referrerData = $db->getOne();
            if ($referrerData && isset($referrerData['id'])) {
                $referrerId = (int)$referrerData['id'];
            } else {
                // اگر معرف پیدا نشد، ممکن است شماره منیجر باشد
                $db->query("SELECT id FROM users WHERE phone = :phone AND role = 'manager' LIMIT 1", ['phone' => $referrerIdRaw]);
                $managerData = $db->getOne();
                if ($managerData && isset($managerData['id'])) {
                    $isDirectSale = true;
                    $directSaleManagerId = (int)$managerData['id'];
                    $referrerId = null;
                }
            }
        } elseif (preg_match('/^\d+$/', $referrerIdRaw)) {
            // عدد است - ابتدا به عنوان ID بررسی کن
            $potentialId = (int)$referrerIdRaw;
            
            try {
                // بررسی اینکه آیا این ID یک معرف معتبر است
                $db->query("SELECT id FROM referrers WHERE id = :id LIMIT 1", ['id' => $potentialId]);
                $referrerData = $db->getOne();
                if ($referrerData && isset($referrerData['id'])) {
                    $referrerId = $potentialId;
                } else {
                    // اگر ID معرف نبود، به عنوان referral_code بررسی کن
                    $referralCode = (string)$referrerIdRaw;
                    
                    try {
                        // ابتدا در جدول referrers جستجو کن
                        $db->query("SELECT id FROM referrers WHERE referral_code = :code LIMIT 1", ['code' => $referralCode]);
                        $referrerData = $db->getOne();
                        if ($referrerData && isset($referrerData['id'])) {
                            $referrerId = (int)$referrerData['id'];
                        } else {
                            // اگر در referrers پیدا نشد، در جدول users (منیجرها) جستجو کن
                            $db->query("SELECT id FROM users WHERE role = 'manager' AND referral_code = :code LIMIT 1", ['code' => $referralCode]);
                            $managerData = $db->getOne();
                            if ($managerData && isset($managerData['id'])) {
                                $isDirectSale = true;
                                $directSaleManagerId = (int)$managerData['id'];
                                $referrerId = null;
                            } else {
                                // اگر هیچ کدام پیدا نشد، به عنوان ID استفاده کن (برای سازگاری با کد قدیمی)
                                $referrerId = $potentialId;
                            }
                        }
                    } catch (Exception $e) {
                        // اگر query fail شد، به عنوان ID استفاده کن
                        Utils::logSystem("Error searching referral_code '{$referralCode}': " . $e->getMessage(), 'error');
                        $referrerId = $potentialId;
                    }
                }
            } catch (Exception $e) {
                // اگر query fail شد، به عنوان referral_code بررسی کن
                Utils::logSystem("Error searching referrer ID '{$potentialId}': " . $e->getMessage(), 'error');
                $referralCode = (string)$referrerIdRaw;
                try {
                    $db->query("SELECT id FROM referrers WHERE referral_code = :code LIMIT 1", ['code' => $referralCode]);
                    $referrerData = $db->getOne();
                    if ($referrerData && isset($referrerData['id'])) {
                        $referrerId = (int)$referrerData['id'];
                    } else {
                        $db->query("SELECT id FROM users WHERE role = 'manager' AND referral_code = :code LIMIT 1", ['code' => $referralCode]);
                        $managerData = $db->getOne();
                        if ($managerData && isset($managerData['id'])) {
                            $isDirectSale = true;
                            $directSaleManagerId = (int)$managerData['id'];
                            $referrerId = null;
                        }
                    }
                } catch (Exception $e2) {
                    Utils::logSystem("Error searching referral_code '{$referralCode}': " . $e2->getMessage(), 'error');
                }
            }
        } else {
            // رشته است - به عنوان referral_code بررسی کن
            $referralCode = trim($referrerIdRaw);
            
            // ابتدا در جدول referrers جستجو کن
            $db->query("SELECT id FROM referrers WHERE referral_code = :code LIMIT 1", ['code' => $referralCode]);
            $referrerData = $db->getOne();
            if ($referrerData && isset($referrerData['id'])) {
                $referrerId = (int)$referrerData['id'];
            } else {
                // اگر در referrers پیدا نشد، در جدول users (منیجرها) جستجو کن
                $db->query("SELECT id FROM users WHERE role = 'manager' AND referral_code = :code LIMIT 1", ['code' => $referralCode]);
                $managerData = $db->getOne();
                if ($managerData && isset($managerData['id'])) {
                    $isDirectSale = true;
                    $directSaleManagerId = (int)$managerData['id'];
                    $referrerId = null;
                }
            }
        }
    }
    
    $referrerName = Utils::sanitize($_POST['referrer_info'] ?? '');
    $organizationId = !empty($_POST['organization_id']) ? (int)$_POST['organization_id'] : null;
    $notes = Utils::sanitize($_POST['notes'] ?? '');
    $financialSettlement = !empty($_POST['financial_settlement']) && $_POST['financial_settlement'] === '1';

    // محصولات و باطری‌های فرسوده
    $rawItems = $_POST['items'] ?? [];
    if (!is_array($rawItems)) {
        $rawItems = [];
    }
    $normalizedItems = $itemService->normalizeItems($rawItems);
    if (empty($normalizedItems)) {
        $response['message'] = 'حداقل یک باطری/محصول باید ثبت شود.';
        echo json_encode($response);
        exit;
    }

    $rawUsedBatteries = $_POST['used_batteries'] ?? [];
    if (!is_array($rawUsedBatteries)) {
        $rawUsedBatteries = [];
    }
    $normalizedUsedBatteries = $itemService->normalizeUsedBatteries($rawUsedBatteries);

    $usedBatteryReceived = empty($normalizedUsedBatteries) ? 0 : 1;
    $primaryItem = $normalizedItems[0];
    $newBatteryAmpere = $primaryItem['ampere'] ?? '';
    $newBatteryType = $primaryItem['item_name'] ?? '';
    $batterySerialNumber = $primaryItem['serial_number'] ?? '';

    $usedBatteryAmpere = $normalizedUsedBatteries[0]['ampere'] ?? null;
    $usedBatteryType = null;
    if (empty($normalizedUsedBatteries)) {
        $usedBatteryDesc = null;
    } else {
        $usedBatteryLabels = array_map(function ($battery) {
            $amp = $battery['ampere'] ?? '';
            $price = (int)($battery['price'] ?? 0);
            if ($amp === '' && $price <= 0) {
                return null;
            }
            $label = $amp !== '' ? "{$amp} آمپر" : '';
            if ($price > 0) {
                $label .= ($label !== '' ? ' - ' : '') . number_format($price) . ' ریال';
            }
            return $label;
        }, array_filter($normalizedUsedBatteries, function ($battery) {
            return !empty($battery['ampere']) || (int)($battery['price'] ?? 0) > 0;
        }));

        $usedBatteryLabels = array_filter($usedBatteryLabels);
        $usedBatteryDesc = empty($usedBatteryLabels) ? null : implode(' ؛ ', $usedBatteryLabels);
    }
    
    $totals = $itemService->calculateTotals($normalizedItems, $normalizedUsedBatteries);
    $itemsTotal = $totals['items_total'];
    $totalAmount = $totals['payable_total'];
    
    // محاسبه تعداد کل باطری‌ها (قبل از try block)
    $totalBatteryCount = 0;
    foreach ($normalizedItems as $item) {
        $totalBatteryCount += max(1, (int)($item['quantity'] ?? 1));
    }

    if ($discountAmount <= 0 && $discountPercent > 0) {
        $discountAmount = (int)round($totalAmount * ($discountPercent / 100));
    }
    if ($discountAmount > $totalAmount) {
        $discountAmount = $totalAmount;
    }

    // اطلاعات پرداخت
    $paymentCash = filter_var(str_replace(',', '', $_POST['payment_cash'] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
    $paymentCard = filter_var(str_replace(',', '', $_POST['payment_card'] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
    
    // اطلاعات چک‌ها
    $checkData = [];
    $totalCheckPayment = 0;
    for ($i = 1; $i <= 5; $i++) {
        $checkAmount = filter_var(str_replace(',', '', $_POST["check_{$i}_amount"] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
        $totalCheckPayment += $checkAmount;
        
        $checkData["check_{$i}_amount"] = $checkAmount;
        $checkData["check_{$i}_bank_name"] = Utils::sanitize($_POST["check_{$i}_bank_name"] ?? '');
        $checkData["check_{$i}_branch_code"] = Utils::sanitize($_POST["check_{$i}_branch_code"] ?? '');
        $checkData["check_{$i}_serial_number"] = Utils::sanitize($_POST["check_{$i}_serial_number"] ?? '');
        $checkData["check_{$i}_sayadi_id"] = Utils::sanitize($_POST["check_{$i}_sayadi_id"] ?? '');
        $checkData["check_{$i}_account_number"] = Utils::sanitize($_POST["check_{$i}_account_number"] ?? '');
        
        // تاریخ‌های چک
        $checkReceivedDate = Utils::sanitize($_POST["check_{$i}_received_date"] ?? '');
        $checkDueDate = Utils::sanitize($_POST["check_{$i}_due_date"] ?? '');
        
        $checkData["check_{$i}_received_date"] = empty($checkReceivedDate) ? null : toStandardJalaliFormat($checkReceivedDate);
        $checkData["check_{$i}_due_date"] = empty($checkDueDate) ? null : toStandardJalaliFormat($checkDueDate);
    }
    
    // اعتبار
    $creditDueDate = Utils::sanitize($_POST['credit_due_date'] ?? '');
    $creditNotes = Utils::sanitize($_POST['credit_notes'] ?? '');
    
    // اعتبارسنجی
    if (empty($name)) {
        $response['message'] = 'نام و نام خانوادگی الزامی است.';
        echo json_encode($response);
        exit;
    }
    
    if (empty($phone)) {
        $response['message'] = 'شماره تماس الزامی است.';
        echo json_encode($response);
        exit;
    }
    
    if (!Utils::validatePhone($phone)) {
        $response['message'] = 'شماره تماس باید با 09 شروع شده و 11 رقم باشد.';
        echo json_encode($response);
        exit;
    }
    
    if (!empty($nationalId) && !Utils::validateNationalId($nationalId)) {
        $response['message'] = 'کد ملی وارد شده معتبر نیست.';
        echo json_encode($response);
        exit;
    }
    
    // Allow negative totals for creditor (bostankar) scenario
    // Negative totalAmount means old battery value > new purchase (company owes customer)
    // No validation needed - negative values are valid for creditor cases
    
    // تولید شماره فاکتور
    $db->query("SELECT MAX(CAST(invoice_number AS UNSIGNED)) as last_num FROM customers WHERE invoice_number REGEXP '^[0-9]+$'");
    $result = $db->getOne();
    $lastInvoiceNum = ($result && isset($result['last_num'])) ? $result['last_num'] : 0;
    $nextNum = $lastInvoiceNum + 1;
    $invoiceNumber = str_pad($nextNum, 2, '0', STR_PAD_LEFT);
    
    // تبدیل تاریخ‌ها
    $birthDateJalali = empty($birthDate) ? null : toStandardJalaliFormat($birthDate);
    $purchaseDateJalali = toStandardJalaliFormat($purchaseDate);
    $warrantyDateJalali = empty($warrantyDate) ? null : toStandardJalaliFormat($warrantyDate);
    $creditDueDateJalali = empty($creditDueDate) ? null : toStandardJalaliFormat($creditDueDate);
    
    // محاسبه مبالغ - Allow negative totals (credit/bostankar scenario)
    // Net Balance = (New Items Total) - (Old Battery Total + Discounts)
    $finalAmountBeforeDiscount = $totalAmount - $discountAmount;
    $finalAmount = $finalAmountBeforeDiscount + $settlementAdjustment;
    $totalPaid = $paymentCash + $paymentCard + $totalCheckPayment;
    
    // Debtor/Creditor Logic:
    // - If finalAmount is POSITIVE: Customer owes money (Debtor/بدهکار)
    // - If finalAmount is NEGATIVE: Company owes customer (Creditor/بستانکار)
    // Payment credit only applies when customer owes (positive finalAmount)
    // If finalAmount is negative, customer is creditor, so payment_credit = 0
    if ($finalAmount > 0) {
        // Customer is debtor - calculate remaining credit
        $paymentCredit = max(0, $finalAmount - $totalPaid);
    } else {
        // Customer is creditor - no payment credit (company owes them)
        $paymentCredit = 0;
    }
    
    // شروع تراکنش
    $db->beginTransaction();
    
    try {
        // ثبت فاکتور
        $db->query("
            INSERT INTO customers (
                name, phone, national_id, birth_date, address, purchase_date, warranty_date, 
                referrer_id, operator_id, referrer_name, organization_id, invoice_number, 
                new_battery_ampere, new_battery_type, battery_serial, 
                used_battery_ampere, used_battery_type, used_battery_desc, used_battery_received, 
                total_amount, settlement_adjustment, discount_amount, payment_cash, payment_card, payment_check, 
                payment_credit, credit_due_date, credit_notes, notes,
                check_1_amount, check_1_bank_name, check_1_branch_code, check_1_received_date, check_1_due_date, check_1_serial_number, check_1_sayadi_id, check_1_account_number,
                check_2_amount, check_2_bank_name, check_2_branch_code, check_2_received_date, check_2_due_date, check_2_serial_number, check_2_sayadi_id, check_2_account_number,
                check_3_amount, check_3_bank_name, check_3_branch_code, check_3_received_date, check_3_due_date, check_3_serial_number, check_3_sayadi_id, check_3_account_number,
                check_4_amount, check_4_bank_name, check_4_branch_code, check_4_received_date, check_4_due_date, check_4_serial_number, check_4_sayadi_id, check_4_account_number,
                check_5_amount, check_5_bank_name, check_5_branch_code, check_5_received_date, check_5_due_date, check_5_serial_number, check_5_sayadi_id, check_5_account_number,
                created_at
            ) VALUES (
                :name, :phone, :nationalId, :birthDate, :address, :purchaseDate, :warrantyDate,
                :referrerId, :operatorId, :referrerName, :organizationId, :invoiceNumber,
                :newBatteryAmpere, :newBatteryType, :batterySerialNumber,
                :usedBatteryAmpere, :usedBatteryType, :usedBatteryDesc, :usedBatteryReceived,
                :totalAmount, :settlementAdjustment, :discountAmount, :paymentCash, :paymentCard, :paymentCheck,
                :paymentCredit, :creditDueDate, :creditNotes, :notes,
                :check_1_amount, :check_1_bank_name, :check_1_branch_code, :check_1_received_date, :check_1_due_date, :check_1_serial_number, :check_1_sayadi_id, :check_1_account_number,
                :check_2_amount, :check_2_bank_name, :check_2_branch_code, :check_2_received_date, :check_2_due_date, :check_2_serial_number, :check_2_sayadi_id, :check_2_account_number,
                :check_3_amount, :check_3_bank_name, :check_3_branch_code, :check_3_received_date, :check_3_due_date, :check_3_serial_number, :check_3_sayadi_id, :check_3_account_number,
                :check_4_amount, :check_4_bank_name, :check_4_branch_code, :check_4_received_date, :check_4_due_date, :check_4_serial_number, :check_4_sayadi_id, :check_4_account_number,
                :check_5_amount, :check_5_bank_name, :check_5_branch_code, :check_5_received_date, :check_5_due_date, :check_5_serial_number, :check_5_sayadi_id, :check_5_account_number,
                NOW()
            )
        ", array_merge([
            'name' => $name,
            'phone' => $phone,
            'nationalId' => !empty($nationalId) ? $nationalId : null,
            'birthDate' => $birthDateJalali,
            'address' => $address,
            'purchaseDate' => $purchaseDateJalali,
            'warrantyDate' => $warrantyDateJalali,
            'referrerId' => $referrerId,
            'operatorId' => $isDirectSale ? $directSaleManagerId : null,
            'referrerName' => $referrerName,
            'organizationId' => $organizationId,
            'invoiceNumber' => $invoiceNumber,
            'newBatteryAmpere' => $newBatteryAmpere,
            'newBatteryType' => $newBatteryType,
            'batterySerialNumber' => $batterySerialNumber,
            'usedBatteryAmpere' => $usedBatteryAmpere,
            'usedBatteryType' => $usedBatteryType,
            'usedBatteryDesc' => $usedBatteryDesc,
            'usedBatteryReceived' => $usedBatteryReceived,
            'totalAmount' => $totalAmount,
            'settlementAdjustment' => $settlementAdjustment,
            'discountAmount' => $discountAmount,
            'paymentCash' => $paymentCash,
            'paymentCard' => $paymentCard,
            'paymentCheck' => $totalCheckPayment,
            'paymentCredit' => $paymentCredit,
            'creditDueDate' => $creditDueDateJalali,
            'creditNotes' => $creditNotes,
            'notes' => $notes
        ], $checkData));
        
        $customerId = $db->lastInsertId();

        if ($financialSettlement) {
            try {
                $existingCustomer = $db->query("
                    SELECT id FROM customers 
                    WHERE phone = :phone AND id != :currentId 
                    ORDER BY id DESC LIMIT 1
                ", [
                    'phone' => $phone,
                    'currentId' => $customerId
                ])->getOne();

                if ($existingCustomer) {
                    $db->query("
                        UPDATE customers 
                        SET payment_credit = 0, credit_due_date = NULL, 
                            credit_notes = CONCAT(COALESCE(credit_notes, ''), '\nتسویه شده در تاریخ: ', NOW())
                        WHERE id = :customerId
                    ", ['customerId' => $existingCustomer['id']]);

                    Utils::logSystem("وضعیت مالی مشتری با ID {$existingCustomer['id']} تسویه شد", 'info');
                }
            } catch (Exception $e) {
                Utils::logSystem("خطا در به‌روزرسانی وضعیت مالی مشتری: " . $e->getMessage(), 'error');
            }
        }

        $itemService->saveItems($customerId, $normalizedItems, true);
        $itemService->saveUsedBatteries($customerId, $normalizedUsedBatteries, true);

        try {
            $accountingService = new AccountingInvoiceService();
            $accountingService->syncFromCustomer($customerId);
        } catch (Throwable $syncError) {
            Utils::logSystem('Accounting sync failed: ' . $syncError->getMessage(), 'warning');
        }
        
        // مدیریت فروش مستقیم منیجر
        if ($isDirectSale && $directSaleManagerId) {
            // همیشه pending_sales_count منیجر را به تعداد باطری‌ها اضافه کن
            incrementPendingSalesCount($db, $directSaleManagerId, $totalBatteryCount);
            Utils::logSystem("pending_sales_count برای منیجر (ID: $directSaleManagerId) به تعداد $totalBatteryCount به‌روزرسانی شد", 'info');
            
            Utils::logSystem("شروع ثبت کمیسیون فروش مستقیم برای منیجر ID: $directSaleManagerId", 'commission_debug');
            
            try {
                $servicePath = __DIR__ . '/../Manager/services/CommissionService.php';
                Utils::logSystem("بررسی وجود CommissionService: " . (file_exists($servicePath) ? 'موجود' : 'موجود نیست'), 'commission_debug');
                
                if (file_exists($servicePath)) {
                    require_once $servicePath;
                    
                    if (class_exists('CommissionService')) {
                        $commissionService = new CommissionService();
                        
                        // بررسی فعال بودن سیستم کمیسیون
                        $isActive = $commissionService->isCommissionSystemActive();
                        Utils::logSystem("سیستم کمیسیون فعال است: " . ($isActive ? 'بله' : 'خیر'), 'commission_debug');
                        
                        if ($isActive) {
                            // در فروش مستقیم، منیجر فقط کمیسیون معرف را دریافت می‌کند
                            $referrerCommission = $commissionService->calculateCommission($finalAmount, 'referrer');
                            $managerCommission = 0; // در فروش مستقیم، کمیسیون منیجر صفر است
                            
                            Utils::logSystem("فروش مستقیم - کمیسیون معرف (به منیجر): $referrerCommission", 'commission_debug');
                            
                            // ثبت در جدول commissions با referrer_id = NULL (فروش مستقیم)
                            $db->query("
                                INSERT INTO commissions (
                                    customer_id, referrer_id, manager_id, sale_amount,
                                    referrer_commission, manager_commission,
                                    referrer_status, manager_status
                                ) VALUES (
                                    :customer_id, NULL, :manager_id, :sale_amount,
                                    :referrer_commission, 0,
                                    'pending', 'pending'
                                )
                            ", [
                                'customer_id' => $customerId,
                                'manager_id' => $directSaleManagerId,
                                'sale_amount' => $finalAmount,
                                'referrer_commission' => $referrerCommission
                            ]);
                            
                            $walletChange = incrementUserWallet($db, $directSaleManagerId, $referrerCommission);
                            $managerOldBalanceAmount = $walletChange['previous']['balance'] ?? 0;
                            $managerNewBalanceAmount = $walletChange['current']['balance'] ?? 0;
                            $managerPendingCount = (int)($walletChange['pending_count'] ?? 0);
                            
                            Utils::logSystem("کمیسیون فروش مستقیم ثبت شد: منیجر={$referrerCommission} ریال (کمیسیون معرف) | موجودی جدید: {$managerNewBalanceAmount}", 'info');
                            
                            if (!empty($walletChange['milestone_triggered'])) {
                                $db->query("SELECT name FROM users WHERE id = :id", ['id' => $directSaleManagerId]);
                                $mgrData = $db->getOne();
                                $managerNameForSMS = $mgrData ? $mgrData['name'] : 'نامشخص';
                                
                                queueSettlementAlert($managerNameForSMS, $managerNameForSMS, $managerPendingCount);
                                
                                Utils::logSystem(
                                    "هشدار تسویه برای منیجر '{$managerNameForSMS}' (فروش مستقیم) ارسال شد. تعداد فروش در انتظار: {$managerPendingCount}",
                                    'settlement_alert'
                                );
                            }
                        }
                    }
                } else {
                    // اگر CommissionService وجود نداشت، از روش دستی استفاده کن
                    Utils::logSystem("CommissionService وجود ندارد - استفاده از روش دستی برای فروش مستقیم", 'commission_debug');
                    
                    $db->query("SELECT setting_key, setting_value FROM commission_settings WHERE setting_key IN ('referrer_percentage', 'system_active')");
                    $settings = $db->getAll();
                    $settingsArray = [];
                    foreach ($settings as $setting) {
                        $settingsArray[$setting['setting_key']] = floatval($setting['setting_value']);
                    }
                    
                    if (isset($settingsArray['system_active']) && $settingsArray['system_active'] == 1) {
                        $referrerPercent = $settingsArray['referrer_percentage'] ?? 5;
                        $referrerCommission = $finalAmount * ($referrerPercent / 100);
                        
                        Utils::logSystem("فروش مستقیم (روش دستی) - کمیسیون معرف: $referrerCommission (درصد: $referrerPercent%)", 'commission_debug');
                        
                        // ثبت در جدول commissions
                        $db->query("
                            INSERT INTO commissions (
                                customer_id, referrer_id, manager_id, sale_amount,
                                referrer_commission, manager_commission,
                                referrer_status, manager_status
                            ) VALUES (
                                :customer_id, NULL, :manager_id, :sale_amount,
                                :referrer_commission, 0,
                                'pending', 'pending'
                            )
                        ", [
                            'customer_id' => $customerId,
                            'manager_id' => $directSaleManagerId,
                            'sale_amount' => $finalAmount,
                            'referrer_commission' => $referrerCommission
                        ]);
                        
                        $walletChange = incrementUserWallet($db, $directSaleManagerId, $referrerCommission);
                        $managerNewBalanceAmount = $walletChange['current']['balance'] ?? 0;
                        $managerPendingCount = (int)($walletChange['pending_count'] ?? 0);
                        
                        Utils::logSystem("کمیسیون فروش مستقیم ثبت شد (روش دستی): منیجر={$referrerCommission} ریال | موجودی جدید: {$managerNewBalanceAmount}", 'info');
                        
                        if (!empty($walletChange['milestone_triggered'])) {
                            $db->query("SELECT name FROM users WHERE id = :id", ['id' => $directSaleManagerId]);
                            $mgrData = $db->getOne();
                            $managerNameForSMS = $mgrData ? $mgrData['name'] : 'نامشخص';
                            
                            queueSettlementAlert($managerNameForSMS, $managerNameForSMS, $managerPendingCount);
                            
                            Utils::logSystem("هشدار تسویه برای منیجر '{$managerNameForSMS}' (فروش مستقیم - دستی) ارسال شد. تعداد فروش در انتظار: {$managerPendingCount}", 'settlement_alert');
                        }
                    } else {
                        Utils::logSystem("سیستم کمیسیون غیرفعال است - کمیسیون فروش مستقیم ثبت نشد", 'commission_warning');
                    }
                }
            } catch (Exception $e) {
                Utils::logSystem("خطا در ثبت کمیسیون فروش مستقیم: " . $e->getMessage(), 'commission_error');
                Utils::logSystem("Stack trace: " . $e->getTraceAsString(), 'commission_error');
            }
        }
        // به‌روزرسانی تعداد معرفی‌های معرف (فقط برای فروش با معرف)
        elseif ($referrerId) {
            // همیشه pending_sales_count معرف را به تعداد باطری‌ها اضافه کن
            incrementPendingSalesCount($db, $referrerId, $totalBatteryCount);
            
            // بررسی اینکه آیا معرف منیجر دارد یا نه
            $db->query("SELECT manager_id FROM referrers WHERE id = :id", ['id' => $referrerId]);
            $referrerData = $db->getOne();
            
            // اگر معرف منیجر داشته باشد، pending_sales_count منیجر را هم به تعداد باطری‌ها اضافه کن
            if ($referrerData && !empty($referrerData['manager_id'])) {
                $managerId = $referrerData['manager_id'];
                incrementPendingSalesCount($db, $managerId, $totalBatteryCount);
                Utils::logSystem("pending_sales_count برای معرف (ID: $referrerId) و منیجر (ID: $managerId) به تعداد $totalBatteryCount به‌روزرسانی شد", 'info');
            } else {
                Utils::logSystem("pending_sales_count برای معرف (ID: $referrerId) به تعداد $totalBatteryCount به‌روزرسانی شد", 'info');
            }
            
            Utils::logSystem("شروع ثبت کمیسیون برای معرف ID: $referrerId", 'commission_debug');
            
            // محاسبه و ثبت کمیسیون
            try {
                // بررسی وجود سرویس کمیسیون
                $servicePath = __DIR__ . '/../Manager/services/CommissionService.php';
                Utils::logSystem("مسیر سرویس: $servicePath - وجود دارد: " . (file_exists($servicePath) ? 'بله' : 'خیر'), 'commission_debug');
                
                if (file_exists($servicePath)) {
                    require_once $servicePath;
                    
                    if (class_exists('CommissionService')) {
                        Utils::logSystem("کلاس CommissionService موجود است", 'commission_debug');
                        $commissionService = new CommissionService();
                        
                        // بررسی فعال بودن سیستم کمیسیون
                        $isActive = $commissionService->isCommissionSystemActive();
                        Utils::logSystem("سیستم کمیسیون فعال است: " . ($isActive ? 'بله' : 'خیر'), 'commission_debug');
                        
                        if ($isActive) {
                            // دریافت اطلاعات معرف برای یافتن منیجر
                            $db->query("SELECT manager_id FROM referrers WHERE id = :id", ['id' => $referrerId]);
                            $referrerData = $db->getOne();
                            
                            if ($referrerData && !empty($referrerData['manager_id'])) {
                                $managerId = $referrerData['manager_id'];
                                
                                // محاسبه کمیسیون با استفاده از سرویس
                                $referrerCommission = $commissionService->calculateCommission($finalAmount, 'referrer');
                                $managerCommission = $commissionService->calculateCommission($finalAmount, 'manager');
                                
                                Utils::logSystem("مقادیر محاسبه‌شده - معرف: $referrerCommission، منیجر: $managerCommission، مبلغ فروش: $finalAmount", 'commission_debug');
                                
                                // ثبت کمیسیون در جدول commissions
                                try {
                                    $db->query("
                                        INSERT INTO commissions (
                                            customer_id, referrer_id, manager_id, sale_amount,
                                            referrer_commission, manager_commission,
                                            referrer_status, manager_status
                                        ) VALUES (
                                            :customer_id, :referrer_id, :manager_id, :sale_amount,
                                            :referrer_commission, :manager_commission,
                                            'pending', 'pending'
                                        )
                                    ", [
                                        'customer_id' => $customerId,
                                        'referrer_id' => $referrerId,
                                        'manager_id' => $managerId,
                                        'sale_amount' => $finalAmount,
                                        'referrer_commission' => $referrerCommission,
                                        'manager_commission' => $managerCommission
                                    ]);
                                    Utils::logSystem("کمیسیون در جدول commissions ثبت شد", 'commission_debug');
                                } catch (Exception $e) {
                                    Utils::logSystem("خطا در INSERT commissions: " . $e->getMessage(), 'commission_error');
                                    throw $e;
                                }
                                
                                $refWalletChange = incrementUserWallet($db, $referrerId, $referrerCommission);
                                $managerWalletChange = incrementUserWallet($db, $managerId, $managerCommission);
                                
                                Utils::logSystem(
                                    "کمیسیون ثبت شد: معرف={$referrerCommission} ریال، منیجر={$managerCommission} ریال | PendingRef={$refWalletChange['pending_count']} | PendingMgr={$managerWalletChange['pending_count']}",
                                    'info'
                                );
                                
                                if (!empty($refWalletChange['milestone_triggered'])) {
                                    $db->query("SELECT name FROM referrers WHERE id = :id", ['id' => $referrerId]);
                                    $refData = $db->getOne();
                                    $referrerNameForSMS = $refData ? $refData['name'] : 'نامشخص';
                                    
                                    $db->query("SELECT name FROM users WHERE id = :id", ['id' => $managerId]);
                                    $mgrData = $db->getOne();
                                    $managerNameForSMS = $mgrData ? $mgrData['name'] : 'نامشخص';
                                    
                                    queueSettlementAlert($referrerNameForSMS, $managerNameForSMS, (int)$refWalletChange['pending_count']);
                                    
                                    Utils::logSystem(
                                        "هشدار تسویه برای معرف '{$referrerNameForSMS}' ارسال شد. تعداد فروش در انتظار: {$refWalletChange['pending_count']}",
                                        'settlement_alert'
                                    );
                                }
                                
                                if (!empty($managerWalletChange['milestone_triggered'])) {
                                    $db->query("SELECT name FROM referrers WHERE id = :id", ['id' => $referrerId]);
                                    $refData = $db->getOne();
                                    $referrerNameForSMS = $refData ? $refData['name'] : 'نامشخص';
                                    
                                    $db->query("SELECT name FROM users WHERE id = :id", ['id' => $managerId]);
                                    $mgrData = $db->getOne();
                                    $managerNameForSMS = $mgrData ? $mgrData['name'] : 'نامشخص';
                                    
                                    queueSettlementAlert($managerNameForSMS, $managerNameForSMS, (int)$managerWalletChange['pending_count']);
                                    
                                    Utils::logSystem(
                                        "هشدار تسویه برای منیجر '{$managerNameForSMS}' ارسال شد. تعداد فروش در انتظار: {$managerWalletChange['pending_count']}",
                                        'settlement_alert'
                                    );
                                }
                            }
                        }
                    }
                } else {
                    Utils::logSystem("سرویس کمیسیون وجود ندارد - استفاده از روش دستی", 'commission_debug');
                    // استفاده از روش دستی در صورت نبودن سرویس
                    $db->query("SELECT setting_key, setting_value FROM commission_settings WHERE setting_key IN ('referrer_percentage', 'manager_percentage', 'system_active')");
                    $settings = $db->getAll();
                    $settingsArray = [];
                    foreach ($settings as $setting) {
                        $settingsArray[$setting['setting_key']] = floatval($setting['setting_value']);
                    }
                    
                    if (isset($settingsArray['system_active']) && $settingsArray['system_active'] == 1) {
                        $referrerPercent = $settingsArray['referrer_percentage'] ?? 0;
                        $managerPercent = $settingsArray['manager_percentage'] ?? 0;
                        
                        $db->query("SELECT manager_id FROM referrers WHERE id = :id", ['id' => $referrerId]);
                        $referrerData = $db->getOne();
                        
                        if ($referrerData && !empty($referrerData['manager_id'])) {
                            $managerId = $referrerData['manager_id'];
                            
                            $referrerCommission = $finalAmount * ($referrerPercent / 100);
                            $managerCommission = $finalAmount * ($managerPercent / 100);
                            
                            $db->query("
                                INSERT INTO commissions (
                                    customer_id, referrer_id, manager_id, sale_amount,
                                    referrer_commission, manager_commission,
                                    referrer_status, manager_status
                                ) VALUES (
                                    :customer_id, :referrer_id, :manager_id, :sale_amount,
                                    :referrer_commission, :manager_commission,
                                    'pending', 'pending'
                                )
                            ", [
                                'customer_id' => $customerId,
                                'referrer_id' => $referrerId,
                                'manager_id' => $managerId,
                                'sale_amount' => $finalAmount,
                                'referrer_commission' => $referrerCommission,
                                'manager_commission' => $managerCommission
                            ]);
                            
                            $refWalletChange = incrementUserWallet($db, $referrerId, $referrerCommission);
                            $managerWalletChange = incrementUserWallet($db, $managerId, $managerCommission);
                            
                            Utils::logSystem(
                                "کمیسیون ثبت شد: معرف={$referrerCommission} ریال، منیجر={$managerCommission} ریال | PendingRef={$refWalletChange['pending_count']} | PendingMgr={$managerWalletChange['pending_count']}",
                                'info'
                            );
                            
                            if (!empty($refWalletChange['milestone_triggered'])) {
                                $db->query("SELECT name FROM referrers WHERE id = :id", ['id' => $referrerId]);
                                $refData = $db->getOne();
                                $referrerNameForSMS = $refData ? $refData['name'] : 'نامشخص';
                                
                                $db->query("SELECT name FROM users WHERE id = :id", ['id' => $managerId]);
                                $mgrData = $db->getOne();
                                $managerNameForSMS = $mgrData ? $mgrData['name'] : 'نامشخص';
                                
                                queueSettlementAlert($referrerNameForSMS, $managerNameForSMS, (int)$refWalletChange['pending_count']);
                                
                                Utils::logSystem(
                                    "هشدار تسویه برای معرف '{$referrerNameForSMS}' ارسال شد. تعداد فروش در انتظار: {$refWalletChange['pending_count']}",
                                    'settlement_alert'
                                );
                            }
                            
                            if (!empty($managerWalletChange['milestone_triggered'])) {
                                $db->query("SELECT name FROM referrers WHERE id = :id", ['id' => $referrerId]);
                                $refData = $db->getOne();
                                $referrerNameForSMS = $refData ? $refData['name'] : 'نامشخص';
                                
                                $db->query("SELECT name FROM users WHERE id = :id", ['id' => $managerId]);
                                $mgrData = $db->getOne();
                                $managerNameForSMS = $mgrData ? $mgrData['name'] : 'نامشخص';
                                
                                queueSettlementAlert($managerNameForSMS, $managerNameForSMS, (int)$managerWalletChange['pending_count']);
                                
                                Utils::logSystem(
                                    "هشدار تسویه برای منیجر '{$managerNameForSMS}' ارسال شد. تعداد فروش در انتظار: {$managerWalletChange['pending_count']}",
                                    'settlement_alert'
                                );
                            }
                        }
                    }
                }
            } catch (Exception $e) {
                // اگر ثبت کمیسیون با خطا روبرو شد، خطا را لاگ کن اما فاکتور را ثبت کن
                Utils::logSystem("خطا در ثبت کمیسیون: " . $e->getMessage(), 'commission_error');
                Utils::logSystem("Stack trace: " . $e->getTraceAsString(), 'commission_error');
            }
        } else {
            Utils::logSystem("بدون معرف - کمیسیونی تعلق نمی‌گیرد", 'commission_debug');
        }
        
        // دریافت اطلاعات معرف یا منیجر برای ارسال پیامک
        $referrerInfo = null;
        $managerInfo = null;
        
        if ($referrerId) {
            $db->query("SELECT name, phone FROM referrers WHERE id = :id", ['id' => $referrerId]);
            $referrerInfo = $db->getOne();
        } elseif ($isDirectSale && $directSaleManagerId) {
            $db->query("SELECT name, phone FROM users WHERE id = :id", ['id' => $directSaleManagerId]);
            $managerInfo = $db->getOne();
        }
        
        $db->commit();
        
        // آماده‌سازی response برای ارسال سریع به کاربر
        $response['success'] = true;
        $response['message'] = 'فاکتور با موفقیت ثبت شد.';
        $response['invoice_number'] = $invoiceNumber;
        $response['customer_id'] = $customerId;
        
        // پاک کردن output buffer و ارسال فوری response به کاربر
        $buffer = ob_get_clean();
        if (!empty($buffer)) { 
            Utils::logSystem('save_invoice_new stray output before response: ' . trim($buffer), 'error'); 
        }
        
        echo json_encode($response);
        
        // اگر PHP-FPM استفاده می‌شود، connection را بسته و به کاربر اجازه می‌دهد ادامه دهد
        // در حالی که اسکریپت در background ادامه می‌یابد
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            // برای سرورهای غیر PHP-FPM، flush کردن output
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
        }
        
        // از اینجا به بعد، کاربر response را دریافت کرده و عملیات در background ادامه دارد
        Utils::logSystem("شروع عملیات background برای فاکتور {$invoiceNumber} (Customer ID: {$customerId})", 'info');
        
        // ارسال پیامک‌ها (حالا در background انجام می‌شود)
        
        // 1. ارسال پیامک تبریک خرید به مشتری
        if (!empty($phone) && !empty($name)) {
            try {
                $smsHelper = new SMSHelper();
                if ($smsHelper->isEnabled()) {
                    $smsResult = $smsHelper->sendPurchaseCongratulation($name, $phone);
                    if (isset($smsResult['error'])) {
                        Utils::logSystem("خطا در ارسال پیامک تبریک خرید: " . $smsResult['error'], 'sms_warning');
                    } else {
                        Utils::logSystem("پیامک تبریک خرید برای مشتری {$name} ارسال شد", 'sms_success');
                    }
                }
            } catch (Exception $e) {
                Utils::logSystem("خطا در ارسال پیامک تبریک خرید: " . $e->getMessage(), 'sms_error');
            }
        }
        
        // 2. ارسال پیامک امتیاز معرف جدید به معرف (فروش معمولی)
        if ($referrerInfo && !empty($referrerInfo['name']) && !empty($referrerInfo['phone'])) {
            try {
                $smsHelper = new SMSHelper();
                if ($smsHelper->isEnabled()) {
                    $smsResult = $smsHelper->sendNewReferralPoints($referrerInfo['name'], $referrerInfo['phone']);
                    if (isset($smsResult['error'])) {
                        Utils::logSystem("خطا در ارسال پیامک امتیاز معرف جدید: " . $smsResult['error'], 'sms_warning');
                    } else {
                        Utils::logSystem("پیامک امتیاز معرف جدید برای معرف {$referrerInfo['name']} ارسال شد", 'sms_success');
                    }
                }
            } catch (Exception $e) {
                Utils::logSystem("خطا در ارسال پیامک امتیاز معرف جدید: " . $e->getMessage(), 'sms_error');
            }
        }
        
        // 3. ارسال پیامک امتیاز معرف جدید به منیجر (فروش مستقیم)
        if ($managerInfo && !empty($managerInfo['name']) && !empty($managerInfo['phone'])) {
            try {
                $smsHelper = new SMSHelper();
                if ($smsHelper->isEnabled()) {
                    $smsResult = $smsHelper->sendNewReferralPoints($managerInfo['name'], $managerInfo['phone']);
                    if (isset($smsResult['error'])) {
                        Utils::logSystem("خطا در ارسال پیامک امتیاز به منیجر (فروش مستقیم): " . $smsResult['error'], 'sms_warning');
                    } else {
                        Utils::logSystem("پیامک امتیاز فروش مستقیم برای منیجر {$managerInfo['name']} ارسال شد", 'sms_success');
                    }
                }
            } catch (Exception $e) {
                Utils::logSystem("خطا در ارسال پیامک امتیاز به منیجر (فروش مستقیم): " . $e->getMessage(), 'sms_error');
            }
        }
        
        Utils::logSystem("عملیات background برای فاکتور {$invoiceNumber} با موفقیت تکمیل شد", 'info');
        
        // پایان عملیات background - اسکریپت به پایان می‌رسد
        exit;
        
        
    } catch (Throwable $e) { // گرفتن هر نوع استثنا
        $db->rollback();
        throw $e;
    }
    
} catch (Throwable $e) { // گرفتن هر نوع استثنا
    $errorMessage = $e->getMessage();
    $friendly = 'خطا در ثبت فاکتور: لطفاً اطلاعات وارد شده را بررسی کنید.';

    if (strpos($errorMessage, 'Incorrect integer value') !== false) {
        $friendly = 'مقدار وارد شده برای یکی از فیلدهای عددی (مثل آمپر یا قیمت) نامعتبر است. لطفاً فقط عدد وارد کنید.';
    } elseif (strpos($errorMessage, 'Data too long') !== false) {
        $friendly = 'یکی از فیلدها طولانی‌تر از حد مجاز است. لطفاً متن را کوتاه‌تر کنید.';
    } elseif (strpos($errorMessage, 'cannot be null') !== false) {
        $friendly = 'برخی فیلدهای ضروری تکمیل نشده است. لطفاً همه فیلدهای الزامی را پر کنید.';
    }

    $response['message'] = $friendly;
    Utils::logSystem("Invoice save error: " . $errorMessage, 'error');
    
    // ارسال response خطا به کاربر
    $buffer = ob_get_clean();
    if (!empty($buffer)) { 
        Utils::logSystem('save_invoice_new trailing output: ' . trim($buffer), 'error'); 
    }
    echo json_encode($response);
}
?>

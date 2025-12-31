<?php
/**
 * صفحه مدیریت مشتری‌ها (نسخه نهایی و بازبینی شده)
 */
require_once 'config.php';
require_once 'Manager/includes/sidebar.php';

// --- Mock Functions & Classes (if not defined in other files) ---
if (!function_exists('checkAccess')) {
    function checkAccess() {
        if (session_status() == PHP_SESSION_NONE) session_start();
        if (!isset($_SESSION['user_id'])) {
            header('Location: login.php');
            exit();
        }
    }
}
if (!class_exists('Utils')) {
    class Utils {
        public static function createAlert($message, $type) { return "<div class='alert alert-{$type}'>{$message}</div>"; }
        public static function sanitize($data) { return htmlspecialchars(strip_tags(trim($data))); }
        public static function generateCSRFToken() { if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); } return $_SESSION['csrf_token']; }
        public static function validateCSRFToken($token) { return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token); }
    }
}
if (!function_exists('redirect')) {
    function redirect($location) {
        header("Location: $location");
        exit();
    }
}
// --- End of Mock Functions ---

// بررسی دسترسی - فقط ادمین‌ها و اپراتورها
if (!isLoggedIn()) {
    redirect('login.php');
}

// بررسی رول کاربر - منیجرها نباید به این صفحه دسترسی داشته باشند
if ($_SESSION['role'] === 'manager') {
    redirect('Manager/manager/commission.php');
}

$db = Database::getInstance();
$alert = '';

// ==================== کد جدید: بخش تسویه بستانکار ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['settle_creditor'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('خطای امنیتی! لطفاً دوباره تلاش کنید.', 'danger');
    } else {
        $customerPhone = Utils::sanitize($_POST['customer_phone']);
        // Strip both commas and dots (thousands separators) and any whitespace
        $settlementAmountStr = str_replace([',', '.', ' ', '،'], '', $_POST['settlement_amount'] ?? '');
        $settlementAmount = (int)$settlementAmountStr;
        $settlementNote = Utils::sanitize($_POST['settlement_note'] ?? '');
        
        if (!empty($customerPhone) && $settlementAmount > 0) {
            try {
                // دریافت اطلاعات مشتریان با این شماره تلفن و محاسبه بستانکار واقعی
                $db->query("SELECT id, name, total_amount, discount_amount, settlement_adjustment, payment_cash, payment_card, payment_check FROM customers WHERE phone = :phone", ['phone' => $customerPhone]);
                $customers = $db->getAll();
                
                if (!empty($customers)) {
                    // محاسبه بستانکار واقعی برای هر مشتری
                    $totalCreditor = 0;
                    $customerCreditors = [];
                    
                    foreach ($customers as $customer) {
                        $totalPaid = (int)$customer['payment_cash'] + (int)$customer['payment_card'] + (int)$customer['payment_check'];
                        $debt = (int)$customer['total_amount'] - $totalPaid;
                        
                        if ($debt < 0) { // بستانکار است
                            $creditorAmount = abs($debt);
                            $totalCreditor += $creditorAmount;
                            $customerCreditors[] = [
                                'id' => $customer['id'],
                                'name' => $customer['name'],
                                'creditor_amount' => $creditorAmount,
                                'total_amount' => $customer['total_amount'],
                                'payment_cash' => $customer['payment_cash'],
                                'payment_card' => $customer['payment_card'],
                                'payment_check' => $customer['payment_check']
                            ];
                        }
                    }
                    
                    if ($totalCreditor == 0) {
                        $alert = Utils::createAlert('این مشتری بستانکار نیست!', 'warning');
                    } elseif ($settlementAmount > $totalCreditor) {
                        $alert = Utils::createAlert('مبلغ تسویه نمی‌تواند بیشتر از بستانکار باشد!', 'warning');
                    } else {
                        // محاسبه نسبت تسویه
                        $settlementRatio = $settlementAmount / $totalCreditor;
                        
                        // بروزرسانی پرداخت‌ها برای کاهش بستانکار
                        foreach ($customerCreditors as $customer) {
                            $customerSettlement = (int)($customer['creditor_amount'] * $settlementRatio);
                            $remainingSettlement = $customerSettlement;
                            
                            $currentCash = (int)$customer['payment_cash'];
                            $currentCard = (int)$customer['payment_card'];
                            $currentCheck = (int)$customer['payment_check'];
                            
                            // کاهش از payment_cash
                            if ($remainingSettlement > 0 && $currentCash > 0) {
                                $cashReduction = min($currentCash, $remainingSettlement);
                                $newPaymentCash = $currentCash - $cashReduction;
                                $remainingSettlement -= $cashReduction;
                                
                                $db->query("UPDATE customers SET payment_cash = :newPaymentCash WHERE id = :id", [
                                    'newPaymentCash' => $newPaymentCash,
                                    'id' => $customer['id']
                                ]);
                            }
                            
                            // اگر payment_cash کافی نبود، از payment_card کم کن
                            if ($remainingSettlement > 0 && $currentCard > 0) {
                                $cardReduction = min($currentCard, $remainingSettlement);
                                $newPaymentCard = $currentCard - $cardReduction;
                                $remainingSettlement -= $cardReduction;
                                
                                $db->query("UPDATE customers SET payment_card = :newPaymentCard WHERE id = :id", [
                                    'newPaymentCard' => $newPaymentCard,
                                    'id' => $customer['id']
                                ]);
                            }
                            
                            // اگر هنوز مبلغی باقی مانده، از payment_check کم کن
                            if ($remainingSettlement > 0 && $currentCheck > 0) {
                                $checkReduction = min($currentCheck, $remainingSettlement);
                                $newPaymentCheck = $currentCheck - $checkReduction;
                                $remainingSettlement -= $checkReduction;
                                
                                $db->query("UPDATE customers SET payment_check = :newPaymentCheck WHERE id = :id", [
                                    'newPaymentCheck' => $newPaymentCheck,
                                    'id' => $customer['id']
                                ]);
                            }
                        }
                        
                        // ثبت لاگ تسویه (اختیاری)
                        $logMessage = "تسویه بستانکار: " . number_format($settlementAmount) . " ریال - " . $settlementNote;
                        
                        $alert = Utils::createAlert("تسویه برای شماره تلفن {$customerPhone} با موفقیت ثبت شد. مبلغ تسویه: " . number_format($settlementAmount) . " ریال", 'success');
                    }
                } else {
                    $alert = Utils::createAlert('مشتری مورد نظر یافت نشد!', 'danger');
                }
            } catch (Exception $e) {
                $alert = Utils::createAlert('خطا در ثبت تسویه: ' . $e->getMessage(), 'danger');
            }
        } else {
            $alert = Utils::createAlert('لطفاً تمام فیلدهای مورد نیاز را پر کنید!', 'warning');
        }
    }
}

// ==================== کد جدید: بخش پرداخت/تسویه بدهی و بستانکار ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['settle_account'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('خطای امنیتی! لطفاً دوباره تلاش کنید.', 'danger');
    } else {
        $customerPhone = Utils::sanitize($_POST['customer_phone']);
        // Strip both commas and dots (thousands separators) and any whitespace
        $settlementAmountStr = str_replace([',', '.', ' ', '،'], '', $_POST['settlement_amount'] ?? '');
        $settlementAmount = (int)$settlementAmountStr;
        $settlementNote = Utils::sanitize($_POST['settlement_note'] ?? '');
        $accountType = Utils::sanitize($_POST['account_type'] ?? ''); // 'debt' or 'creditor'
        
        if (!empty($customerPhone) && $settlementAmount > 0 && in_array($accountType, ['debt', 'creditor'])) {
            try {
                if ($accountType === 'debt') {
                    // پردازش بدهکار: بدهی = total_amount - (payment_cash + payment_card + payment_check)
                    // برای کاهش بدهی باید payment_cash را افزایش دهیم
                    $db->query("SELECT id, name, total_amount, discount_amount, settlement_adjustment, payment_cash, payment_card, payment_check FROM customers WHERE phone = :phone", ['phone' => $customerPhone]);
                    $customers = $db->getAll();
                    
                    if (!empty($customers)) {
                        // محاسبه کل بدهی واقعی
                        // استفاده از همان فرمول نمایش: total_amount - (payment_cash + payment_card + payment_check)
                        $totalDebt = 0;
                        $customersData = [];
                        foreach ($customers as $customer) {
                            $totalAmount = (int)$customer['total_amount'];
                            $totalPaid = (int)$customer['payment_cash'] + (int)$customer['payment_card'] + (int)$customer['payment_check'];
                            // Debt calculation matches the display logic
                            $debt = $totalAmount - $totalPaid;
                            
                            if ($debt > 0) {
                                $totalDebt += $debt;
                                $customersData[] = [
                                    'id' => $customer['id'],
                                    'name' => $customer['name'],
                                    'total_amount' => $totalAmount,
                                    'payment_cash' => (int)$customer['payment_cash'],
                                    'payment_card' => (int)$customer['payment_card'],
                                    'payment_check' => (int)$customer['payment_check'],
                                    'debt' => $debt
                                ];
                            }
                        }
                        
                        if ($totalDebt == 0) {
                            $alert = Utils::createAlert('این مشتری بدهی ندارد!', 'warning');
                        } else {
                            // اگر مبلغ پرداخت بیشتر از بدهی باشد، مابه‌التفاوت تبدیل به بستانکار می‌شود
                            $excessAmount = max(0, $settlementAmount - $totalDebt);
                            $actualPayment = min($settlementAmount, $totalDebt);
                            
                            // بروزرسانی بدهی تمام مشتریان با این شماره تلفن
                            foreach ($customersData as $customer) {
                                $currentCash = (int)$customer['payment_cash'];
                                
                                // اگر مبلغ پرداخت دقیقاً برابر با کل بدهی است، مستقیماً بدهی هر مشتری را تسویه کن
                                if ($actualPayment == $totalDebt && $excessAmount == 0) {
                                    // تسویه کامل - پرداخت دقیقاً برابر با بدهی
                                    $totalCustomerPayment = $customer['debt'];
                                } else {
                                    // محاسبه نسبت پرداخت برای پرداخت واقعی (برای پرداخت‌های جزئی یا اضافی)
                                    $settlementRatio = $totalDebt > 0 ? $actualPayment / $totalDebt : 0;
                                    $customerActualPayment = (int)round($customer['debt'] * $settlementRatio);
                                    
                                    // محاسبه مبلغ اضافی برای این مشتری (اگر پرداخت بیشتر از بدهی باشد)
                                    $customerExcess = $excessAmount > 0 ? (int)round($excessAmount * ($customer['debt'] / $totalDebt)) : 0;
                                    $totalCustomerPayment = $customerActualPayment + $customerExcess;
                                }
                                
                                // افزایش payment_cash برای کاهش بدهی و تبدیل به بستانکار (اگر اضافه پرداخت شده)
                                $db->query("UPDATE customers SET payment_cash = :newCash WHERE id = :id", [
                                    'newCash' => $currentCash + $totalCustomerPayment,
                                    'id' => $customer['id']
                                ]);
                                
                                // اگر payment_credit وجود دارد، آن را هم کم کنیم
                                $db->query("SELECT payment_credit FROM customers WHERE id = :id", ['id' => $customer['id']]);
                                $creditData = $db->getOne();
                                if ($creditData && (int)$creditData['payment_credit'] > 0) {
                                    $currentCredit = (int)$creditData['payment_credit'];
                                    // کاهش credit به اندازه بدهی تسویه شده (نه کل پرداخت)
                                    $creditReduction = min($customer['debt'], $currentCredit);
                                    $db->query("UPDATE customers SET payment_credit = :newCredit WHERE id = :id", [
                                        'newCredit' => max(0, $currentCredit - $creditReduction),
                                        'id' => $customer['id']
                                    ]);
                                }
                            }
                            
                            // ذخیره پیام موفقیت در session
                            if ($excessAmount > 0) {
                                $_SESSION['settle_success'] = "پرداخت بدهی برای شماره تلفن {$customerPhone} با موفقیت ثبت شد. مبلغ پرداخت: " . number_format($settlementAmount) . " ریال (بدهی: " . number_format($totalDebt) . " ریال، مابه‌التفاوت " . number_format($excessAmount) . " ریال به بستانکار تبدیل شد)";
                            } else {
                                $_SESSION['settle_success'] = "پرداخت بدهی برای شماره تلفن {$customerPhone} با موفقیت ثبت شد. مبلغ: " . number_format($settlementAmount) . " ریال";
                            }
                            
                            $queryString = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
                            redirect('customers.php' . $queryString);
                        }
                    } else {
                        $alert = Utils::createAlert('مشتری مورد نظر یافت نشد!', 'danger');
                    }
                } else {
                    // پردازش بستانکار: از payment_cash/card/check کم می‌کنیم
                    $db->query("SELECT id, name, total_amount, discount_amount, settlement_adjustment, payment_cash, payment_card, payment_check FROM customers WHERE phone = :phone", ['phone' => $customerPhone]);
                    $customers = $db->getAll();
                    
                    if (!empty($customers)) {
                        // محاسبه بستانکار واقعی
                        $totalCreditor = 0;
                        $customerCreditors = [];
                        
                        foreach ($customers as $customer) {
                            $totalPaid = (int)$customer['payment_cash'] + (int)$customer['payment_card'] + (int)$customer['payment_check'];
                            $debt = (int)$customer['total_amount'] - $totalPaid;
                            
                            if ($debt < 0) { // بستانکار است
                                $creditorAmount = abs($debt);
                                $totalCreditor += $creditorAmount;
                                $customerCreditors[] = [
                                    'id' => $customer['id'],
                                    'name' => $customer['name'],
                                    'creditor_amount' => $creditorAmount,
                                    'payment_cash' => $customer['payment_cash'],
                                    'payment_card' => $customer['payment_card'],
                                    'payment_check' => $customer['payment_check']
                                ];
                            }
                        }
                        
                        if ($totalCreditor == 0) {
                            $alert = Utils::createAlert('این مشتری بستانکار نیست!', 'warning');
                        } else {
                            // اگر مبلغ تسویه بیشتر از بستانکار باشد، مابه‌التفاوت تبدیل به بدهی می‌شود
                            $excessAmount = max(0, $settlementAmount - $totalCreditor);
                            $actualSettlement = min($settlementAmount, $totalCreditor);
                            
                            // بروزرسانی پرداخت‌ها برای کاهش بستانکار و تبدیل به بدهی (اگر اضافه تسویه شده)
                            foreach ($customerCreditors as $customer) {
                                // اگر مبلغ تسویه دقیقاً برابر با کل بستانکار است، مستقیماً بستانکار هر مشتری را تسویه کن
                                if ($actualSettlement == $totalCreditor && $excessAmount == 0) {
                                    // تسویه کامل - تسویه دقیقاً برابر با بستانکار
                                    $totalCustomerSettlement = $customer['creditor_amount'];
                                } else {
                                    // محاسبه نسبت تسویه برای تسویه واقعی (برای تسویه‌های جزئی یا اضافی)
                                    $settlementRatio = $totalCreditor > 0 ? $actualSettlement / $totalCreditor : 0;
                                    $customerActualSettlement = (int)round($customer['creditor_amount'] * $settlementRatio);
                                    
                                    // محاسبه مبلغ اضافی برای این مشتری (اگر تسویه بیشتر از بستانکار باشد)
                                    $customerExcess = $excessAmount > 0 ? (int)round($excessAmount * ($customer['creditor_amount'] / $totalCreditor)) : 0;
                                    $totalCustomerSettlement = $customerActualSettlement + $customerExcess;
                                }
                                
                                $currentCash = (int)$customer['payment_cash'];
                                $currentCard = (int)$customer['payment_card'];
                                $currentCheck = (int)$customer['payment_check'];
                                
                                // کاهش payment_cash برای کاهش بستانکار
                                $remainingSettlement = $totalCustomerSettlement;
                                
                                // کاهش از payment_cash
                                if ($remainingSettlement > 0 && $currentCash > 0) {
                                    $cashReduction = min($currentCash, $remainingSettlement);
                                    $newPaymentCash = $currentCash - $cashReduction;
                                    $remainingSettlement -= $cashReduction;
                                    
                                    $db->query("UPDATE customers SET payment_cash = :newPaymentCash WHERE id = :id", [
                                        'newPaymentCash' => $newPaymentCash,
                                        'id' => $customer['id']
                                    ]);
                                }
                                
                                // اگر payment_cash کافی نبود، از payment_card کم کن
                                if ($remainingSettlement > 0 && $currentCard > 0) {
                                    $cardReduction = min($currentCard, $remainingSettlement);
                                    $newPaymentCard = $currentCard - $cardReduction;
                                    $remainingSettlement -= $cardReduction;
                                    
                                    $db->query("UPDATE customers SET payment_card = :newPaymentCard WHERE id = :id", [
                                        'newPaymentCard' => $newPaymentCard,
                                        'id' => $customer['id']
                                    ]);
                                }
                                
                                // اگر هنوز مبلغی باقی مانده، از payment_check کم کن
                                if ($remainingSettlement > 0 && $currentCheck > 0) {
                                    $checkReduction = min($currentCheck, $remainingSettlement);
                                    $newPaymentCheck = $currentCheck - $checkReduction;
                                    $remainingSettlement -= $checkReduction;
                                    
                                    $db->query("UPDATE customers SET payment_check = :newPaymentCheck WHERE id = :id", [
                                        'newPaymentCheck' => $newPaymentCheck,
                                        'id' => $customer['id']
                                    ]);
                                }
                                
                                // اگر هنوز مبلغی باقی مانده (باید صفر باشد، اما برای اطمینان)
                                if ($remainingSettlement > 0) {
                                    Utils::logSystem("Warning: Creditor settlement incomplete for customer ID {$customer['id']}. Remaining: {$remainingSettlement}", 'warning');
                                }
                            }
                            
                            // ذخیره پیام موفقیت در session
                            if ($excessAmount > 0) {
                                $_SESSION['settle_success'] = "تسویه بستانکار برای شماره تلفن {$customerPhone} با موفقیت ثبت شد. مبلغ تسویه: " . number_format($settlementAmount) . " ریال (بستانکار: " . number_format($totalCreditor) . " ریال، مابه‌التفاوت " . number_format($excessAmount) . " ریال به بدهی تبدیل شد)";
                            } else {
                                $_SESSION['settle_success'] = "تسویه بستانکار برای شماره تلفن {$customerPhone} با موفقیت ثبت شد. مبلغ: " . number_format($settlementAmount) . " ریال";
                            }
                            
                            $queryString = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
                            redirect('customers.php' . $queryString);
                        }
                    } else {
                        $alert = Utils::createAlert('مشتری مورد نظر یافت نشد!', 'danger');
                    }
                }
            } catch (Exception $e) {
                $alert = Utils::createAlert('خطا در ثبت عملیات: ' . $e->getMessage(), 'danger');
            }
        } else {
            $alert = Utils::createAlert('لطفاً تمام فیلدهای مورد نیاز را پر کنید!', 'warning');
        }
    }
}

// ==================== کد جدید: بخش حذف مشتری ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_customer'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('خطای امنیتی! لطفاً دوباره تلاش کنید.', 'danger');
    } else {
        // حذف مشتری بر اساس شماره تلفن، تمام رکوردهای خرید او را حذف می‌کند
        $phone = Utils::sanitize($_POST['phone']);
        if (!empty($phone)) {
            try {
                $db->query("DELETE FROM customers WHERE phone = :phone", ['phone' => $phone]);
                $_SESSION['customerDeleted'] = true;
                $queryString = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
                redirect('customers.php' . $queryString);
            } catch (PDOException $e) {
                $alert = Utils::createAlert('خطا در حذف مشتری: ' . $e->getMessage(), 'danger');
            }
        }
    }
}

// نمایش پیام موفقیت‌آمیز بودن حذف
if (isset($_SESSION['customerDeleted'])) {
    $alert = Utils::createAlert('مشتری و تمام سوابق خرید او با موفقیت حذف شدند.', 'success');
    unset($_SESSION['customerDeleted']);
}

// نمایش پیام موفقیت‌آمیز بودن پرداخت/تسویه
if (isset($_SESSION['settle_success'])) {
    $alert = Utils::createAlert($_SESSION['settle_success'], 'success');
    unset($_SESSION['settle_success']);
}
// ==================== پایان بخش جدید ====================


// دریافت معیارهای مدال‌ها از تنظیمات
$bronzeMedalThreshold = Settings::get('customer_bronze_medal_threshold', 3);
$silverMedalThreshold = Settings::get('customer_silver_medal_threshold', 5);
$goldMedalThreshold = Settings::get('customer_gold_medal_threshold', 10);

// دریافت لیست مشتریان با صفحه‌بندی
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// دریافت و پاک‌سازی عبارت جستجو
$search = Utils::sanitize(isset($_GET['search']) ? $_GET['search'] : '');
$debtFilter = Utils::sanitize(isset($_GET['debt_filter']) ? $_GET['debt_filter'] : '');

// آماده‌سازی کوئری‌های بهینه شده
$params = [];

// کوئری بهینه با GROUP BY مستقیم - بدون subquery
$baseCountQuery = "
    SELECT COUNT(DISTINCT phone) as total 
    FROM customers 
    WHERE 1=1
";

$baseDataQuery = "
    SELECT
        c.phone,
        MAX(c.id) as id,
        MAX(c.name) as name,
        MAX(c.invoice_number) as invoice_number,
        MAX(c.national_id) as national_id,
        MAX(c.birth_date) as birth_date,
        COUNT(*) as visit_count,
        SUM(c.total_amount - (c.payment_cash + c.payment_card + c.payment_check)) as total_debt
    FROM customers c
    WHERE 1=1
";

// اضافه کردن شرایط جستجو
if (!empty($search)) {
    $searchCondition = " AND (c.name LIKE :name_search OR c.phone LIKE :phone_search OR c.national_id LIKE :national_id_search)";
    $baseDataQuery .= $searchCondition;

    // برای count query
    $countSearchCondition = " AND (name LIKE :name_search OR phone LIKE :phone_search OR national_id LIKE :national_id_search)";
    $baseCountQuery = str_replace("WHERE 1=1",
                                  "WHERE 1=1" . $countSearchCondition,
                                  $baseCountQuery);

    $params['name_search'] = "%$search%";
    $params['phone_search'] = "%$search%";
    $params['national_id_search'] = "%$search%";
}

// فیلتر بدهکار/بستانکار - بهینه شده
if ($debtFilter === 'has_debt') {
    $debtCondition = " AND (c.total_amount - (c.payment_cash + c.payment_card + c.payment_check)) > 0";
    $baseDataQuery .= $debtCondition;
    
    // برای count query
    $baseCountQuery = str_replace("WHERE 1=1", 
                                  "WHERE 1=1 AND (total_amount - (payment_cash + payment_card + payment_check)) > 0", 
                                  $baseCountQuery);
} elseif ($debtFilter === 'has_creditor') {
    $debtCondition = " AND (c.total_amount - (c.payment_cash + c.payment_card + c.payment_check)) < 0";
    $baseDataQuery .= $debtCondition;
    
    // برای count query
    $baseCountQuery = str_replace("WHERE 1=1", 
                                  "WHERE 1=1 AND (total_amount - (payment_cash + payment_card + payment_check)) < 0", 
                                  $baseCountQuery);
}

// ۱. محاسبه تعداد کل رکوردهای یکتا برای صفحه‌بندی
$db->query($baseCountQuery, $params);
$result = $db->getOne();
$totalRecords = ($result && isset($result['total'])) ? $result['total'] : 0;
$totalPages = ceil($totalRecords / $perPage);

// ۲. واکشی اطلاعات مشتریان برای صفحه فعلی - بهینه شده
$finalDataQuery = $baseDataQuery . " GROUP BY c.phone ORDER BY MAX(c.id) DESC LIMIT $offset, $perPage";
$db->query($finalDataQuery, $params);
$customers = $db->getAll();
// عنوان صفحه
$pageTitle = 'مدیریت مشتری‌ها';
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> | <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/sidebar-styles.css">
    <link rel="stylesheet" href="css/modal.css">
    <link rel="stylesheet" href="css/space-optimization.css">
    <style>
        .medal { margin-right: 5px; font-size: 1.2em; }
        .gold-medal { color: gold; }
        .silver-medal { color: silver; }
        .bronze-medal { color: #cd7f32; }
        .search-box { position: relative; margin-bottom: 1rem; }
        .visit-card {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            margin-bottom: 1rem;
            overflow: hidden;
        }
        .visit-header {
            background: #e9ecef;
            padding: 0.75rem 1.25rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #dee2e6;
        }
        .visit-body {
            display: flex;
            flex-wrap: wrap;
            padding: 1.25rem;
        }
        .visit-col {
            flex: 1;
            min-width: 300px;
            padding: 0 1rem;
        }
        .visit-col h6 {
            border-bottom: 1px solid #ddd;
            padding-bottom: 0.5rem;
            margin-bottom: 1rem;
        }
        .visit-col ul {
            list-style: none;
            padding: 0;
            font-size: 0.9em;
        }
        .visit-col ul li {
            margin-bottom: 0.5rem;
            display: flex;
            justify-content: space-between;
        }
        .visit-col ul li strong {
            color: #555;
        }
        
        /* حذف height: calc(1.5em + .75rem + 2px) از تمام المان‌ها */
        .form-control,
        input[type="text"],
        input[type="email"],
        input[type="tel"], 
        input[type="number"],
        input[type="search"],
        textarea,
        select {
            height: auto !important;
            min-height: 38px !important;
            padding: 0.5rem 0.75rem !important;
        }
    </style>
</head>
<body>
    <div class="layout-wrapper">
        <?php renderSidebar('customers'); ?>
        
        <main class="main-content">
            <header class="topbar">
                <h1 class="page-title"><?php echo $pageTitle; ?></h1>
                <div class="user-profile">
                    <div class="user-welcome">
                        <div class="user-name"><?php echo htmlspecialchars(isset($_SESSION['name']) ? $_SESSION['name'] : 'کاربر'); ?></div>
                        <small class="text-secondary">خوش آمدید</small>
                    </div>
                    <i class="fa-solid fa-user-circle fa-2x"></i>
                </div>
            </header>
            
            <div class="content-wrapper">
                <div id="notification-area"><?php echo $alert; ?></div>
                
                <div class="row">
                    <div class="col-12">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h3 class="card-title"><i class="fa-solid fa-users ml-2"></i> لیست مشتری‌ها (بر اساس کد ملی)</h3>
                            </div>
                            <div class="card-body">
                                <div class="search-box mb-4">
                                    <div class="row">
                                        <div class="col-12 col-md-6 mb-2 mb-md-0">
                                            <div class="input-group">
                                                <div class="input-group-prepend"><span class="input-group-text"><i class="fa-solid fa-search"></i></span></div>
                                                <input type="text" id="customer-search" class="form-control" placeholder="جستجو (نام، شماره تماس، کد ملی)" value="<?php echo htmlspecialchars($search); ?>">
                                                <div class="input-group-append">
                                                    <button type="button" id="search-btn" class="btn btn-primary">
                                                        <i class="fa-solid fa-search"></i> جستجو
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-12 col-md-6">
                                            <select id="debt-filter" class="form-control">
                                                <option value="">همه مشتری‌ها</option>
                                                <option value="has_debt" <?php echo $debtFilter === 'has_debt' ? 'selected' : ''; ?>>
                                                    <i class="fa-solid fa-exclamation-triangle"></i> فقط بدهکار ها
                                                </option>
                                                <option value="has_creditor" <?php echo $debtFilter === 'has_creditor' ? 'selected' : ''; ?>>
                                                    <i class="fa-solid fa-plus-circle"></i> فقط بستانکار ها
                                                </option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div class="table-container">
                                    <table class="table table-striped table-hover" id="customers-table">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>نام و نام خانوادگی</th>
                                                <th>شماره فاکتور</th>
                                                <th>شماره تماس</th>
                                                <th>کد ملی</th>
                                                <th>تاریخ تولد</th>
                                                <th>تعداد خرید</th>
                                                <th>وضعیت</th>
                                                <th>عملیات</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (count($customers) > 0): ?>
                                                <?php foreach ($customers as $index => $customer): 
                                                    $medal = '';
                                                    $visitCount = (int)$customer['visit_count'];
                                                    if ($visitCount >= $goldMedalThreshold) $medal = '<i class="fa-solid fa-medal medal gold-medal" title="مدال طلا"></i>';
                                                    elseif ($visitCount >= $silverMedalThreshold) $medal = '<i class="fa-solid fa-medal medal silver-medal" title="مدال نقره"></i>';
                                                    elseif ($visitCount >= $bronzeMedalThreshold) $medal = '<i class="fa-solid fa-medal medal bronze-medal" title="مدال برنز"></i>';
                                                ?>
                                                    <tr data-id="<?php echo $customer['id']; ?>">
                                                        <td><?php echo $offset + $index + 1; ?></td>
                                                        <td><?php echo htmlspecialchars($customer['name'] ?? ''); ?> <?php echo $medal; ?></td>
                                                        <td><?php echo htmlspecialchars($customer['invoice_number'] ?: '-'); ?></td>
                                                        <td><?php echo htmlspecialchars($customer['phone'] ?? ''); ?></td>
                                                        <td><?php echo htmlspecialchars($customer['national_id'] ?? ''); ?></td>
                                                        <td><?php echo htmlspecialchars($customer['birth_date'] ?? '-'); ?></td>
                                                        <td><span class="badge badge-primary"><?php echo $visitCount; ?></span></td>
                                                        <td class="text-center">
                                                            <?php 
                                                            $phone = $customer['phone'] ?? '';
                                                            $remaining = 0;
                                                            if (!empty($phone)) {
                                                                // Calculate debt/creditor: total_amount - (payment_cash + payment_card + payment_check)
                                                                // Positive = Debtor (بدهکار), Negative = Creditor (بستانکار)
                                                                $db->query("
                                                                    SELECT 
                                                                        SUM(total_amount - (payment_cash + payment_card + payment_check)) AS total_debt
                                                                    FROM customers 
                                                                    WHERE phone = :phone
                                                                ", ['phone' => $phone]);
                                                                $debtRow = $db->getOne();
                                                                $remaining = (int)($debtRow['total_debt'] ?? 0);
                                                            }
                                                            if ($remaining > 0): ?>
                                                                <span class="badge badge-danger" title="بدهکار">
                                                                    بدهکار: <?php echo number_format($remaining); ?> ریال
                                                                </span>
                                                            <?php elseif ($remaining < 0): ?>
                                                                <span class="badge badge-success" title="بستانکار">
                                                                    بستانکار: <?php echo number_format(abs($remaining)); ?> ریال
                                                                </span>
                                                            <?php else: ?>
                                                                <span class="badge badge-secondary">تسویه شده</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-center">
                                                            <div class="btn-group" role="group" aria-label="عملیات مشتری">
                                                                <?php if ($remaining != 0): ?>
                                                                <button type="button" 
                                                                        class="btn btn-sm btn-outline-primary settle-account-btn" 
                                                                        data-customer-phone="<?php echo htmlspecialchars($customer['phone'] ?? ''); ?>"
                                                                        data-customer-name="<?php echo htmlspecialchars($customer['name'] ?? ''); ?>"
                                                                        data-account-type="<?php echo $remaining > 0 ? 'debt' : 'creditor'; ?>"
                                                                        data-account-amount="<?php echo abs($remaining); ?>"
                                                                        title="<?php echo $remaining > 0 ? 'پرداخت بدهی' : 'تسویه بستانکار'; ?>">
                                                                    <i class="fa-solid fa-money-bill-wave" aria-hidden="true"></i>
                                                                    <span class="sr-only"><?php echo $remaining > 0 ? 'پرداخت بدهی' : 'تسویه بستانکار'; ?></span>
                                                                </button>
                                                                <?php endif; ?>
                                                                <a href="<?php echo url('customer_history.php', ['phone' => $customer['phone'], 'name' => $customer['name']]); ?>" 
                                                                   class="btn btn-sm btn-outline-info" 
                                                                   title="مشاهده تاریخچه" 
                                                                   target="_blank"
                                                                   data-customer-phone="<?php echo htmlspecialchars($customer['phone'] ?? ''); ?>">
                                                                    <i class="fa-solid fa-history" aria-hidden="true"></i>
                                                                    <span class="sr-only">مشاهده تاریخچه</span>
                                                                </a>
                                                                <a href="admin/invoice_edit.php?customer_id=<?php echo $customer['id']; ?>" 
                                                                   class="btn btn-sm btn-outline-primary" 
                                                                   title="ویرایش فاکتور">
                                                                    <i class="fa-solid fa-edit" aria-hidden="true"></i>
                                                                    <span class="sr-only">ویرایش فاکتور</span>
                                                                </a>
                                                                <form method="POST" 
                                                                      action="customers.php?page=<?php echo $page; ?>&search=<?php echo urlencode($search); ?>" 
                                                                      onsubmit="return confirm('آیا از حذف این مشتری و تمام سوابق خرید او مطمئن هستید؟');" 
                                                                      class="d-inline">
                                                                    <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                                                                    <input type="hidden" name="phone" value="<?php echo htmlspecialchars($customer['phone'] ?? ''); ?>">
                                                                    <button type="submit" 
                                                                            name="delete_customer" 
                                                                            class="btn btn-sm btn-outline-danger delete-btn"
                                                                            title="حذف مشتری">
                                                                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                                                        <span class="sr-only">حذف مشتری</span>
                                                                    </button>
                                                                </form>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr><td colspan="8" class="text-center">هیچ مشتری‌ای یافت نشد.</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php if ($totalPages > 1): ?>
                                    <nav aria-label="pagination" class="mt-4">
                                        <ul class="pagination justify-content-center">
                                            <?php if ($page > 1): ?>
                                                <li class="page-item"><a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&debt_filter=<?php echo urlencode($debtFilter); ?>" aria-label="قبلی">&laquo;</a></li>
                                            <?php else: ?>
                                                <li class="page-item disabled"><a class="page-link" href="#" aria-label="قبلی">&laquo;</a></li>
                                            <?php endif; ?>
                                            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                                <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>"><a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&debt_filter=<?php echo urlencode($debtFilter); ?>"><?php echo $i; ?></a></li>
                                            <?php endfor; ?>
                                            <?php if ($page < $totalPages): ?>
                                                <li class="page-item"><a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&debt_filter=<?php echo urlencode($debtFilter); ?>" aria-label="بعدی">&raquo;</a></li>
                                            <?php else: ?>
                                                <li class="page-item disabled"><a class="page-link" href="#" aria-label="بعدی">&raquo;</a></li>
                                            <?php endif; ?>
                                        </ul>
                                    </nav>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- آمار مشتری‌ها - انتقال یافته به پایین صفحه -->
                        <div class="card mt-4">
                            <div class="card-header bg-primary text-white">
                                <h3 class="card-title mb-0"><i class="fa-solid fa-chart-pie ml-2"></i> آمار مشتری‌ها</h3>
                    </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="stats-card text-center p-3 mb-3 mb-md-0">
                                            <div class="stats-icon-wrapper bg-primary mx-auto mb-2">
                                                <i class="fa-solid fa-users"></i>
                                            </div>
                                            <div class="stats-number h4 mb-1"><?php echo number_format($totalRecords); ?></div>
                                            <div class="stats-label text-muted">تعداد کل مشتری‌های یکتا</div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="stats-card text-center p-3 mb-3 mb-md-0">
                                            <div class="stats-icon-wrapper bg-success mx-auto mb-2">
                                                <i class="fa-solid fa-shopping-cart"></i>
                                            </div>
                                            <?php $db->query("SELECT COUNT(*) as count FROM customers"); $result = $db->getOne(); $totalVisits = ($result && isset($result['count'])) ? $result['count'] : 0; ?>
                                            <div class="stats-number h4 mb-1"><?php echo number_format($totalVisits); ?></div>
                                            <div class="stats-label text-muted">تعداد کل خرید ها</div>
                                        </div>
                                </div>
                                    <div class="col-md-4">
                                        <div class="stats-card text-center p-3">
                                            <div class="stats-icon-wrapper bg-info mx-auto mb-2">
                                                <i class="fa-solid fa-chart-line"></i>
                                </div>
                                    <?php $averageVisits = ($totalRecords > 0) ? round($totalVisits / $totalRecords, 1) : 0; ?>
                                            <div class="stats-number h4 mb-1"><?php echo $averageVisits; ?></div>
                                            <div class="stats-label text-muted">میانگین خرید هر مشتری</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- مودال سوابق حذف شد - حالا صفحه جداگانه استفاده می‌شود -->

    <!-- Loading overlay حذف شد - از Bootstrap spinners استفاده می‌کنیم -->
    
    <!-- اضافه کردن loading state برای بهبود UX -->
    <div id="page-loading" class="page-loading-overlay">
        <div class="page-loading-content">
            <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;"></div>
            <p class="mt-3">در حال بارگذاری اطلاعات...</p>
        </div>
    </div>
    
    <script src="js/script.js"></script>
    <script>
        // سوابق مشتری حالا در صفحه جداگانه نمایش داده می‌شود
        /*function viewCustomerDetails(nationalId, customerName) {
            // تنظیم اطلاعات ابتدایی قبل از نمایش
            document.getElementById('customer-modal-name').textContent = customerName;
            document.getElementById('customer-modal-count').textContent = 'در حال بارگیری...';
            document.getElementById('customer-details-container').innerHTML = `
                <div class="text-center py-5">
                    <div class="spinner-border text-info" role="status" style="width: 3rem; height: 3rem;">
                        <span class="sr-only">در حال بارگذاری...</span>
                    </div>
                    <p class="mt-3 text-muted">در حال بارگذاری اطلاعات مشتری...</p>
                </div>
            `;
            
            // نمایش مودال فوری - بدون delay
            $('#customerDetailsModal').modal({
                backdrop: 'static',
                keyboard: true,
                show: true
            });
            fetch('ajax/get_customer_details.php?national_id=' + nationalId)
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Ajax Response:', data);
                    if (data.success) {
                        document.getElementById('customer-modal-name').textContent = customerName;
                        document.getElementById('customer-modal-count').textContent = data.visits.length + ' بار خرید';
                        const container = document.getElementById('customer-details-container');
                        if (data.visits.length === 0) {
                            container.innerHTML = `<div class="alert alert-info text-center"><i class="fa-solid fa-info-circle ml-2"></i>هیچ سابقه‌ای یافت نشد.</div>`;
                        } else {
                            let historyHtml = '';
                            data.visits.forEach((visit, index) => {
                                const formatPrice = (price) => (price && !isNaN(price)) ? parseInt(price).toLocaleString('fa-IR') + ' ریال' : '0 ریال';
                                const sanitize = (text) => (text && typeof text === 'string') ? text.replace(/</g, "&lt;").replace(/>/g, "&gt;") : '-';

                                historyHtml += `
                                <div class="visit-card">
                                    <div class="visit-header">
                                        <strong>فاکتور شماره: ${sanitize(visit.invoice_number)}</strong>
                                        <span>تاریخ: ${visit.purchase_date_jalali}</span>
                                    </div>
                                    <div class="visit-body">
                                        <div class="visit-col">
                                            <h6><i class="fa-solid fa-file-invoice-dollar mr-2"></i>اطلاعات فاکتور</h6>
                                            <ul>
                                                <li><strong>باطری نو:</strong> <span>${sanitize(visit.new_battery_ampere)} آمپر / ${sanitize(visit.new_battery_type)}</span></li>
                                                <li><strong>باطری فرسوده:</strong> <span>${visit.used_battery_received == '1' ? `بله (${sanitize(visit.used_battery_desc)})` : 'خیر'}</span></li>
                                                <li><strong>تاریخ گارانتی:</strong> <span>${visit.warranty_date_jalali || '-'}</span></li>
                                                <li><strong>مبلغ کل:</strong> <span>${formatPrice(visit.total_amount)}</span></li>
                                                <li><strong>تخفیف:</strong> <span>${formatPrice(visit.discount_amount)}</span></li>
                                                <li><strong>یادداشت فاکتور:</strong> <span>${sanitize(visit.notes)}</span></li>
                                            </ul>
                                        </div>
                                        <div class="visit-col">
                                            <h6><i class="fa-solid fa-money-check-alt mr-2"></i>جزئیات پرداخت</h6>
                                            <ul>
                                                <li><strong>پرداخت نقدی:</strong> <span>${formatPrice(visit.payment_cash)}</span></li>
                                                <li><strong>پرداخت کارت:</strong> <span>${formatPrice(visit.payment_card)}</span></li>
                                                <li><strong>پرداخت چک:</strong> <span>${formatPrice(visit.payment_check)}</span></li>
                                                <li><strong class="text-danger">بدهی (نسیه):</strong> <span>${formatPrice(visit.payment_credit)}</span></li>
                                                <li><strong>تاریخ تسویه نسیه:</strong> <span>${visit.credit_due_date_jalali || '-'}</span></li>
                                                <li><strong>یادداشت نسیه:</strong> <span>${sanitize(visit.credit_notes)}</span></li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>`;
                            });
                            container.innerHTML = historyHtml;
                        }
                        // مودال قبلاً نمایش داده شده
                    } else {
                        document.getElementById('customer-details-container').innerHTML = `
                            <div class="alert alert-danger text-center">
                                <i class="fa-solid fa-exclamation-triangle ml-2"></i>
                                خطا: ${data.message}
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    console.error('Ajax Error:', error);
                    document.getElementById('customer-details-container').innerHTML = `
                        <div class="alert alert-danger text-center">
                            <i class="fa-solid fa-exclamation-triangle ml-2"></i>
                            خطا در برقراری ارتباط با سرور: ${error.message}
                        </div>
                    `;
                });
        } */
        
        // بهینه‌سازی Performance و UX
        document.addEventListener('DOMContentLoaded', function() {
            // مخفی کردن loading overlay
            const loadingOverlay = document.getElementById('page-loading');
            if (loadingOverlay) {
                setTimeout(() => {
                    loadingOverlay.classList.add('hide');
                    setTimeout(() => {
                        loadingOverlay.style.display = 'none';
                    }, 300);
                }, 100);
            }
            
            // Search button functionality - ONLY manual search
            const searchBtn = document.getElementById('search-btn');
            const customerSearchInput = document.getElementById('customer-search');
            
            if (searchBtn && customerSearchInput) {
                // ONLY search on button click
                searchBtn.addEventListener('click', function() {
                    showPageLoading();
                    
                    const searchTerm = customerSearchInput.value.trim();
                    const currentUrl = new URL(window.location.href);
                    currentUrl.searchParams.set('search', searchTerm);
                    currentUrl.searchParams.set('page', '1');
                    window.location.href = currentUrl.toString();
                });
                
                // ONLY search on Enter key press
                customerSearchInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        searchBtn.click();
                    }
                });
                
                // REMOVE any other event listeners that might cause auto-search
                customerSearchInput.removeEventListener('input', function() {});
                customerSearchInput.removeEventListener('keyup', function() {});
                customerSearchInput.removeEventListener('change', function() {});
            }
            
            // بهینه‌سازی کلیک‌های pagination
            const paginationLinks = document.querySelectorAll('.pagination a');
            paginationLinks.forEach(link => {
                link.addEventListener('click', function() {
                    showPageLoading();
                });
            });
        });
        
        // فیلتر بدهکار/بستانکار - بهینه شده
        const debtFilter = document.getElementById('debt-filter');
        if (debtFilter) {
            debtFilter.addEventListener('change', function() {
                showPageLoading();
                
                const currentUrl = new URL(window.location.href);
                currentUrl.searchParams.set('debt_filter', this.value);
                currentUrl.searchParams.set('page', '1');
                window.location.href = currentUrl.toString();
            });
        }
        
        // تابع نمایش loading
        function showPageLoading() {
            const loadingOverlay = document.getElementById('page-loading');
            if (loadingOverlay) {
                loadingOverlay.style.display = 'flex';
                loadingOverlay.classList.remove('hide');
            }
        }
    </script>

    <!-- مودال پرداخت/تسویه بدهی و بستانکار -->
    <div class="modal-overlay" id="settleAccountModal">
        <div class="modal-container" style="max-width: 500px; width: 90%; margin: auto;">
            <div class="modal-header">
                <span class="modal-title">
                    <i class="fa-solid fa-money-bill-wave"></i>
                    <span id="settle-modal-title">پرداخت/تسویه</span>
                </span>
                <button class="modal-close" onclick="closeSettleAccountModal()">&times;</button>
            </div>
            <form method="POST" action="<?php echo pageUrl('customers'); ?>" id="settle-account-form">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                    <input type="hidden" name="settle_account" value="1">
                    <input type="hidden" name="customer_phone" id="settle-customer-phone">
                    <input type="hidden" name="account_type" id="settle-account-type">
                    
                    <div class="form-group">
                        <label class="modal-label">نام مشتری</label>
                        <div class="modal-input" id="settle-customer-name" style="background: #f8f9fa; color: #6c757d; padding: 10px; border-radius: 5px;"></div>
                    </div>
                    
                    <div class="form-group" id="settle-referrer-info" style="display: none;">
                        <label class="modal-label">
                            <i class="fa-solid fa-user-tag"></i> معرف
                        </label>
                        <div class="modal-input" id="settle-referrer-name" style="background: #e7f3ff; color: #0066cc; padding: 10px; border-radius: 5px; font-weight: 500;"></div>
                    </div>
                    
                    <div class="form-group" id="settle-manager-info" style="display: none;">
                        <label class="modal-label">
                            <i class="fa-solid fa-user-shield"></i> منیجر معرف
                        </label>
                        <div class="modal-input" id="settle-manager-name" style="background: #fff3cd; color: #856404; padding: 10px; border-radius: 5px; font-weight: 500;"></div>
                    </div>
                    
                    <div class="form-group">
                        <label class="modal-label" id="settle-account-label">مبلغ</label>
                        <div class="modal-input" id="settle-current-amount" style="background: #f8f9fa; color: #dc3545; padding: 10px; border-radius: 5px; font-weight: bold;"></div>
                    </div>
                    
                    <div class="form-group">
                        <label class="modal-label">
                            مبلغ پرداخت/تسویه 
                            <span class="required">*</span>
                        </label>
                        <input type="text" class="modal-input" name="settlement_amount" id="settle-amount-input" 
                               placeholder="مثال: 500000" required>
                        <small class="modal-help">مبلغ را بدون کاما وارد کنید</small>
                    </div>
                    
                    <div class="form-group">
                        <label class="modal-label">توضیحات</label>
                        <textarea name="settlement_note" class="modal-input" rows="3" 
                                  placeholder="توضیحات اختیاری..."></textarea>
                    </div>
                    
                    <button type="submit" class="modal-btn">
                        <i class="fa-solid fa-check"></i> ثبت
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- اضافه کردن modal.js -->
    <script src="js/modal.js"></script>
    
    <script>
        
        // تابع نمایش مودال پرداخت/تسویه
        function showSettleAccountModal(customerPhone, customerName, accountType, accountAmount) {
            const modal = document.getElementById('settleAccountModal');
            const titleSpan = document.getElementById('settle-modal-title');
            const accountLabel = document.getElementById('settle-account-label');
            const customerNameDiv = document.getElementById('settle-customer-name');
            const accountAmountDiv = document.getElementById('settle-current-amount');
            const phoneInput = document.getElementById('settle-customer-phone');
            const typeInput = document.getElementById('settle-account-type');
            const amountInput = document.getElementById('settle-amount-input');
            const referrerInfoDiv = document.getElementById('settle-referrer-info');
            const referrerNameDiv = document.getElementById('settle-referrer-name');
            const managerInfoDiv = document.getElementById('settle-manager-info');
            const managerNameDiv = document.getElementById('settle-manager-name');
            
            // تنظیم اطلاعات
            phoneInput.value = customerPhone;
            typeInput.value = accountType;
            customerNameDiv.textContent = customerName;
            accountAmountDiv.textContent = new Intl.NumberFormat('fa-IR').format(accountAmount) + ' ریال';
            amountInput.value = '';
            amountInput.placeholder = `حداکثر ${new Intl.NumberFormat('fa-IR').format(accountAmount)} ریال`;
            
            // مخفی کردن اطلاعات معرف و منیجر تا زمانی که دریافت شوند
            referrerInfoDiv.style.display = 'none';
            managerInfoDiv.style.display = 'none';
            
            // دریافت اطلاعات معرف و منیجر معرف
            fetch(`ajax/get_customer_referrer_info.php?phone=${encodeURIComponent(customerPhone)}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        if (data.referrer) {
                            referrerNameDiv.textContent = `${data.referrer.name} - ${data.referrer.phone}`;
                            referrerInfoDiv.style.display = 'block';
                            
                            // نمایش منیجر معرف اگر وجود داشته باشد
                            if (data.manager) {
                                managerNameDiv.textContent = `${data.manager.name} - ${data.manager.phone}`;
                                managerInfoDiv.style.display = 'block';
                            }
                        }
                    }
                })
                .catch(error => {
                    console.error('خطا در دریافت اطلاعات معرف:', error);
                });
            
            // تنظیم عنوان و label بر اساس نوع حساب
            if (accountType === 'debt') {
                titleSpan.textContent = 'پرداخت بدهی';
                accountLabel.textContent = 'بدهی فعلی';
                accountAmountDiv.style.color = '#dc3545';
            } else {
                titleSpan.textContent = 'تسویه بستانکار';
                accountLabel.textContent = 'بستانکار فعلی';
                accountAmountDiv.style.color = '#28a745';
            }
            
            // نمایش مودال از وسط صفحه - نسخه بهبود یافته
            modal.style.cssText = 'display: flex !important; align-items: center !important; justify-content: center !important; position: fixed !important; top: 0 !important; left: 0 !important; width: 100vw !important; height: 100vh !important; z-index: 99999 !important;';
            setTimeout(() => {
                modal.classList.add('active');
                modal.style.opacity = '1';
                modal.style.pointerEvents = 'all';
            }, 10);
        }
        
        // تابع بستن مودال
        function closeSettleAccountModal() {
            const modal = document.getElementById('settleAccountModal');
            if (modal) {
                modal.classList.remove('active');
                modal.style.opacity = '0';
                modal.style.pointerEvents = 'none';
                setTimeout(() => {
                    modal.style.display = 'none';
                }, 300);
            }
        }
        
        // Event listener برای دکمه پرداخت/تسویه
        document.addEventListener('DOMContentLoaded', function() {
            // فرمت کردن مبلغ در حین تایپ
            const amountInput = document.getElementById('settle-amount-input');
            if (amountInput) {
                amountInput.addEventListener('input', function() {
                    // Remove commas, dots, spaces, and Persian comma
                    let value = this.value.replace(/[,.\s،]/g, '');
                    if (!isNaN(value) && value !== '') {
                        this.value = parseInt(value).toLocaleString('en-US');
                    }
                });
                
                // حذف کاما، نقطه، فاصله و کامای فارسی قبل ارسال فرم
                const form = document.getElementById('settle-account-form');
                if (form) {
                    form.addEventListener('submit', function() {
                        // Remove commas, dots, spaces, and Persian comma before submit
                        amountInput.value = amountInput.value.replace(/[,.\s،]/g, '');
                    });
                }
            }
            
            // Event listener برای دکمه‌های پرداخت/تسویه
            document.addEventListener('click', function(e) {
                if (e.target.closest('.settle-account-btn')) {
                    e.preventDefault();
                    e.stopPropagation();
                    const btn = e.target.closest('.settle-account-btn');
                    const customerPhone = btn.getAttribute('data-customer-phone');
                    const customerName = btn.getAttribute('data-customer-name');
                    const accountType = btn.getAttribute('data-account-type');
                    const accountAmount = parseInt(btn.getAttribute('data-account-amount'));
                    
                    if (customerPhone && customerName && accountType && accountAmount) {
                        showSettleAccountModal(customerPhone, customerName, accountType, accountAmount);
                    }
                }
            });
            
            // بستن مودال با کلیک روی overlay
            const modal = document.getElementById('settleAccountModal');
            if (modal) {
                modal.addEventListener('click', function(event) {
                    if (event.target === modal) {
                        closeSettleAccountModal();
                    }
                });
            }
            
            // بستن مودال با کلید Escape
            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    closeSettleAccountModal();
                }
            });
        });
        
        // Debug: چک کردن کلیک‌های روی دکمه‌ها
        document.addEventListener('click', function(event) {
            if (event.target.closest('.btn')) {
                console.log('Button clicked:', event.target);
            }
            if (event.target.closest('.badge')) {
                console.log('Badge clicked:', event.target);
            }
        });
        
        // اطمینان از کلیک‌پذیری دکمه‌ها
        document.addEventListener('DOMContentLoaded', function() {
            // تمام دکمه‌های جدول را قابل کلیک کن
            document.querySelectorAll('.btn, .badge').forEach(el => {
                el.style.zIndex = '10';
                el.style.position = 'relative';
                el.style.pointerEvents = 'auto';
            });
        });
        
        // قطعی کردن غیرفعال کردن سرچ خودکار
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('customer-search');
            if (searchInput) {
                // حذف تمام event listener های موجود
                const newInput = searchInput.cloneNode(true);
                searchInput.parentNode.replaceChild(newInput, searchInput);
                
                // فقط event listener های دستی اضافه کن
                const searchBtn = document.getElementById('search-btn');
                if (searchBtn) {
                    searchBtn.addEventListener('click', function() {
                        showPageLoading();
                        const searchTerm = newInput.value.trim();
                        const currentUrl = new URL(window.location.href);
                        currentUrl.searchParams.set('search', searchTerm);
                        currentUrl.searchParams.set('page', '1');
                        window.location.href = currentUrl.toString();
                    });
                }
                
                // فقط Enter key
                newInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        if (searchBtn) {
                            searchBtn.click();
                        }
                    }
                });
                
                console.log('Auto-search completely disabled. Only manual search works.');
            }
            
        });
    </script>
</body>
</html>

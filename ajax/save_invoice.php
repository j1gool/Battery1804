<?php
/**
 * فایل ساده برای ثبت فاکتور
 * فاز ۲: یکپارچه‌سازی با سیستم پورسانت
 */
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/Manager/services/CommissionService.php';
require_once dirname(__DIR__) . '/services/AccountingInvoiceService.php';

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'درخواست نامعتبر است.';
    echo json_encode($response);
    exit;
}

// بررسی CSRF
if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
    $response['message'] = 'خطای امنیتی. لطفا صفحه را رفرش کنید.';
    echo json_encode($response);
    exit;
}

try {
    $db = Database::getInstance();
    $commissionService = new CommissionService();
    
    // دریافت و اعتبارسنجی داده‌ها
    $name = Utils::sanitize($_POST['name'] ?? '');
    $phone = Utils::sanitize($_POST['phone'] ?? '');
    $nationalId = Utils::sanitize($_POST['national_id'] ?? '');
    $address = Utils::sanitize($_POST['address'] ?? '');
    $purchaseDate = Utils::sanitize($_POST['purchase_date'] ?? '');
    $totalAmount = (float)($_POST['total_amount'] ?? 0);
    $referrerId = !empty($_POST['referrer_id']) ? (int)$_POST['referrer_id'] : null;
    $referrerName = Utils::sanitize($_POST['referrer_name'] ?? '');
    
    // اعتبارسنجی ساده
    if (empty($name)) {
        $response['message'] = 'نام الزامی است.';
        echo json_encode($response);
        exit;
    }
    
    if (empty($phone)) {
        $response['message'] = 'شماره تماس الزامی است.';
        echo json_encode($response);
        exit;
    }
    
    if ($totalAmount <= 0) {
        $response['message'] = 'مبلغ باید بیشتر از صفر باشد.';
        echo json_encode($response);
        exit;
    }
    
    // تولید شماره فاکتور
    $db->query("SELECT MAX(CAST(invoice_number AS UNSIGNED)) as last_num FROM customers");
    $result = $db->getOne();
    $lastInvoiceNum = ($result && isset($result['last_num'])) ? $result['last_num'] : 0;
    $nextNum = $lastInvoiceNum + 1;
    $invoiceNumber = str_pad($nextNum, 2, '0', STR_PAD_LEFT);
    
    // تبدیل تاریخ شمسی به میلادی
    $purchaseDateGregorian = null;
    if (!empty($purchaseDate)) {
        try {
            $purchaseDateGregorian = JalaliDate::toGregorian($purchaseDate);
        } catch (Exception $e) {
            $purchaseDateGregorian = date('Y-m-d');
        }
    } else {
        $purchaseDateGregorian = date('Y-m-d');
    }
    
    // شروع تراکنش
    $db->beginTransaction();
    
    try {
        // ثبت فاکتور در جدول customers (سازگاری با سیستم موجود)
        $db->query("
            INSERT INTO customers (
                name, phone, national_id, address, purchase_date, 
                total_amount, referrer_id, referrer_name, invoice_number,
                created_at
            ) VALUES (
                :name, :phone, :nationalId, :address, :purchaseDate,
                :totalAmount, :referrerId, :referrerName, :invoiceNumber,
                NOW()
            )
        ", [
            'name' => $name,
            'phone' => $phone,
            'nationalId' => !empty($nationalId) ? $nationalId : null,
            'address' => $address,
            'purchaseDate' => $purchaseDateGregorian,
            'totalAmount' => $totalAmount,
            'referrerId' => $referrerId,
            'referrerName' => $referrerName,
            'invoiceNumber' => $invoiceNumber
        ]);
        
        $customerId = $db->lastInsertId();

        try {
            $accountingService = new AccountingInvoiceService();
            $accountingService->syncFromCustomer($customerId);
        } catch (Throwable $syncError) {
            Utils::logSystem('Accounting sync failed: ' . $syncError->getMessage(), 'warning');
        }
        
        // ثبت فروش در جدول sales (جدید برای سیستم پورسانت)
        $db->query("
            INSERT INTO sales (
                customer_id, referrer_id, created_by, invoice_number, 
                sale_date, total_amount, net_amount, payment_method, 
                payment_status, notes, created_at
            ) VALUES (
                :customerId, :referrerId, :createdBy, :invoiceNumber,
                :saleDate, :totalAmount, :netAmount, 'cash', 'paid',
                :notes, NOW()
            )
        ", [
            'customerId' => $customerId,
            'referrerId' => $referrerId,
            'createdBy' => $_SESSION['user_id'] ?? 1, // کاربر فعلی
            'invoiceNumber' => $invoiceNumber,
            'saleDate' => $purchaseDateGregorian,
            'totalAmount' => $totalAmount,
            'netAmount' => $totalAmount, // فعلاً بدون تخفیف
            'notes' => "فاکتور ثبت شده از طریق سیستم اصلی"
        ]);
        
        $saleId = $db->lastInsertId();
        
        // به‌روزرسانی تعداد معرفی‌های معرف
        // در این فایل از فیلدهای قدیمی استفاده می‌شود، پس 1 محصول در نظر می‌گیریم
        $productCount = 1;
        if ($referrerId) {
            $db->query("
                UPDATE referrers 
                SET total_referrals = total_referrals + :productCount 
                WHERE id = :referrerId
            ", [
                'productCount' => $productCount,
                'referrerId' => $referrerId
            ]);
            
            // ارسال پیامک اطلاع‌رسانی به معرف
            try {
                require_once dirname(__DIR__) . '/includes/SMSHelper.php';
                $smsHelper = new SMSHelper();
                
                // دریافت اطلاعات معرف برای ارسال پیامک
                $db->query("SELECT name, phone FROM referrers WHERE id = :referrerId", ['referrerId' => $referrerId]);
                $referrer = $db->getOne();
                
                if ($referrer && !empty($referrer['phone'])) {
                    // ارسال پیامک اطلاع‌رسانی معرف جدید
                    $smsResult = $smsHelper->sendNewReferralPoints($referrer['name'], $referrer['phone']);
                    
                    if (isset($smsResult['error'])) {
                        Utils::logSystem("خطا در ارسال پیامک به معرف: " . $smsResult['error'], 'sms_error');
                    } else {
                        Utils::logSystem("پیامک اطلاع‌رسانی به معرف ارسال شد: " . $referrer['phone'], 'sms_success');
                    }
                }
            } catch (Exception $smsError) {
                Utils::logSystem("خطا در ارسال پیامک معرف: " . $smsError->getMessage(), 'sms_error');
            }
        }
        
        // ایجاد پورسانت (فاز ۲ - یکپارچه‌سازی)
        $commissionResult = null;
        if ($referrerId && $commissionService->isCommissionSystemActive()) {
            // چون جدول referrers ستون manager_id ندارد، از ادمین اصلی استفاده می‌کنیم
            // $db->query("SELECT manager_id FROM referrers WHERE id = :referrerId", ['referrerId' => $referrerId]);
            // $referrer = $db->getOne();
            $managerId = 1; // ادمین اصلی
            
            // ایجاد پورسانت
            $commissionResult = $commissionService->createCommission(
                $saleId, 
                $referrerId, 
                $managerId, 
                $totalAmount
            );
            
            if ($commissionResult['success']) {
                Utils::logCommissionSuccess(
                    "پورسانت خودکار ایجاد شد - فروش: {$saleId}, معرف: {$referrerId}, منیجر: {$managerId}", 
                    $_SESSION['user_id'] ?? 1, 
                    $commissionResult['commission_id']
                );
            } else {
                Utils::logCommissionError(
                    "خطا در ایجاد پورسانت خودکار: " . $commissionResult['message'], 
                    $_SESSION['user_id'] ?? 1
                );
            }
        }
        
        // تأیید تراکنش
        $db->commit();
        
        $response['success'] = true;
        $response['message'] = 'فاکتور با موفقیت ثبت شد.';
        $response['invoice_number'] = $invoiceNumber;
        $response['customer_id'] = $customerId;
        $response['sale_id'] = $saleId;
        
        // اضافه کردن اطلاعات پورسانت به پاسخ
        if ($commissionResult && $commissionResult['success']) {
            $response['commission_created'] = true;
            $response['commission_id'] = $commissionResult['commission_id'];
            $response['referrer_commission'] = $commissionResult['referrer_commission'];
            $response['manager_commission'] = $commissionResult['manager_commission'];
            $response['message'] .= ' پورسانت نیز محاسبه شد.';
        } else {
            $response['commission_created'] = false;
            if ($commissionResult) {
                $response['commission_error'] = $commissionResult['message'];
            }
        }
        
    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    $response['message'] = 'خطا در ثبت فاکتور: ' . $e->getMessage();
    Utils::logSystem("Invoice save error: " . $e->getMessage(), 'error');
}

echo json_encode($response);
?>

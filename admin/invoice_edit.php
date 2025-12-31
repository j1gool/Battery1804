<?php
/**
 * ویرایش فاکتور مشتری - نسخه کامل با تمام فیلدها
 */
require_once(dirname(__DIR__) . '/config.php');
require_once(dirname(__DIR__) . '/includes/jalali_date.php');
require_once(__DIR__ . '/includes/sidebar.php');

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی - ادمین و اپراتور
if (!isLoggedIn() || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'operator')) {
    redirect('../login.php');
}

$pageTitle = 'ویرایش فاکتور';

// دریافت شناسه مشتری
$customer_id = isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : 0;
$customer = null;
$success = '';
$error = '';

if (!$customer_id) {
    redirect('../dashboard.php?error=invalid_customer');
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
        redirect('../dashboard.php?error=customer_not_found');
    }
    
    $discountPercentValue = '';
    if (!empty($customer['total_amount']) && $customer['total_amount'] > 0 && !empty($customer['discount_amount'])) {
        $discountPercentValue = round(($customer['discount_amount'] / $customer['total_amount']) * 100, 2);
    }
    
    // پردازش فرم ویرایش
    // ⚠️ اصل کلیدی: این بخش فقط داده‌های وارد شده توسط کاربر را ذخیره می‌کند
    // هیچ محاسبه خودکاری انجام نمی‌شود (مثل محاسبه مجدد مبلغ کل، تخفیف، یا مبلغ نهایی)
    // سیستم به صورت "read → update → save" عمل می‌کند، نه "recalculate → save"
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // دریافت مستقیم مقادیر از POST بدون هیچ محاسبه یا تبدیل خودکار
        $name = trim($_POST['customer_name'] ?? '');
        $phone = trim($_POST['customer_phone'] ?? '');
        $national_id = trim($_POST['national_id'] ?? '');
        $total_amount = filter_var(str_replace(',', '', $_POST['total_amount'] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
        $discount_amount = filter_var(str_replace(',', '', $_POST['discount_amount'] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
        $discount_percent_raw = str_replace(',', '.', $_POST['discount_percent'] ?? '');
        $discount_percent = is_numeric($discount_percent_raw) ? (float)$discount_percent_raw : 0.0;
        if ($discount_percent > 0) {
            if ($discount_percent > 100) {
                $discount_percent = 100;
            }
            $discount_amount = (int)round($total_amount * ($discount_percent / 100));
        }
        if ($discount_amount > $total_amount) {
            $discount_amount = $total_amount;
        }
        $notes = trim($_POST['notes'] ?? '');
        
        // فیلدهای جدید باطری
        $new_battery_type = trim($_POST['new_battery_type'] ?? '');
        $new_battery_ampere = trim($_POST['new_battery_ampere'] ?? '');
        $used_battery_received = isset($_POST['used_battery_received']) ? (int)$_POST['used_battery_received'] : 0;
        $used_battery_type = trim($_POST['used_battery_type'] ?? '');
        $used_battery_ampere_input = trim($_POST['used_battery_ampere'] ?? '');
        if ($used_battery_received === 0 || $used_battery_ampere_input === '') {
            $used_battery_ampere = null;
        } else {
            $used_battery_ampere = (int)preg_replace('/[^0-9]/', '', $used_battery_ampere_input);
        }
        $used_battery_desc = trim($_POST['used_battery_desc'] ?? '');
        
        // نحوه پرداخت
        $payment_method = trim($_POST['payment_method'] ?? '');
        
        // مبالغ پرداخت
        $payment_cash = filter_var(str_replace(',', '', $_POST['payment_cash'] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
        $payment_card = filter_var(str_replace(',', '', $_POST['payment_card'] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
        
        // اطلاعات چک‌ها
        // ⚠️ مهم: محاسبه مجموع چک‌ها فقط برای ذخیره در ستون payment_check است
        // این محاسبه از مقادیری که کاربر دستی وارد کرده انجام می‌شود، نه محاسبه خودکار
        $check_total = 0;
        $check_data = [];
        for ($i = 1; $i <= 5; $i++) {
            $amount = filter_var(str_replace(',', '', $_POST["check_{$i}_amount"] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
            $check_total += $amount; // فقط جمع مقادیر وارد شده توسط کاربر
            
            $check_data["check_{$i}_amount"] = $amount;
            $check_data["check_{$i}_bank_name"] = trim($_POST["check_{$i}_bank_name"] ?? '');
            $check_data["check_{$i}_serial_number"] = trim($_POST["check_{$i}_serial_number"] ?? '');
            
            // تاریخ‌های چک - تبدیل رشته خالی به NULL برای ستون‌های DATE
            $received_date = trim($_POST["check_{$i}_received_date"] ?? '');
            $due_date = trim($_POST["check_{$i}_due_date"] ?? '');
            $check_data["check_{$i}_received_date"] = (empty($received_date) || $received_date === '0000-00-00' || $received_date === '0000-00-00 00:00:00') ? null : $received_date;
            $check_data["check_{$i}_due_date"] = (empty($due_date) || $due_date === '0000-00-00' || $due_date === '0000-00-00 00:00:00') ? null : $due_date;
        }
        
        // تاریخ‌ها - تبدیل رشته خالی به NULL برای ستون‌های DATE
        $warranty_date_input = trim($_POST['warranty_date'] ?? '');
        $birth_date_input = trim($_POST['birth_date'] ?? '');
        $warranty_date_raw = (empty($warranty_date_input) || $warranty_date_input === '0000-00-00' || $warranty_date_input === '0000-00-00 00:00:00') ? null : $warranty_date_input;
        $birth_date_raw = (empty($birth_date_input) || $birth_date_input === '0000-00-00' || $birth_date_input === '0000-00-00 00:00:00') ? null : $birth_date_input;
        
        // اعتبارسنجی
        if (empty($name) || empty($phone)) {
            $error = 'نام و شماره تلفن الزامی است';
        } elseif ($total_amount < 0) {
            $error = 'مبلغ کل نمی‌تواند منفی باشد';
        } elseif ($discount_amount < 0) {
            $error = 'مبلغ تخفیف نمی‌تواند منفی باشد';
        } elseif ($discount_amount > $total_amount) {
            $error = 'مبلغ تخفیف نمی‌تواند بیشتر از مبلغ کل باشد';
        } else {
            // محاسبه پرداخت نسیه
            $final_amount = $total_amount - $discount_amount;
            $total_paid = $payment_cash + $payment_card + $check_total;
            $payment_credit = max(0, $final_amount - $total_paid);

            // آماده‌سازی پارامترهای چک‌ها
            $check_params = [];
            for ($i = 1; $i <= 5; $i++) {
                $check_params["check_{$i}_amount"] = $check_data["check_{$i}_amount"];
                $check_params["check_{$i}_bank_name"] = $check_data["check_{$i}_bank_name"];
                $check_params["check_{$i}_serial_number"] = $check_data["check_{$i}_serial_number"];
                $check_params["check_{$i}_received_date"] = $check_data["check_{$i}_received_date"];
                $check_params["check_{$i}_due_date"] = $check_data["check_{$i}_due_date"];
            }
            
            // بروزرسانی اطلاعات - فقط UPDATE مستقیم بدون هیچ محاسبه خودکار
            // تمام مقادیر دقیقاً همان چیزی است که کاربر در فرم وارد کرده
            $db->query("
                UPDATE customers 
                SET 
                    name = :name,
                    phone = :phone,
                    national_id = :national_id,
                    total_amount = :total_amount,
                    discount_amount = :discount_amount,
                    notes = :notes,
                    new_battery_type = :new_battery_type,
                    new_battery_ampere = :new_battery_ampere,
                    used_battery_received = :used_battery_received,
                    used_battery_type = :used_battery_type,
                    used_battery_ampere = :used_battery_ampere,
                    used_battery_desc = :used_battery_desc,
                    payment_method = :payment_method,
                    payment_cash = :payment_cash,
                    payment_card = :payment_card,
                    payment_check = :payment_check,
                    payment_credit = :payment_credit,
                    warranty_date = :warranty_date,
                    birth_date = :birth_date,
                    check_1_amount = :check_1_amount,
                    check_1_bank_name = :check_1_bank_name,
                    check_1_serial_number = :check_1_serial_number,
                    check_1_received_date = :check_1_received_date,
                    check_1_due_date = :check_1_due_date,
                    check_2_amount = :check_2_amount,
                    check_2_bank_name = :check_2_bank_name,
                    check_2_serial_number = :check_2_serial_number,
                    check_2_received_date = :check_2_received_date,
                    check_2_due_date = :check_2_due_date,
                    check_3_amount = :check_3_amount,
                    check_3_bank_name = :check_3_bank_name,
                    check_3_serial_number = :check_3_serial_number,
                    check_3_received_date = :check_3_received_date,
                    check_3_due_date = :check_3_due_date,
                    check_4_amount = :check_4_amount,
                    check_4_bank_name = :check_4_bank_name,
                    check_4_serial_number = :check_4_serial_number,
                    check_4_received_date = :check_4_received_date,
                    check_4_due_date = :check_4_due_date,
                    check_5_amount = :check_5_amount,
                    check_5_bank_name = :check_5_bank_name,
                    check_5_serial_number = :check_5_serial_number,
                    check_5_received_date = :check_5_received_date,
                    check_5_due_date = :check_5_due_date,
                    updated_at = NOW()
                WHERE id = :id
            ", array_merge([
                'name' => $name,
                'phone' => $phone,
                'national_id' => $national_id,
                'total_amount' => $total_amount,
                'discount_amount' => $discount_amount,
                'notes' => $notes,
                'new_battery_type' => $new_battery_type,
                'new_battery_ampere' => $new_battery_ampere,
                'used_battery_received' => $used_battery_received,
                'used_battery_type' => $used_battery_type,
                'used_battery_ampere' => $used_battery_ampere,
                'used_battery_desc' => $used_battery_desc,
                'payment_method' => $payment_method,
                'payment_cash' => $payment_cash,
                'payment_card' => $payment_card,
                'payment_check' => $check_total,
                'payment_credit' => $payment_credit,
                'warranty_date' => $warranty_date_raw,
                'birth_date' => $birth_date_raw,
                'id' => $customer_id
            ], $check_params));
            
            if ($db->rowCount() > 0) {
                $success = 'فاکتور با موفقیت بروزرسانی شد';
                // دریافت اطلاعات بروزرسانی شده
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
            } else {
                $error = 'هیچ تغییری اعمال نشد';
            }
        }
    }
    
} catch (Exception $e) {
    $error = 'خطا در دریافت اطلاعات: ' . $e->getMessage();
}

// مقادیر خام تاریخ‌ها از دیتابیس (بدون هیچ تبدیل)
// حذف مقادیر نامعتبر مثل 0000-00-00
$warranty_date_raw = '';
if (isset($customer['warranty_date']) && 
    !empty($customer['warranty_date']) && 
    $customer['warranty_date'] !== '0000-00-00' && 
    $customer['warranty_date'] !== '0000-00-00 00:00:00') {
    $warranty_date_raw = $customer['warranty_date'];
}

$birth_date_raw = '';
if (isset($customer['birth_date']) && 
    !empty($customer['birth_date']) && 
    $customer['birth_date'] !== '0000-00-00' && 
    $customer['birth_date'] !== '0000-00-00 00:00:00') {
    $birth_date_raw = $customer['birth_date'];
}

// تشخیص روش‌های پرداخت فعال
$has_cash = !empty($customer['payment_cash']) && $customer['payment_cash'] > 0;
$has_card = !empty($customer['payment_card']) && $customer['payment_card'] > 0;
$has_check = !empty($customer['payment_check']) && $customer['payment_check'] > 0;
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> - پنل مدیریت</title>
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    
    <!-- CSS -->
    <link href="/css/style.css" rel="stylesheet">
    <link href="/css/sidebar-styles.css" rel="stylesheet">
    <link href="/css/space-optimization.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <style>
        :root {
            --primary-color: #094251;
            --accent-color: #FFD166;
            --bg-color: #F9FAFB;
            --text-dark: #333;
            --text-light: #666;
            --success-color: #28a745;
            --danger-color: #dc3545;
        }

        * {
            font-family: 'Vazirmatn', sans-serif;
        }

        body {
            background-color: var(--bg-color);
            color: var(--text-dark);
        }

        .invoice-card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(9, 66, 81, 0.1);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .invoice-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, #0a4a5a 100%);
            color: var(--accent-color);
            padding: 1.5rem;
            text-align: center;
        }

        .invoice-header h1 {
            font-size: 1.8rem;
            font-weight: 700;
            margin: 0;
        }

        .invoice-header p {
            margin: 0.5rem 0 0 0;
            opacity: 0.9;
        }

        .invoice-content {
            padding: 2rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            font-weight: 500;
            color: var(--primary-color);
            margin-bottom: 0.4rem;
            display: block;
            font-size: 0.9rem;
        }

        .form-control, .form-select {
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            padding: 0.5rem 0.75rem;
            font-size: 0.9rem;
            transition: border-color 0.3s ease;
            width: 100%;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(9, 66, 81, 0.25);
            outline: none;
        }

        .form-control:invalid {
            border-color: var(--danger-color);
        }
        
        /* تنظیمات دو ستونه */
        .row .col-md-6 {
            padding-right: 10px;
            padding-left: 10px;
        }
        
        .form-group {
            margin-bottom: 1rem;
        }

        .previous-value {
            font-size: 0.85rem;
            color: var(--text-light);
            margin-top: 0.25rem;
            padding: 0.25rem 0.5rem;
            background: #f8f9fa;
            border-radius: 4px;
            border-right: 3px solid var(--accent-color);
        }

        .previous-value i {
            margin-left: 0.25rem;
            color: var(--primary-color);
        }

        .btn-primary {
            background: var(--primary-color);
            border-color: var(--primary-color);
            padding: 0.75rem 2rem;
            font-weight: 600;
            border-radius: 8px;
            font-size: 1rem;
        }

        .btn-primary:hover {
            background: #0a4a5a;
            border-color: #0a4a5a;
        }

        .btn-secondary {
            background: #6c757d;
            border-color: #6c757d;
            padding: 0.75rem 2rem;
            font-weight: 600;
            border-radius: 8px;
            font-size: 1rem;
        }

        .final-summary {
            background: var(--accent-color);
            color: var(--primary-color);
            padding: 1.5rem;
            border-radius: 8px;
            text-align: center;
            font-size: 1.2rem;
            font-weight: 700;
            margin: 1.5rem 0;
            box-shadow: 0 2px 8px rgba(255, 209, 102, 0.3);
        }

        .alert {
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border: none;
        }

        .alert-success {
            background-color: rgba(40, 167, 69, 0.1);
            color: var(--success-color);
            border-right: 4px solid var(--success-color);
        }

        .alert-danger {
            background-color: rgba(220, 53, 69, 0.1);
            color: var(--danger-color);
            border-right: 4px solid var(--danger-color);
        }

        .customer-info {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            border-right: 4px solid var(--primary-color);
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
            padding: 0.25rem 0;
        }

        .info-label {
            font-weight: 600;
            color: var(--text-light);
        }

        .info-value {
            color: var(--text-dark);
        }

        .required {
            color: var(--danger-color);
        }

        /* Layout Optimization */
        .main-content {
            width: 100%;
            max-width: 100%;
            padding: 0 !important;
        }

        .content-wrapper {
            padding: 1rem !important;
            width: 100% !important;
            max-width: 100% !important;
            margin: 0 !important;
            box-sizing: border-box !important;
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .invoice-content {
                padding: 1.25rem;
            }
            
            .row .col-md-6 {
                padding-right: 8px;
                padding-left: 8px;
            }
        }

        @media (max-width: 768px) {
            .invoice-content {
                padding: 1rem;
            }
            
            .invoice-header {
                padding: 1rem;
            }
            
            .invoice-header h1 {
                font-size: 1.5rem;
            }
            
            .info-row {
                flex-direction: column;
                gap: 0.25rem;
            }
            
            /* فرم‌ها یک ستونه بشن */
            .row .col-md-6,
            .row .col-md-4,
            .row .col-md-3 {
                width: 100% !important;
                max-width: 100% !important;
                padding-right: 0;
                padding-left: 0;
                margin-bottom: 0.75rem;
            }
            
            .btn-primary,
            .btn-secondary {
                width: 100%;
                margin-bottom: 0.5rem;
            }
            
            .customer-info {
                padding: 1rem;
            }
        }

        @media (max-width: 480px) {
            .invoice-content {
                padding: 0.75rem;
            }
            
            .invoice-header h1 {
                font-size: 1.2rem;
            }
            
            .form-control,
            .form-select {
                font-size: 0.85rem;
                padding: 0.4rem 0.6rem;
            }
            
            .btn-primary,
            .btn-secondary {
                padding: 0.6rem 1rem;
                font-size: 0.9rem;
            }
            
            .final-summary {
                font-size: 1rem;
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
    <!-- Mobile Hamburger Menu Button -->
    <button class="menu-toggle" id="menuToggle" aria-label="Toggle Menu">
        ☰
    </button>
    
    <div class="app-container">
        <!-- Sidebar -->
        <?php renderSidebar('dashboard'); ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <div class="content-wrapper">
                <div class="page-header">
                    <h1><i class="fa-solid fa-edit"></i> ویرایش فاکتور</h1>
                    <p class="text-muted">ویرایش اطلاعات فاکتور مشتری</p>
                </div>
                
                <div class="invoice-card">
                    <div class="invoice-header">
                        <h1><i class="fa-solid fa-file-invoice"></i> ویرایش فاکتور شماره <?php echo $customer_id; ?></h1>
                        <p>مشتری: <?php echo isset($customer) ? htmlspecialchars($customer['name'] ?? '') : 'نامشخص'; ?></p>
                    </div>
                    
                    <div class="invoice-content">
                        <?php if ($success): ?>
                            <div class="alert alert-success">
                                <i class="fa-solid fa-check-circle"></i> <?php echo $success; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="fa-solid fa-exclamation-triangle"></i> <?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- اطلاعات کلی مشتری -->
                        <div class="customer-info">
                            <h5><i class="fa-solid fa-info-circle"></i> اطلاعات کلی</h5>
                            <div class="info-row">
                                <span class="info-label">تاریخ ثبت:</span>
                                <span class="info-value"><?php echo isset($customer['created_at']) ? gregorianToJalaliDateOnly($customer['created_at']) : 'نامشخص'; ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">معرف:</span>
                                <span class="info-value"><?php echo htmlspecialchars($customer['referrer_name'] ?? 'بدون معرف'); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">کد معرف:</span>
                                <span class="info-value"><?php echo htmlspecialchars($customer['referral_code'] ?? '---'); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">مدیر:</span>
                                <span class="info-value"><?php echo htmlspecialchars($customer['manager_name'] ?? 'مدیر سیستم'); ?></span>
                            </div>
                        </div>
                        
                        <!-- فرم ویرایش -->
                        <form method="POST" id="invoiceForm">
                            <input type="hidden" name="customer_id" value="<?php echo $customer_id; ?>">
                            
                            <!-- ردیف 1: نام و تلفن -->
                            <div class="row">
                                <div class="col-md-6">
                                <label class="form-label" for="customer_name">
                                    نام مشتری <span class="required">*</span>
                                </label>
                                <input type="text" class="form-control" id="customer_name" name="customer_name" 
                                       value="<?php echo isset($customer) ? htmlspecialchars($customer['name'] ?? '') : ''; ?>" required>
                            </div>
                            
                                <div class="col-md-6">
                                <label class="form-label" for="customer_phone">
                                    شماره تلفن <span class="required">*</span>
                                </label>
                                <input type="text" class="form-control" id="customer_phone" name="customer_phone" 
                                       value="<?php echo isset($customer) ? htmlspecialchars($customer['phone'] ?? '') : ''; ?>" required>
                                </div>
                            </div>
                            
                            <!-- ردیف 1.5: کد ملی -->
                            <div class="row mt-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="national_id">کد ملی</label>
                                    <input type="text" class="form-control" id="national_id" name="national_id" 
                                           maxlength="10" 
                                           value="<?php echo isset($customer) ? htmlspecialchars($customer['national_id'] ?? '') : ''; ?>">
                                </div>
                            </div>
                            
                            <!-- ردیف 2: مبلغ کل و تخفیف -->
                            <div class="row">
                                <div class="col-md-4">
                                    <label class="form-label" for="total_amount">
                                        مبلغ کل (ریال) <span class="required">*</span>
                                    </label>
                                    <input type="text" class="form-control" id="total_amount" name="total_amount" 
                                           value="<?php echo isset($customer) ? number_format($customer['total_amount'] ?? 0) : '0'; ?>" 
                                           required>
                                </div>
                            
                                <div class="col-md-4">
                                    <label class="form-label" for="discount_amount">
                                        مبلغ تخفیف (ریال)
                                    </label>
                                    <input type="text" class="form-control" id="discount_amount" name="discount_amount" 
                                           value="<?php echo isset($customer) ? number_format($customer['discount_amount'] ?? 0) : '0'; ?>">
                                </div>
                                
                                <div class="col-md-4">
                                    <label class="form-label" for="discount_percent">
                                        تخفیف درصد (%)
                                    </label>
                                    <input type="number" step="0.01" min="0" max="100" class="form-control" id="discount_percent" name="discount_percent"
                                           value="<?php echo isset($discountPercentValue) && $discountPercentValue !== '' ? $discountPercentValue : ''; ?>">
                                </div>
                            </div>
                            
                            <!-- ردیف 3: تاریخ تولد و تاریخ گارانتی -->
                            <div class="row">
                                <div class="col-md-6">
                                    <label class="form-label" for="birth_date">تاریخ تولد مشتری</label>
                                    <input type="text" class="form-control" id="birth_date" name="birth_date" 
                                           value="<?php echo htmlspecialchars($birth_date_raw ?? ''); ?>">
                                </div>
                                
                                <div class="col-md-6">
                                    <label class="form-label" for="warranty_date">تاریخ گارانتی</label>
                                    <input type="text" class="form-control" id="warranty_date" name="warranty_date" 
                                           value="<?php echo htmlspecialchars($warranty_date_raw ?? ''); ?>">
                                </div>
                            </div>
                            
                            <!-- ردیف 4: باطری جدید -->
                            <div class="row mt-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="new_battery_type">نوع باطری نو</label>
                                    <input type="text" class="form-control" id="new_battery_type" name="new_battery_type" 
                                           value="<?php echo isset($customer) ? htmlspecialchars($customer['new_battery_type'] ?? '') : ''; ?>">
                                </div>
                                
                                <div class="col-md-6">
                                    <label class="form-label" for="new_battery_ampere">آمپر باطری نو</label>
                                    <input type="text" class="form-control" id="new_battery_ampere" name="new_battery_ampere" 
                                           value="<?php echo isset($customer) ? htmlspecialchars($customer['new_battery_ampere'] ?? '') : ''; ?>">
                                </div>
                            </div>
                            
                            <!-- ردیف 5: باطری فرسوده دریافت شد؟ -->
                            <div class="row mt-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="used_battery_received">باطری فرسوده دریافت شد؟</label>
                                    <select class="form-select" id="used_battery_received" name="used_battery_received">
                                        <option value="0" <?php echo (isset($customer) && $customer['used_battery_received'] == 0) ? 'selected' : ''; ?>>خیر</option>
                                        <option value="1" <?php echo (isset($customer) && $customer['used_battery_received'] == 1) ? 'selected' : ''; ?>>بله</option>
                                    </select>
                                </div>
                            </div>
                            
                            <!-- ردیف 6: اطلاعات باطری فرسوده -->
                            <div class="row mt-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="used_battery_type">نوع باطری فرسوده</label>
                                    <input type="text" class="form-control" id="used_battery_type" name="used_battery_type" 
                                           value="<?php echo isset($customer) ? htmlspecialchars($customer['used_battery_type'] ?? '') : ''; ?>">
                                </div>
                                
                                <div class="col-md-6">
                                    <label class="form-label" for="used_battery_ampere">آمپر باطری فرسوده</label>
                                    <input type="text" class="form-control" id="used_battery_ampere" name="used_battery_ampere" 
                                           value="<?php echo isset($customer) ? htmlspecialchars($customer['used_battery_ampere'] ?? '') : ''; ?>">
                                </div>
                            </div>
                            
                            <!-- ردیف 7: توضیحات باطری فرسوده -->
                            <div class="row mt-3">
                                <div class="col-md-12">
                                    <label class="form-label" for="used_battery_desc">توضیحات باطری فرسوده</label>
                                    <textarea class="form-control" id="used_battery_desc" name="used_battery_desc" rows="2"><?php echo isset($customer) ? htmlspecialchars($customer['used_battery_desc'] ?? '') : ''; ?></textarea>
                                </div>
                            </div>
                            
                            <hr class="my-4">
                            <h6 class="mb-3">💳 روش‌های پرداخت</h6>
                            
                            <!-- انتخاب نوع پرداخت -->
                            <div class="row">
                                <div class="col-12">
                                    <label class="form-label">نوع پرداخت (می‌توانید چند مورد انتخاب کنید)</label>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="checkbox" id="payment_cash_check" name="payment_cash_check" <?php echo $has_cash ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="payment_cash_check">نقدی</label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="checkbox" id="payment_card_check" name="payment_card_check" <?php echo $has_card ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="payment_card_check">کارت به کارت</label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="checkbox" id="payment_check_check" name="payment_check_check" <?php echo $has_check ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="payment_check_check">چک</label>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- بخش اطلاعات پرداخت نقدی -->
                            <div id="cash_payment_section" class="payment-section mt-3" style="display: <?php echo $has_cash ? 'block' : 'none'; ?>;">
                                <div class="alert alert-info">
                                    <strong>💰 پرداخت نقدی</strong>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <label class="form-label" for="payment_cash">مبلغ نقدی (ریال)</label>
                                        <input type="text" class="form-control" id="payment_cash" name="payment_cash" 
                                               value="<?php echo isset($customer) ? number_format($customer['payment_cash'] ?? 0) : '0'; ?>">
                                    </div>
                                </div>
                            </div>
                            
                            <!-- بخش اطلاعات پرداخت کارتی -->
                            <div id="card_payment_section" class="payment-section mt-3" style="display: <?php echo $has_card ? 'block' : 'none'; ?>;">
                                <div class="alert alert-info">
                                    <strong>💳 پرداخت کارتی</strong>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <label class="form-label" for="payment_card">مبلغ کارتی (ریال)</label>
                                        <input type="text" class="form-control" id="payment_card" name="payment_card" 
                                               value="<?php echo isset($customer) ? number_format($customer['payment_card'] ?? 0) : '0'; ?>">
                                    </div>
                                </div>
                            </div>
                            
                            <!-- بخش اطلاعات چک -->
                            <div id="check_payment_section" class="payment-section mt-3" style="display: <?php echo $has_check ? 'block' : 'none'; ?>;">
                                <div class="alert alert-info">
                                    <strong>📝 پرداخت با چک</strong>
                                </div>
                                <?php 
                                // فقط چک‌هایی که مبلغ دارند را نمایش می‌دهیم
                                $valid_checks_count = 0;
                                for ($i = 1; $i <= 5; $i++) {
                                    if (!empty($customer["check_{$i}_amount"]) && $customer["check_{$i}_amount"] > 0) {
                                        $valid_checks_count++;
                                    }
                                }
                                
                                // اگر هیچ چکی ثبت نشده، یک مورد خالی نمایش می‌دهیم
                                $display_count = max(1, $valid_checks_count);
                                
                                for ($i = 1; $i <= $display_count; $i++): 
                                    $check_amount = $customer["check_{$i}_amount"] ?? 0;
                                    $check_bank = $customer["check_{$i}_bank_name"] ?? '';
                                    $check_serial = $customer["check_{$i}_serial_number"] ?? '';
                                    
                                    // مقادیر خام تاریخ‌های چک (حذف مقادیر نامعتبر)
                                    $check_received_date = '';
                                    if (isset($customer["check_{$i}_received_date"]) && 
                                        !empty($customer["check_{$i}_received_date"]) && 
                                        $customer["check_{$i}_received_date"] !== '0000-00-00' && 
                                        $customer["check_{$i}_received_date"] !== '0000-00-00 00:00:00') {
                                        $check_received_date = $customer["check_{$i}_received_date"];
                                    }
                                    
                                    $check_due_date = '';
                                    if (isset($customer["check_{$i}_due_date"]) && 
                                        !empty($customer["check_{$i}_due_date"]) && 
                                        $customer["check_{$i}_due_date"] !== '0000-00-00' && 
                                        $customer["check_{$i}_due_date"] !== '0000-00-00 00:00:00') {
                                        $check_due_date = $customer["check_{$i}_due_date"];
                                    }
                                ?>
                                    <?php if ($i > 1): ?>
                                        <hr>
                                    <?php endif; ?>
                                    <div class="mt-2">
                                        <strong>چک شماره <?php echo $i; ?></strong>
                                        <div class="row mt-2">
                                            <div class="col-md-3">
                                                <label class="form-label" for="check_<?php echo $i; ?>_amount">مبلغ (ریال)</label>
                                                <input type="text" class="form-control" id="check_<?php echo $i; ?>_amount" name="check_<?php echo $i; ?>_amount" 
                                                       value="<?php echo number_format($check_amount); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="check_<?php echo $i; ?>_bank_name">نام بانک</label>
                                                <input type="text" class="form-control" id="check_<?php echo $i; ?>_bank_name" name="check_<?php echo $i; ?>_bank_name" 
                                                       value="<?php echo htmlspecialchars($check_bank ?? ''); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="check_<?php echo $i; ?>_serial_number">شماره چک</label>
                                                <input type="text" class="form-control" id="check_<?php echo $i; ?>_serial_number" name="check_<?php echo $i; ?>_serial_number" 
                                                       value="<?php echo htmlspecialchars($check_serial ?? ''); ?>">
                                            </div>
                                        </div>
                                        <!-- همیشه فیلدهای تاریخ را نمایش می‌دهیم (حتی اگر خالی باشند) -->
                                        <div class="row mt-2">
                                            <div class="col-md-3">
                                                <label class="form-label" for="check_<?php echo $i; ?>_received_date">تاریخ دریافت</label>
                                                <input type="text" class="form-control" id="check_<?php echo $i; ?>_received_date" name="check_<?php echo $i; ?>_received_date" 
                                                       value="<?php echo htmlspecialchars($check_received_date ?? ''); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="check_<?php echo $i; ?>_due_date">تاریخ سررسید</label>
                                                <input type="text" class="form-control" id="check_<?php echo $i; ?>_due_date" name="check_<?php echo $i; ?>_due_date" 
                                                       value="<?php echo htmlspecialchars($check_due_date ?? ''); ?>">
                                            </div>
                                        </div>
                                    </div>
                                <?php endfor; ?>
                            </div>
                            
                            <hr class="my-4">
                            <h6 class="mb-3">📝 یادداشت‌ها</h6>
                            
                            <!-- یادداشت فاکتور -->
                            <div class="row">
                                <div class="col-md-12">
                                    <label class="form-label" for="notes">یادداشت فاکتور</label>
                                <textarea class="form-control" id="notes" name="notes" rows="3"><?php echo isset($customer) ? htmlspecialchars($customer['notes'] ?? '') : ''; ?></textarea>
                                </div>
                            </div>
                            
                            <!-- مبلغ نهایی -->
                            <div class="final-summary mt-4">
                                <i class="fa-solid fa-money-bill-wave"></i>
                                مبلغ نهایی: <span id="finalAmount"><?php echo isset($customer) ? number_format(($customer['total_amount'] ?? 0) - ($customer['discount_amount'] ?? 0)) : 0; ?></span> ریال
                            </div>
                            
                            <!-- دکمه‌های عملیات -->
                            <div class="d-flex gap-3 justify-content-center mt-4">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fa-solid fa-save"></i> ذخیره تغییرات
                                </button>
                                <a href="../dashboard.php" class="btn btn-secondary">
                                    <i class="fa-solid fa-arrow-right"></i> بازگشت به داشبورد
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- Responsive Sidebar JS -->
    <script src="/js/sidebar-responsive.js"></script>

    <script>
        $(document).ready(function() {
            // ⚠️ مهم: در صفحه ویرایش، هیچ محاسبه خودکاری انجام نمی‌شود
            // مبلغ نهایی فقط برای نمایش است و از مقادیر دیتابیس محاسبه می‌شود
            // کاربر باید خودش مقادیر را تغییر دهد
            
            const formatCurrency = (value) => {
                const numeric = value.replace(/[^\d]/g, '');
                if (!numeric) return '';
                return parseInt(numeric, 10).toLocaleString('en-US');
            };
            
            const bindCurrencyInput = (selector) => {
                $(selector).on('input', function() {
                    const caret = this.selectionStart;
                    const formatted = formatCurrency($(this).val());
                    $(this).val(formatted);
                    this.selectionEnd = this.selectionStart = caret;
                }).on('blur', function() {
                    const formatted = formatCurrency($(this).val());
                    $(this).val(formatted);
                });
            };
            
            const parseNumeric = (val) => {
                if (!val) return 0;
                return parseInt(val.toString().replace(/,/g, '')) || 0;
            };
            
            const $totalAmount = $('#total_amount');
            const $discountAmount = $('#discount_amount');
            const $discountPercent = $('#discount_percent');
            let isDiscountSyncing = false;
            
            const updatePercentField = (triggerCalc = true) => {
                if (!$discountPercent.length) return;
                if (isDiscountSyncing) return;
                const total = parseNumeric($totalAmount.val());
                const amount = parseNumeric($discountAmount.val());
                const percent = total > 0 ? (amount / total) * 100 : 0;
                $discountPercent.val(percent ? percent.toFixed(2) : '');
                if (triggerCalc) {
                    calculateFinalAmount();
                }
            };
            
            const updateAmountFromPercent = (triggerCalc = true) => {
                if (!$discountPercent.length) return;
                let percent = parseFloat(($discountPercent.val() || '').toString().replace(',', '.')) || 0;
                if (percent < 0) percent = 0;
                if (percent > 100) percent = 100;
                const total = parseNumeric($totalAmount.val());
                const amount = Math.round(total * (percent / 100));
                isDiscountSyncing = true;
                $discountAmount.val(amount ? amount.toLocaleString('en-US') : '');
                isDiscountSyncing = false;
                if (triggerCalc) {
                    calculateFinalAmount();
                }
            };
            
            // محاسبه مبلغ نهایی - فقط برای نمایش (نه تغییر مقدار فیلدها)
            function calculateFinalAmount() {
                // این تابع فقط مقدار نمایشی را به‌روز می‌کند، نه مقدار فیلدها را
                const total = parseNumeric($totalAmount.val());
                const discount = parseNumeric($discountAmount.val());
                const final = total - discount;
                
                // فقط نمایش را به‌روز می‌کنیم، نه مقدار فیلدها را
                $('#finalAmount').text(final.toLocaleString('fa-IR'));
            }
            
            // بروزرسانی نمایش مبلغ نهایی هنگام تغییر مقادیر (فقط برای نمایش)
            $('#total_amount, #discount_amount').on('input', calculateFinalAmount);
            
            if ($discountPercent.length) {
                $discountPercent.on('input', function() {
                    updateAmountFromPercent();
                });
            }
            
            $discountAmount.on('input', function() {
                if (!isDiscountSyncing) {
                    updatePercentField(false);
                }
            });
            
            $totalAmount.on('input', function() {
                if ($discountPercent.val()) {
                    updateAmountFromPercent(false);
                } else {
                    updatePercentField(false);
                }
            });
            
            updatePercentField(false);
            
            // اعتبارسنجی فرم
            $('#invoiceForm').on('submit', function(e) {
                const total = parseFloat($('#total_amount').val().replace(/,/g, '')) || 0;
                const discount = parseFloat($('#discount_amount').val().replace(/,/g, '')) || 0;
                
                if (discount > total) {
                    e.preventDefault();
                    alert('مبلغ تخفیف نمی‌تواند بیشتر از مبلغ کل باشد');
                    $('#discount_amount').focus();
                    return false;
                }
            });
            
            // فرمت کردن اعداد هنگام تایپ - فقط تبدیل به فرمت جدا دار
            $('#total_amount').on('blur', function() {
                const value = $(this).val().replace(/,/g, '');
                if (value && !isNaN(value)) {
                    $(this).val(value.toLocaleString('en-US'));
                }
            });
            
            $('#discount_amount').on('blur', function() {
                const value = $(this).val().replace(/,/g, '');
                if (value && !isNaN(value)) {
                    $(this).val(value.toLocaleString('en-US'));
                }
            });
            
            // فرمت کردن فیلدهای پرداخت
            // فرمت کردن مبالغ پرداختی
            bindCurrencyInput('#payment_cash');
            bindCurrencyInput('#payment_card');
            
            for (let i = 1; i <= 5; i++) {
                bindCurrencyInput(`#check_${i}_amount`);
            }
            
            // نمایش/مخفی کردن بخش‌های پرداخت
            // ⚠️ مهم: هنگام uncheck کردن، مقدار فیلدها را تغییر نمی‌دهیم
            // کاربر باید خودش تصمیم بگیرد که آیا می‌خواهد مقدار را پاک کند یا نه
            $('#payment_cash_check').change(function() {
                if ($(this).is(':checked')) {
                    $('#cash_payment_section').slideDown();
                } else {
                    $('#cash_payment_section').slideUp();
                    // حذف شد: $('#payment_cash').val(''); - نباید خودکار پاک شود
                }
            });
            
            $('#payment_card_check').change(function() {
                if ($(this).is(':checked')) {
                    $('#card_payment_section').slideDown();
                } else {
                    $('#card_payment_section').slideUp();
                    // حذف شد: $('#payment_card').val(''); - نباید خودکار پاک شود
                }
            });
            
            $('#payment_check_check').change(function() {
                if ($(this).is(':checked')) {
                    $('#check_payment_section').slideDown();
                } else {
                    $('#check_payment_section').slideUp();
                    for (let i = 1; i <= 5; i++) {
                        $('#check_' + i + '_amount').val('');
                    }
                }
            });
        });
    </script>
</body>
</html>

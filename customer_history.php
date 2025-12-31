<?php
/**
 * صفحه سوابق خرید مشتری - نمایش کامل و بزرگ
 */
require_once 'config.php';

// بررسی دسترسی
if (session_status() == PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$db = Database::getInstance();

// تابع کمکی برای نمایش تاریخ
function displayDate($date) {
    if (empty($date) || $date === '0000-00-00' || $date === null) {
        return '-';
    }
    
    // بررسی اینکه آیا تاریخ قبلاً شمسی است یا میلادی
    // اگر فرمت YYYY-MM-DD است و سال آن بین 1300 تا 1500 است، احتمالاً شمسی است
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $year = (int)substr($date, 0, 4);
        if ($year >= 1300 && $year <= 1500) {
            // تاریخ شمسی است، آن را به فرمت YYYY/MM/DD تبدیل کن
            return str_replace('-', '/', $date);
        }
    }
    
    // اگر فرمت YYYY/MM/DD است، مستقیماً نمایش دهیم
    if (preg_match('/^\d{4}\/\d{2}\/\d{2}$/', $date)) {
        return $date;
    }
    
    // اگر تاریخ میلادی است، تبدیل کنیم
    return JalaliDate::toJalali($date);
}

// دریافت شماره تلفن از URL
$phone = Utils::sanitize($_GET['phone'] ?? '');
$customerName = Utils::sanitize($_GET['name'] ?? '');

if (empty($phone)) {
    header('Location: customers.php');
    exit();
}

// دریافت اطلاعات مشتری
$db->query("
    SELECT 
        MAX(c.name) as name, 
        c.phone, 
        MAX(c.national_id) as national_id, 
        MAX(c.birth_date) as birth_date, 
        MAX(c.address) as address,
        MAX(c.car_type) as car_type,
        COUNT(*) as total_visits,
        SUM(c.total_amount) as total_spent,
        SUM(c.payment_credit) as total_debt,
        MIN(c.purchase_date) as first_purchase,
        MAX(c.purchase_date) as last_purchase
    FROM customers c 
    WHERE c.phone = :phone
    GROUP BY c.phone
", ['phone' => $phone]);

$customerInfo = $db->getOne();

if (!$customerInfo) {
    header('Location: customers.php?error=customer_not_found');
    exit();
}

$db->query("
    SELECT 
        c.id, c.invoice_number, c.purchase_date, c.total_amount, c.discount_amount,
        c.payment_cash, c.payment_card, c.payment_check, c.payment_credit,
        c.credit_due_date, c.credit_notes, c.notes,
        c.car_type, c.address,
        c.used_battery_received, c.used_battery_desc, c.used_battery_type, c.used_battery_ampere,
        c.warranty_date,
        c.check_1_amount, c.check_1_bank_name, c.check_1_branch_code, c.check_1_received_date, c.check_1_due_date, c.check_1_serial_number, c.check_1_sayadi_id, c.check_1_account_number,
        c.check_2_amount, c.check_2_bank_name, c.check_2_branch_code, c.check_2_received_date, c.check_2_due_date, c.check_2_serial_number, c.check_2_sayadi_id, c.check_2_account_number,
        c.check_3_amount, c.check_3_bank_name, c.check_3_branch_code, c.check_3_received_date, c.check_3_due_date, c.check_3_serial_number, c.check_3_sayadi_id, c.check_3_account_number,
        c.check_4_amount, c.check_4_bank_name, c.check_4_branch_code, c.check_4_received_date, c.check_4_due_date, c.check_4_serial_number, c.check_4_sayadi_id, c.check_4_account_number,
        c.check_5_amount, c.check_5_bank_name, c.check_5_branch_code, c.check_5_received_date, c.check_5_due_date, c.check_5_serial_number, c.check_5_sayadi_id, c.check_5_account_number,
        ci.item_name, ci.ampere, ci.quantity, ci.serial_number AS ci_serial_number, ci.warranty_date AS ci_warranty_date
    FROM customers c
    LEFT JOIN customer_items ci ON ci.customer_id = c.id
    WHERE c.phone = :phone
    ORDER BY c.purchase_date DESC, c.id DESC, ci.id ASC
", ['phone' => $phone]);

$rawRecords = $db->getAll() ?: [];

$purchases = [];
foreach ($rawRecords as $record) {
    $id = $record['id'];
    if (!isset($purchases[$id])) {
        $purchases[$id] = [
            'info' => [
                'id' => $record['id'],
                'invoice_number' => $record['invoice_number'],
                'purchase_date' => $record['purchase_date'],
                'total_amount' => $record['total_amount'],
                'discount_amount' => $record['discount_amount'],
                'payment_cash' => $record['payment_cash'],
                'payment_card' => $record['payment_card'],
                'payment_check' => $record['payment_check'],
                'payment_credit' => $record['payment_credit'],
                'credit_due_date' => $record['credit_due_date'],
                'credit_notes' => $record['credit_notes'],
                'notes' => $record['notes'],
                'car_type' => $record['car_type'],
                'address' => $record['address'],
                'used_battery_received' => $record['used_battery_received'],
                'used_battery_desc' => $record['used_battery_desc'],
                'used_battery_type' => $record['used_battery_type'],
                'used_battery_ampere' => $record['used_battery_ampere'],
                'warranty_date' => $record['warranty_date'],
                'checks' => [
                    1 => [
                        'amount' => $record['check_1_amount'],
                        'bank' => $record['check_1_bank_name'],
                        'branch' => $record['check_1_branch_code'],
                        'received_date' => $record['check_1_received_date'],
                        'due_date' => $record['check_1_due_date'],
                        'serial_number' => $record['check_1_serial_number'],
                        'sayadi_id' => $record['check_1_sayadi_id'],
                        'account_number' => $record['check_1_account_number'],
                    ],
                    2 => [
                        'amount' => $record['check_2_amount'],
                        'bank' => $record['check_2_bank_name'],
                        'branch' => $record['check_2_branch_code'],
                        'received_date' => $record['check_2_received_date'],
                        'due_date' => $record['check_2_due_date'],
                        'serial_number' => $record['check_2_serial_number'],
                        'sayadi_id' => $record['check_2_sayadi_id'],
                        'account_number' => $record['check_2_account_number'],
                    ],
                    3 => [
                        'amount' => $record['check_3_amount'],
                        'bank' => $record['check_3_bank_name'],
                        'branch' => $record['check_3_branch_code'],
                        'received_date' => $record['check_3_received_date'],
                        'due_date' => $record['check_3_due_date'],
                        'serial_number' => $record['check_3_serial_number'],
                        'sayadi_id' => $record['check_3_sayadi_id'],
                        'account_number' => $record['check_3_account_number'],
                    ],
                    4 => [
                        'amount' => $record['check_4_amount'],
                        'bank' => $record['check_4_bank_name'],
                        'branch' => $record['check_4_branch_code'],
                        'received_date' => $record['check_4_received_date'],
                        'due_date' => $record['check_4_due_date'],
                        'serial_number' => $record['check_4_serial_number'],
                        'sayadi_id' => $record['check_4_sayadi_id'],
                        'account_number' => $record['check_4_account_number'],
                    ],
                    5 => [
                        'amount' => $record['check_5_amount'],
                        'bank' => $record['check_5_bank_name'],
                        'branch' => $record['check_5_branch_code'],
                        'received_date' => $record['check_5_received_date'],
                        'due_date' => $record['check_5_due_date'],
                        'serial_number' => $record['check_5_serial_number'],
                        'sayadi_id' => $record['check_5_sayadi_id'],
                        'account_number' => $record['check_5_account_number'],
                    ],
                ],
            ],
            'items' => [],
        ];
    }

    if (!empty($record['item_name']) || !empty($record['ampere'])) {
        $purchases[$id]['items'][] = [
            'name' => $record['item_name'] ?? '',
            'ampere' => $record['ampere'] ?? '',
            'quantity' => $record['quantity'] ?? 1,
            'serial' => $record['ci_serial_number'] ?? null,
            'warranty_date' => $record['ci_warranty_date'] ?? null,
        ];
    }
}

$purchases = array_values($purchases);

$pageTitle = 'سوابق خرید ' . $customerInfo['name'];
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
    <link rel="stylesheet" href="css/space-optimization.css">
    <style>
        body {
            background: #f8f9fa;
        }
        .customer-header {
            background: linear-gradient(135deg, #007bff, #0056b3);
            color: white;
            padding: 2rem 0;
            margin-bottom: 2rem;
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #007bff;
        }
        .stat-label {
            color: #6c757d;
            font-size: 0.9rem;
        }
        .purchase-card {
            background: white;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            overflow: hidden;
            box-shadow: 0 2px 15px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
        }
        .purchase-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 25px rgba(0,0,0,0.15);
        }
        .purchase-header {
            background: #f8f9fa;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .purchase-number {
            font-weight: bold;
            color: #007bff;
        }
        .purchase-date {
            color: #6c757d;
            font-size: 0.9rem;
        }
        .purchase-body {
            padding: 1.5rem;
        }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
        }
        .info-section h6 {
            color: #495057;
            margin-bottom: 1rem;
            font-weight: bold;
            border-bottom: 2px solid #007bff;
            padding-bottom: 0.5rem;
        }
        .info-item {
            display: flex;
            justify-content: space-between;
            padding: 0.5rem 0;
            border-bottom: 1px solid #f8f9fa;
        }
        .info-label {
            font-weight: 500;
            color: #6c757d;
        }
        .info-value {
            font-weight: bold;
            color: #495057;
        }
        .debt-highlight {
            color: #dc3545 !important;
            font-weight: bold;
        }
        .back-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
            background: #007bff;
            color: white;
            border: none;
            border-radius: 50px;
            padding: 1rem 1.5rem;
            box-shadow: 0 4px 15px rgba(0,123,255,0.3);
            transition: all 0.3s ease;
        }
        .back-btn:hover {
            background: #0056b3;
            transform: translateY(-2px);
            color: white;
        }
        @media print {
            .back-btn { display: none; }
            .customer-header { background: #007bff !important; }
        }
    </style>
</head>
<body>
    <!-- دکمه بازگشت -->
    <a href="customers.php" class="btn back-btn">
        <i class="fa-solid fa-arrow-right"></i> بازگشت به لیست مشتری‌ها
    </a>

    <!-- هدر اطلاعات مشتری -->
    <div class="customer-header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h1 class="mb-2">
                        <i class="fa-solid fa-user-circle"></i> 
                        <span id="customerNameDisplay"><?php echo htmlspecialchars($customerInfo['name']); ?></span>
                        <button class="btn btn-sm btn-warning ml-2" id="editNameBtn" title="ویرایش نام مشتری" style="font-size: 0.85rem; padding: 0.25rem 0.5rem;">
                            <i class="fa-solid fa-edit"></i> ویرایش
                        </button>
                    </h1>
                    <p class="mb-0">
                        <i class="fa-solid fa-id-card"></i> کد ملی: <?php echo htmlspecialchars($customerInfo['national_id'] ?? ''); ?>
                        <span class="ml-3">
                            <i class="fa-solid fa-phone"></i> <?php echo htmlspecialchars($customerInfo['phone']); ?>
                        </span>
                        <?php if (!empty($customerInfo['car_type'])): ?>
                        <span class="ml-3">
                            <i class="fa-solid fa-car"></i> خودرو: <strong><?php echo htmlspecialchars($customerInfo['car_type']); ?></strong>
                        </span>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="col-md-6 text-md-right">
                    <button onclick="window.print()" class="btn btn-light">
                        <i class="fa-solid fa-print"></i> چاپ گزارش
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="container">
        <!-- آمار کلی -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-number"><?php echo $customerInfo['total_visits']; ?></div>
                    <div class="stat-label">تعداد خرید</div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-number"><?php echo number_format($customerInfo['total_spent'] ?? 0); ?></div>
                    <div class="stat-label">کل خرید (ریال)</div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-number debt-highlight"><?php echo number_format($customerInfo['total_debt'] ?? 0); ?></div>
                    <div class="stat-label">کل بدهی (ریال)</div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <div class="stat-number"><?php echo displayDate($customerInfo['first_purchase']); ?></div>
                    <div class="stat-label">اولین خرید</div>
                </div>
            </div>
        </div>

        <!-- لیست سوابق خرید -->
        <div class="row">
            <div class="col-12">
                <h3 class="mb-4">
                    <i class="fa-solid fa-history text-primary"></i> سوابق خرید 
                    <small class="text-muted">(<?php echo count($purchases); ?> مورد)</small>
                </h3>

                <?php if (empty($purchases)): ?>
                    <div class="alert alert-info text-center">
                        <i class="fa-solid fa-info-circle"></i> هیچ سابقه خریدی یافت نشد.
                    </div>
                <?php else: ?>
                    <?php foreach ($purchases as $index => $purchaseGroup): 
                        $purchase = $purchaseGroup['info'];
                        $items = $purchaseGroup['items'];
                    ?>
                        <div class="purchase-card">
                            <div class="purchase-header">
                                <div class="purchase-number">
                                    خرید #<?php echo count($purchases) - $index; ?>
                                    <?php if (!empty($purchase['invoice_number'])): ?>
                                        - فاکتور: <?php echo htmlspecialchars($purchase['invoice_number']); ?>
                                    <?php endif; ?>
                                </div>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div class="purchase-date">
                                        <i class="fa-solid fa-calendar"></i> 
                                        <?php echo displayDate($purchase['purchase_date']); ?>
                                    </div>
                                    <a href="admin/invoice_edit.php?customer_id=<?php echo $purchase['id']; ?>" class="btn btn-sm btn-primary" title="ویرایش فاکتور">
                                        <i class="fa-solid fa-edit"></i>
                                    </a>
                                </div>
                            </div>
                            <div class="purchase-body">
                                <div class="info-grid">
                                    <!-- اطلاعات مالی -->
                                    <div class="info-section">
                                        <h6><i class="fa-solid fa-money-bill-wave"></i> اطلاعات مالی</h6>
                                        <div class="info-item">
                                            <span class="info-label">مبلغ کل:</span>
                                            <span class="info-value"><?php echo number_format($purchase['total_amount'] ?? 0); ?> ریال</span>
                                        </div>
                                        <div class="info-item">
                                            <span class="info-label">تخفیف:</span>
                                            <span class="info-value"><?php echo number_format($purchase['discount_amount'] ?? 0); ?> ریال</span>
                                        </div>
                                        <div class="info-item">
                                            <span class="info-label">پرداخت نقدی:</span>
                                            <span class="info-value"><?php echo number_format($purchase['payment_cash'] ?? 0); ?> ریال</span>
                                        </div>
                                        <div class="info-item">
                                            <span class="info-label">پرداخت کارت:</span>
                                            <span class="info-value"><?php echo number_format($purchase['payment_card'] ?? 0); ?> ریال</span>
                                        </div>
                                        <div class="info-item">
                                            <span class="info-label">پرداخت چک:</span>
                                            <span class="info-value"><?php echo number_format($purchase['payment_check'] ?? 0); ?> ریال</span>
                                        </div>
                                        <?php if ($purchase['payment_credit'] > 0): ?>
                                        <div class="info-item">
                                            <span class="info-label">بدهی (نسیه):</span>
                                            <span class="info-value debt-highlight"><?php echo number_format($purchase['payment_credit']); ?> ریال</span>
                                        </div>
                                        <?php if (!empty($purchase['credit_due_date'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">موعد تسویه:</span>
                                            <span class="info-value"><?php echo displayDate($purchase['credit_due_date']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <?php endif; ?>
                                    </div>

                                    <!-- اطلاعات باتری -->
                                    <div class="info-section">
                                        <h6><i class="fa-solid fa-car-battery"></i> اطلاعات باتری</h6>
                                        <div class="info-item">
                                            <span class="info-label">نوع خودرو:</span>
                                            <span class="info-value" style="color: #007bff; font-weight: 600;">
                                                <i class="fas fa-car"></i> <?php echo htmlspecialchars(!empty($purchase['car_type']) ? $purchase['car_type'] : '-'); ?>
                                            </span>
                                        </div>
                                        <?php if (!empty($items)): ?>
                                            <?php foreach ($items as $itemIndex => $item): ?>
                                            <div class="item-block" style="padding: 0.75rem; border: 1px solid #f1f1f1; border-radius: 6px; margin-bottom: 0.75rem;">
                                                <div class="info-item">
                                                    <span class="info-label">باتری #<?php echo $itemIndex + 1; ?>:</span>
                                                    <span class="info-value"><?php echo htmlspecialchars($item['name'] ?: 'نامشخص'); ?></span>
                                                </div>
                                                <?php if (!empty($item['ampere'])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">آمپر:</span>
                                                    <span class="info-value"><?php echo htmlspecialchars($item['ampere']); ?></span>
                                                </div>
                                                <?php endif; ?>
                                                <?php if (!empty($item['quantity']) && (int)$item['quantity'] > 1): ?>
                                                <div class="info-item">
                                                    <span class="info-label">تعداد:</span>
                                                    <span class="info-value"><?php echo (int)$item['quantity']; ?></span>
                                                </div>
                                                <?php endif; ?>
                                                <?php if (!empty($item['serial'])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">سریال:</span>
                                                    <span class="info-value"><?php echo htmlspecialchars($item['serial']); ?></span>
                                                </div>
                                                <?php endif; ?>
                                                <?php if (!empty($item['warranty_date'])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">تاریخ گارانتی:</span>
                                                    <span class="info-value"><?php echo displayDate($item['warranty_date']); ?></span>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <div class="info-item">
                                                <span class="info-label">نوع باتری:</span>
                                                <span class="info-value"><?php echo htmlspecialchars($purchase['new_battery_type'] ?? '-'); ?></span>
                                            </div>
                                            <div class="info-item">
                                                <span class="info-label">آمپر:</span>
                                                <span class="info-value"><?php echo htmlspecialchars($purchase['new_battery_ampere'] ?? '-'); ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <div class="info-item">
                                            <span class="info-label">باتری فرسوده:</span>
                                            <span class="info-value"><?php echo $purchase['used_battery_received'] == '1' ? 'تحویل داده شد' : 'تحویل نشد'; ?></span>
                                        </div>
                                        <?php if ($purchase['used_battery_received'] == '1'): ?>
                                        <?php if (!empty($purchase['used_battery_type'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">نوع باتری فرسوده:</span>
                                            <span class="info-value"><?php echo htmlspecialchars($purchase['used_battery_type']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($purchase['used_battery_ampere'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">آمپر باتری فرسوده:</span>
                                            <span class="info-value"><?php echo htmlspecialchars($purchase['used_battery_ampere']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <?php if (!empty($purchase['used_battery_desc'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">توضیحات باتری فرسوده:</span>
                                            <span class="info-value"><?php echo htmlspecialchars($purchase['used_battery_desc']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if (!empty($purchase['warranty_date'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">تاریخ گارانتی:</span>
                                            <span class="info-value"><?php echo displayDate($purchase['warranty_date']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>

                                    <!-- اطلاعات چک‌ها -->
                                    <?php
                                    $hasChecks = false;
                                    for ($i = 1; $i <= 5; $i++) {
                                        if (!empty($purchase["check_{$i}_amount"]) && $purchase["check_{$i}_amount"] > 0) {
                                            $hasChecks = true;
                                            break;
                                        }
                                    }
                                    ?>
                                    <?php if ($hasChecks): ?>
                                    <div class="info-section">
                                        <h6><i class="fa-solid fa-money-check"></i> اطلاعات چک‌ها</h6>
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <?php if (!empty($purchase["check_{$i}_amount"]) && $purchase["check_{$i}_amount"] > 0): ?>
                                            <div class="check-info mb-3 p-2" style="background-color: #f8f9fa; border-radius: 5px;">
                                                <h6 class="mb-2">چک <?php echo $i; ?></h6>
                                                <div class="info-item">
                                                    <span class="info-label">مبلغ:</span>
                                                    <span class="info-value"><?php echo number_format($purchase["check_{$i}_amount"]); ?> ریال</span>
                                                </div>
                                                <?php if (!empty($purchase["check_{$i}_bank_name"])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">بانک:</span>
                                                    <span class="info-value"><?php echo htmlspecialchars($purchase["check_{$i}_bank_name"]); ?></span>
                                                </div>
                                                <?php endif; ?>
                                                <?php if (!empty($purchase["check_{$i}_branch_code"])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">کد شعبه:</span>
                                                    <span class="info-value"><?php echo htmlspecialchars($purchase["check_{$i}_branch_code"]); ?></span>
                                                </div>
                                                <?php endif; ?>
                                                <?php if (!empty($purchase["check_{$i}_serial_number"])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">شماره سریال:</span>
                                                    <span class="info-value"><?php echo htmlspecialchars($purchase["check_{$i}_serial_number"]); ?></span>
                                                </div>
                                                <?php endif; ?>
                                                <?php if (!empty($purchase["check_{$i}_received_date"])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">تاریخ دریافت:</span>
                                                    <span class="info-value"><?php echo displayDate($purchase["check_{$i}_received_date"]); ?></span>
                                                </div>
                                                <?php endif; ?>
                                                <?php if (!empty($purchase["check_{$i}_due_date"])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">تاریخ سررسید:</span>
                                                    <span class="info-value"><?php echo displayDate($purchase["check_{$i}_due_date"]); ?></span>
                                                </div>
                                                <?php endif; ?>
                                                <?php if (!empty($purchase["check_{$i}_sayadi_id"])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">کد صیادی:</span>
                                                    <span class="info-value"><?php echo htmlspecialchars($purchase["check_{$i}_sayadi_id"]); ?></span>
                                                </div>
                                                <?php endif; ?>
                                                <?php if (!empty($purchase["check_{$i}_account_number"])): ?>
                                                <div class="info-item">
                                                    <span class="info-label">شماره حساب:</span>
                                                    <span class="info-value"><?php echo htmlspecialchars($purchase["check_{$i}_account_number"]); ?></span>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                            <?php endif; ?>
                                        <?php endfor; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>

                                <!-- یادداشت‌ها -->
                                <?php if (!empty($purchase['notes']) || !empty($purchase['credit_notes'])): ?>
                                <div class="mt-3 pt-3" style="border-top: 1px solid #dee2e6;">
                                    <?php if (!empty($purchase['notes'])): ?>
                                    <p class="mb-2"><strong>یادداشت فاکتور:</strong> <?php echo htmlspecialchars($purchase['notes']); ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($purchase['credit_notes'])): ?>
                                    <p class="mb-0"><strong>یادداشت نسیه:</strong> <?php echo htmlspecialchars($purchase['credit_notes']); ?></p>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal ویرایش نام مشتری -->
    <div class="modal fade" id="editNameModal" tabindex="-1" role="dialog" aria-labelledby="editNameModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editNameModalLabel">
                        <i class="fa-solid fa-user-edit"></i> ویرایش نام مشتری
                    </h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info">
                        <i class="fa-solid fa-info-circle"></i>
                        نام جدید برای <strong>همه فاکتورهای</strong> این مشتری در دیتابیس به‌روزرسانی خواهد شد.
                    </div>
                    <form id="editNameForm">
                        <div class="form-group">
                            <label for="newCustomerName">نام جدید مشتری <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="newCustomerName" name="new_name" 
                                   value="<?php echo htmlspecialchars($customerInfo['name']); ?>" required>
                            <small class="form-text text-muted">
                                نام فعلی: <strong><?php echo htmlspecialchars($customerInfo['name']); ?></strong>
                            </small>
                        </div>
                        <input type="hidden" id="customerPhone" value="<?php echo htmlspecialchars($customerInfo['phone']); ?>">
                    </form>
                    <div id="editNameError" class="alert alert-danger d-none"></div>
                    <div id="editNameSuccess" class="alert alert-success d-none"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">
                        <i class="fa-solid fa-times"></i> انصراف
                    </button>
                    <button type="button" class="btn btn-primary" id="saveNameBtn">
                        <i class="fa-solid fa-save"></i> ذخیره تغییرات
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // بهینه‌سازی چاپ
        window.addEventListener('beforeprint', function() {
            document.body.style.background = 'white';
        });
        
        window.addEventListener('afterprint', function() {
            document.body.style.background = '#f8f9fa';
        });

        // ویرایش نام مشتری
        $(document).ready(function() {
            // باز کردن modal
            $('#editNameBtn').on('click', function() {
                $('#editNameModal').modal('show');
                $('#editNameError').addClass('d-none');
                $('#editNameSuccess').addClass('d-none');
            });

            // ذخیره نام جدید
            $('#saveNameBtn').on('click', function() {
                var newName = $('#newCustomerName').val().trim();
                var phone = $('#customerPhone').val();

                if (!newName) {
                    $('#editNameError').text('لطفاً نام مشتری را وارد کنید').removeClass('d-none');
                    return;
                }

                // غیرفعال کردن دکمه ذخیره
                $('#saveNameBtn').prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i> در حال ذخیره...');
                $('#editNameError').addClass('d-none');
                $('#editNameSuccess').addClass('d-none');

                // ارسال درخواست AJAX
                $.ajax({
                    url: 'ajax/update_customer_name.php',
                    method: 'POST',
                    data: {
                        phone: phone,
                        new_name: newName
                    },
                    dataType: 'json',
                    success: function(response) {
                        // بررسی اینکه response واقعاً JSON است
                        if (typeof response === 'string') {
                            try {
                                response = JSON.parse(response);
                            } catch (e) {
                                console.error('JSON Parse Error:', e);
                                console.error('Response:', response);
                                $('#editNameError')
                                    .html('<i class="fa-solid fa-exclamation-circle"></i> خطا در پردازش پاسخ سرور')
                                    .removeClass('d-none');
                                $('#saveNameBtn').prop('disabled', false).html('<i class="fa-solid fa-save"></i> ذخیره تغییرات');
                                return;
                            }
                        }

                        if (response.success) {
                            $('#editNameSuccess')
                                .html('<i class="fa-solid fa-check-circle"></i> ' + response.message)
                                .removeClass('d-none');
                            
                            // به‌روزرسانی نام در صفحه
                            $('#customerNameDisplay').text(newName);
                            
                            // بستن modal بعد از 1.5 ثانیه
                            setTimeout(function() {
                                $('#editNameModal').modal('hide');
                                // رفرش صفحه برای نمایش تغییرات
                                location.reload();
                            }, 1500);
                        } else {
                            $('#editNameError')
                                .html('<i class="fa-solid fa-exclamation-circle"></i> ' + (response.message || 'خطای نامشخص'))
                                .removeClass('d-none');
                            $('#saveNameBtn').prop('disabled', false).html('<i class="fa-solid fa-save"></i> ذخیره تغییرات');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('AJAX Error:', error);
                        console.error('Status:', status);
                        console.error('Response Text:', xhr.responseText);
                        
                        var errorMessage = 'خطا در ارتباط با سرور';
                        
                        // سعی در parse کردن پاسخ به عنوان JSON
                        if (xhr.responseText) {
                            try {
                                var errorResponse = JSON.parse(xhr.responseText);
                                if (errorResponse.message) {
                                    errorMessage = errorResponse.message;
                                }
                            } catch (e) {
                                // اگر JSON نبود، پیام عمومی نمایش بده
                                errorMessage = 'خطا در پردازش درخواست. لطفاً دوباره تلاش کنید.';
                            }
                        }
                        
                        $('#editNameError')
                            .html('<i class="fa-solid fa-exclamation-circle"></i> ' + errorMessage)
                            .removeClass('d-none');
                        $('#saveNameBtn').prop('disabled', false).html('<i class="fa-solid fa-save"></i> ذخیره تغییرات');
                    }
                });
            });

            // اجرای ذخیره با Enter
            $('#newCustomerName').on('keypress', function(e) {
                if (e.which === 13) {
                    e.preventDefault();
                    $('#saveNameBtn').click();
                }
            });
        });
    </script>
</body>
</html>

<?php
/**
 * پنل گزارش مدیر
 * فاز ۵: پنل گزارش مدیر و زیرمجموعه
 */
require_once dirname(dirname(__DIR__)) . '/config.php';
require_once dirname(__DIR__) . '/services/CommissionService.php';

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی منیجر
if (!isLoggedIn() || $_SESSION['role'] !== 'manager') {
    redirect('login.php');
}

$db = Database::getInstance();
$commissionService = new CommissionService();
$managerId = $_SESSION['user_id'];

// دریافت نرخ‌های کمیسیون از جدول تنظیمات
$db->query("
    SELECT setting_key, setting_value 
    FROM commission_settings 
    WHERE setting_key IN ('manager_percentage', 'referrer_percentage')
");
$rates = $db->getAll();
$managerPercentage = 0;
$referrerPercentage = 0;
foreach ($rates as $rate) {
    if ($rate['setting_key'] === 'manager_percentage') {
        $managerPercentage = floatval($rate['setting_value']);
    } elseif ($rate['setting_key'] === 'referrer_percentage') {
        $referrerPercentage = floatval($rate['setting_value']);
    }
}

// محاسبه نرخ‌های کمیسیون (تبدیل درصد به اعشار)
$managerCommissionRate = $managerPercentage / 100;
$referrerCommissionRate = $referrerPercentage / 100;

// دریافت پارامترهای فیلتر
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';
$referrerId = $_GET['referrer_id'] ?? '';
$status = $_GET['status'] ?? '';

// ساخت شرط‌های WHERE برای منیجر فعلی
$whereConditions = ["r.manager_id = :managerId"];
$params = ['managerId' => $managerId];

if (!empty($dateFrom)) {
    $whereConditions[] = "c.created_at >= :dateFrom";
    $params['dateFrom'] = $dateFrom . ' 00:00:00';
}

if (!empty($dateTo)) {
    $whereConditions[] = "c.created_at <= :dateTo";
    $params['dateTo'] = $dateTo . ' 23:59:59';
}

if (!empty($referrerId)) {
    $whereConditions[] = "c.referrer_id = :referrerId";
    $params['referrerId'] = $referrerId;
}

if (!empty($status)) {
    switch ($status) {
        case 'pending':
            $whereConditions[] = "(c.referrer_status = 'pending' OR c.manager_status = 'pending')";
            break;
        case 'paid':
            $whereConditions[] = "(c.referrer_status = 'paid' AND c.manager_status = 'paid')";
            break;
        case 'partial':
            $whereConditions[] = "((c.referrer_status = 'paid' AND c.manager_status = 'pending') OR (c.referrer_status = 'pending' AND c.manager_status = 'paid'))";
            break;
    }
}

$whereClause = 'WHERE ' . implode(' AND ', $whereConditions);

// دریافت آمار کلی منیجر (بر اساس ساختار واقعی دیتابیس)
$db->query("
    SELECT 
        COUNT(DISTINCT r.id) as total_referrers,
        COUNT(c.id) as total_sales,
        SUM(c.total_amount - COALESCE(c.discount_amount, 0)) as total_sales_amount,
        SUM((c.total_amount - COALESCE(c.discount_amount, 0)) * :rate1) as total_manager_commission,
        SUM(CASE WHEN c.payment_credit > 0 THEN (c.total_amount - COALESCE(c.discount_amount, 0)) * :rate2 ELSE 0 END) as pending_manager_commission
    FROM referrers r
    LEFT JOIN customers c ON c.referrer_id = r.id
    WHERE c.referrer_id IS NOT NULL
", [
    'rate1' => $managerCommissionRate,
    'rate2' => $managerCommissionRate
]);

$managerStats = $db->getAll();
$managerStat = !empty($managerStats) ? $managerStats[0] : [];

// دریافت لیست معرف‌های منیجر (بر اساس ساختار واقعی دیتابیس)
$db->query("
    SELECT r.*, 
           COUNT(c.id) as total_sales,
           SUM(c.total_amount - COALESCE(c.discount_amount, 0)) as total_sales_amount,
           SUM((c.total_amount - COALESCE(c.discount_amount, 0)) * :rate1) as total_commission,
           SUM(CASE WHEN c.payment_credit > 0 THEN (c.total_amount - COALESCE(c.discount_amount, 0)) * :rate2 ELSE 0 END) as pending_commission,
           SUM(CASE WHEN c.payment_credit = 0 THEN (c.total_amount - COALESCE(c.discount_amount, 0)) * :rate3 ELSE 0 END) as paid_commission
    FROM referrers r
    LEFT JOIN customers c ON c.referrer_id = r.id
    WHERE c.referrer_id IS NOT NULL
    GROUP BY r.id
    ORDER BY total_commission DESC
", [
    'rate1' => $referrerCommissionRate,
    'rate2' => $referrerCommissionRate,
    'rate3' => $referrerCommissionRate
]);

$referrers = $db->getAll();

// دریافت لیست فروش‌های مرتبط با معرف‌ها (بر اساس ساختار واقعی دیتابیس)
$db->query("
    SELECT c.*, 
           c.invoice_number, 
           DATE_FORMAT(c.created_at, '%Y-%m-%d') as sale_date, 
           (c.total_amount - COALESCE(c.discount_amount, 0)) as total_amount,
           r.name as referrer_name, 
           r.phone as referrer_phone, 
           r.referral_code,
           ((c.total_amount - COALESCE(c.discount_amount, 0)) * :rate1) as referrer_commission,
           ((c.total_amount - COALESCE(c.discount_amount, 0)) * :rate2) as manager_commission,
           CASE 
               WHEN c.payment_credit > 0 THEN 'pending'
               ELSE 'paid'
           END as referrer_status,
           CASE 
               WHEN c.payment_credit > 0 THEN 'pending'
               ELSE 'paid'
           END as manager_status
    FROM customers c
    INNER JOIN referrers r ON c.referrer_id = r.id
    WHERE c.referrer_id IS NOT NULL
    ORDER BY c.created_at DESC
    LIMIT 50
", [
    'rate1' => $referrerCommissionRate,
    'rate2' => $managerCommissionRate
]);

$commissions = $db->getAll();

// دریافت اطلاعات منیجر
$db->query("SELECT * FROM users WHERE id = :managerId", ['managerId' => $managerId]);
$manager = $db->getOne();

$pageTitle = 'پنل مدیر - گزارش زیرمجموعه';
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <style>
        body { font-family: 'Tahoma', sans-serif; }
        .stats-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; }
        .commission-table th { background-color: #f8f9fa; }
        .status-pending { color: #ffc107; }
        .status-paid { color: #28a745; }
        .status-cancelled { color: #dc3545; }
        .filter-section { background-color: #f8f9fa; padding: 20px; border-radius: 10px; margin-bottom: 20px; }
        .referrer-card { border-left: 4px solid #007bff; }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-2 bg-dark text-white p-3" style="min-height: 100vh;">
                <h4 class="text-center mb-4">پنل مدیر</h4>
                <div class="text-center mb-3">
                    <i class="fas fa-user-circle fa-3x"></i>
                    <h5 class="mt-2"><?php echo htmlspecialchars($manager['name'] ?? 'مدیر'); ?></h5>
                    <small class="text-muted"><?php echo htmlspecialchars($manager['phone'] ?? ''); ?></small>
                </div>
                <ul class="nav flex-column">
                    <li class="nav-item mb-2">
                        <a class="nav-link text-white active" href="manager_dashboard.php">
                            <i class="fas fa-tachometer-alt"></i> داشبورد
                        </a>
                    </li>
                    <li class="nav-item mb-2">
                        <a class="nav-link text-white" href="referrers_manager.php">
                            <i class="fas fa-handshake"></i> معرف‌های من
                        </a>
                    </li>
                    <li class="nav-item mb-2">
                        <a class="nav-link text-white" href="commission_manager.php">
                            <i class="fas fa-chart-line"></i> پورسانت‌های من
                        </a>
                    </li>
                    <li class="nav-item mb-2">
                        <a class="nav-link text-white" href="logout.php">
                            <i class="fas fa-sign-out-alt"></i> خروج
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Main Content -->
            <div class="col-md-10 p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1><i class="fas fa-tachometer-alt"></i> <?php echo $pageTitle; ?></h1>
                    <div>
                        <button class="btn btn-success" onclick="exportToExcel()">
                            <i class="fas fa-file-excel"></i> خروجی Excel
                        </button>
                        <button class="btn btn-primary" onclick="printReport()">
                            <i class="fas fa-print"></i> چاپ گزارش
                        </button>
                    </div>
                </div>

                <!-- آمار کلی منیجر -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card stats-card">
                            <div class="card-body text-center">
                                <h3><?php echo number_format($managerStat['total_referrers'] ?? 0); ?></h3>
                                <p class="mb-0">تعداد معرف‌ها</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stats-card">
                            <div class="card-body text-center">
                                <h3><?php echo number_format($managerStat['total_sales'] ?? 0); ?></h3>
                                <p class="mb-0">تعداد فروش‌ها</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stats-card">
                            <div class="card-body text-center">
                                <h3><?php echo number_format($managerStat['total_manager_commission'] ?? 0); ?></h3>
                                <p class="mb-0">کل پورسانت منیجر</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stats-card">
                            <div class="card-body text-center">
                                <h3><?php echo number_format($managerStat['pending_manager_commission'] ?? 0); ?></h3>
                                <p class="mb-0">پورسانت در انتظار</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- فیلترها -->
                <div class="filter-section">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">از تاریخ:</label>
                            <input type="date" class="form-control" name="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">تا تاریخ:</label>
                            <input type="date" class="form-control" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">معرف:</label>
                            <select class="form-select" name="referrer_id">
                                <option value="">همه</option>
                                <?php foreach ($referrers as $referrer): ?>
                                    <option value="<?php echo $referrer['id']; ?>" <?php echo $referrerId == $referrer['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($referrer['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">وضعیت:</label>
                            <select class="form-select" name="status">
                                <option value="">همه</option>
                                <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>در انتظار</option>
                                <option value="paid" <?php echo $status === 'paid' ? 'selected' : ''; ?>>پرداخت شده</option>
                                <option value="partial" <?php echo $status === 'partial' ? 'selected' : ''; ?>>نیمه پرداخت</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> اعمال فیلتر
                            </button>
                        </div>
                    </form>
                </div>

                <!-- معرف‌های منیجر -->
                <div class="row mb-4">
                    <div class="col-12">
                        <h3><i class="fas fa-handshake"></i> معرف‌های زیرمجموعه</h3>
                        <div class="row">
                            <?php foreach ($referrers as $referrer): ?>
                                <div class="col-md-4 mb-3">
                                    <div class="card referrer-card">
                                        <div class="card-body">
                                            <h5 class="card-title"><?php echo htmlspecialchars($referrer['name']); ?></h5>
                                            <p class="card-text">
                                                <small class="text-muted"><?php echo htmlspecialchars($referrer['phone']); ?></small><br>
                                                <small class="text-muted">کد معرف: <?php echo htmlspecialchars($referrer['referral_code']); ?></small>
                                            </p>
                                            <div class="row text-center">
                                                <div class="col-4">
                                                    <h6><?php echo number_format($referrer['total_sales']); ?></h6>
                                                    <small>فروش</small>
                                                </div>
                                                <div class="col-4">
                                                    <h6><?php echo number_format($referrer['total_commission']); ?></h6>
                                                    <small>کل پورسانت</small>
                                                </div>
                                                <div class="col-4">
                                                    <h6><?php echo number_format($referrer['pending_commission']); ?></h6>
                                                    <small>در انتظار</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- جدول پورسانت‌ها -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">لیست پورسانت‌های زیرمجموعه</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped commission-table">
                                <thead>
                                    <tr>
                                        <th>شناسه</th>
                                        <th>شماره فاکتور</th>
                                        <th>تاریخ فروش</th>
                                        <th>معرف</th>
                                        <th>مبلغ فروش</th>
                                        <th>پورسانت معرف</th>
                                        <th>پورسانت منیجر</th>
                                        <th>وضعیت معرف</th>
                                        <th>وضعیت منیجر</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($commissions)): ?>
                                        <?php foreach ($commissions as $commission): ?>
                                            <tr>
                                                <td><?php echo $commission['id']; ?></td>
                                                <td><?php echo htmlspecialchars($commission['invoice_number']); ?></td>
                                                <td><?php echo $commission['sale_date']; ?></td>
                                                <td>
                                                    <?php echo htmlspecialchars($commission['referrer_name']); ?><br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($commission['referrer_phone']); ?></small>
                                                </td>
                                                <td><?php echo number_format($commission['total_amount']); ?> ریال</td>
                                                <td><?php echo number_format($commission['referrer_commission']); ?> ریال</td>
                                                <td><?php echo number_format($commission['manager_commission']); ?> ریال</td>
                                                <td>
                                                    <span class="status-<?php echo $commission['referrer_status']; ?>">
                                                        <?php 
                                                        $statusText = [
                                                            'pending' => 'در انتظار',
                                                            'paid' => 'پرداخت شده',
                                                            'cancelled' => 'لغو شده'
                                                        ];
                                                        echo $statusText[$commission['referrer_status']] ?? $commission['referrer_status'];
                                                        ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="status-<?php echo $commission['manager_status']; ?>">
                                                        <?php echo $statusText[$commission['manager_status']] ?? $commission['manager_status']; ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="9" class="text-center text-muted">هیچ پورسانتی یافت نشد</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function exportToExcel() {
            // پیاده‌سازی خروجی Excel
            alert('خروجی Excel در حال توسعه...');
        }

        function printReport() {
            window.print();
        }
    </script>
</body>
</html>

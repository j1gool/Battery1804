<?php
/**
 * صفحه گزارش‌گیری پورسانت‌ها - ادمین
 * فاز ۳: گزارش‌گیری و Viewهای دیتابیس
 */
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/Manager/services/CommissionService.php';

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی ادمین
if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    redirect('login.php');
}

$db = Database::getInstance();
$commissionService = new CommissionService();

// دریافت پارامترهای فیلتر
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';
$status = $_GET['status'] ?? '';
$managerId = $_GET['manager_id'] ?? '';
$referrerId = $_GET['referrer_id'] ?? '';

// ساخت شرط‌های WHERE
$whereConditions = [];
$params = [];

if (!empty($dateFrom)) {
    $whereConditions[] = "c.created_at >= :dateFrom";
    $params['dateFrom'] = $dateFrom . ' 00:00:00';
}

if (!empty($dateTo)) {
    $whereConditions[] = "c.created_at <= :dateTo";
    $params['dateTo'] = $dateTo . ' 23:59:59';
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

if (!empty($managerId)) {
    $whereConditions[] = "c.manager_id = :managerId";
    $params['managerId'] = $managerId;
}

if (!empty($referrerId)) {
    $whereConditions[] = "c.referrer_id = :referrerId";
    $params['referrerId'] = $referrerId;
}

$whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// دریافت آمار کلی از جدول customers واقعی
$db->query("
    SELECT 
        COUNT(*) as total_commissions,
        SUM(CASE WHEN referrer_id IS NOT NULL THEN (total_amount - COALESCE(discount_amount, 0)) * 0.05 ELSE 0 END) as total_referrer_commission,
        SUM(CASE WHEN referrer_id IS NOT NULL THEN (total_amount - COALESCE(discount_amount, 0)) * 0.03 ELSE 0 END) as total_manager_commission,
        SUM(CASE WHEN referrer_id IS NOT NULL AND referrer_status = 'pending' THEN (total_amount - COALESCE(discount_amount, 0)) * 0.05 ELSE 0 END) as pending_referrer_commission,
        SUM(CASE WHEN referrer_id IS NOT NULL AND manager_status = 'pending' THEN (total_amount - COALESCE(discount_amount, 0)) * 0.03 ELSE 0 END) as pending_manager_commission
    FROM customers
    WHERE referrer_id IS NOT NULL
");
$stats = $db->getOne();

// دریافت لیست پورسانت‌ها از جدول customers واقعی
$db->query("
    SELECT 
        c.id,
        c.id as invoice_number,
        c.created_at as sale_date,
        (c.total_amount - COALESCE(c.discount_amount, 0)) as sale_amount,
        (c.total_amount - COALESCE(c.discount_amount, 0)) * 0.05 as referrer_commission,
        (c.total_amount - COALESCE(c.discount_amount, 0)) * 0.03 as manager_commission,
        COALESCE(c.referrer_status, 'pending') as referrer_status,
        COALESCE(c.manager_status, 'pending') as manager_status,
        r.name as referrer_name, 
        r.phone as referrer_phone, 
        r.referral_code,
        u.name as manager_name, 
        u.phone as manager_phone
    FROM customers c
    LEFT JOIN referrers r ON r.id = c.referrer_id
    LEFT JOIN users u ON u.id = r.manager_id
    WHERE c.referrer_id IS NOT NULL
    {$whereClause}
    ORDER BY c.created_at DESC
    LIMIT 100
", $params);

$commissions = $db->getAll();

// دریافت لیست منیجرها برای فیلتر
$db->query("SELECT id, name FROM users WHERE role IN ('manager', 'operator') ORDER BY name");
$managers = $db->getAll();

// دریافت لیست معرف‌ها برای فیلتر
$db->query("SELECT id, name, phone FROM referrers ORDER BY name");
$referrers = $db->getAll();

$pageTitle = 'گزارش‌گیری پورسانت‌ها';
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    <!-- CSS -->
    <link href="/css/style.css" rel="stylesheet">
    <link href="/css/sidebar-styles.css" rel="stylesheet">
    <link href="/css/space-optimization.css" rel="stylesheet">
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
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-2 bg-dark text-white p-3" style="min-height: 100vh;">
                <h4 class="text-center mb-4">پنل ادمین</h4>
                <ul class="nav flex-column">
                    <li class="nav-item mb-2">
                        <a class="nav-link text-white" href="dashboard.php">
                            <i class="fas fa-tachometer-alt"></i> داشبورد
                        </a>
                    </li>
                    <li class="nav-item mb-2">
                        <a class="nav-link text-white" href="customers.php">
                            <i class="fas fa-users"></i> مشتریان
                        </a>
                    </li>
                    <li class="nav-item mb-2">
                        <a class="nav-link text-white" href="referrers.php">
                            <i class="fas fa-handshake"></i> معرف‌ها
                        </a>
                    </li>
                    <li class="nav-item mb-2">
                        <a class="nav-link text-white active" href="commission_reports.php">
                            <i class="fas fa-chart-line"></i> گزارش پورسانت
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
                    <h1><i class="fas fa-chart-line"></i> <?php echo $pageTitle; ?></h1>
                    <div>
                        <button class="btn btn-success" onclick="exportToExcel()">
                            <i class="fas fa-file-excel"></i> خروجی Excel
                        </button>
                        <button class="btn btn-primary" onclick="printReport()">
                            <i class="fas fa-print"></i> چاپ گزارش
                        </button>
                    </div>
                </div>

                <!-- آمار کلی -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card stats-card">
                            <div class="card-body text-center">
                                <h3><?php echo number_format($stats['total_commissions'] ?? 0); ?></h3>
                                <p class="mb-0">کل پورسانت‌ها</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stats-card">
                            <div class="card-body text-center">
                                <h3><?php echo number_format($stats['total_referrer_commission'] ?? 0); ?></h3>
                                <p class="mb-0">کل پورسانت معرف‌ها</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stats-card">
                            <div class="card-body text-center">
                                <h3><?php echo number_format($stats['total_manager_commission'] ?? 0); ?></h3>
                                <p class="mb-0">کل پورسانت منیجرها</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stats-card">
                            <div class="card-body text-center">
                                <h3><?php echo number_format(($stats['pending_referrer_commission'] ?? 0) + ($stats['pending_manager_commission'] ?? 0)); ?></h3>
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
                            <label class="form-label">وضعیت:</label>
                            <select class="form-select" name="status">
                                <option value="">همه</option>
                                <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>در انتظار</option>
                                <option value="paid" <?php echo $status === 'paid' ? 'selected' : ''; ?>>پرداخت شده</option>
                                <option value="partial" <?php echo $status === 'partial' ? 'selected' : ''; ?>>نیمه پرداخت</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">منیجر:</label>
                            <select class="form-select" name="manager_id">
                                <option value="">همه</option>
                                <?php foreach ($managers as $manager): ?>
                                    <option value="<?php echo $manager['id']; ?>" <?php echo $managerId == $manager['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($manager['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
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
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> اعمال فیلتر
                            </button>
                            <a href="commission_reports.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> پاک کردن فیلتر
                            </a>
                        </div>
                    </form>
                </div>

                <!-- جدول پورسانت‌ها -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">لیست پورسانت‌ها</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped commission-table" id="commissionsTable">
                                <thead>
                                    <tr>
                                        <th>شناسه</th>
                                        <th>شماره فاکتور</th>
                                        <th>تاریخ فروش</th>
                                        <th>معرف</th>
                                        <th>منیجر</th>
                                        <th>مبلغ فروش</th>
                                        <th>پورسانت معرف</th>
                                        <th>پورسانت منیجر</th>
                                        <th>وضعیت معرف</th>
                                        <th>وضعیت منیجر</th>
                                        <th>عملیات</th>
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
                                                <td><?php echo htmlspecialchars($commission['manager_name']); ?></td>
                                                <td><?php echo number_format($commission['sale_amount']); ?> تومان</td>
                                                <td><?php echo number_format($commission['referrer_commission']); ?> تومان</td>
                                                <td><?php echo number_format($commission['manager_commission']); ?> تومان</td>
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
                                                        <?php 
                                                        echo $statusText[$commission['manager_status']] ?? $commission['manager_status'];
                                                        ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="btn-group" role="group">
                                                        <?php if ($commission['referrer_status'] === 'pending'): ?>
                                                            <button class="btn btn-sm btn-success" onclick="payCommission(<?php echo $commission['id']; ?>, 'referrer', <?php echo $commission['referrer_commission']; ?>)">
                                                                <i class="fas fa-money-bill"></i> پرداخت معرف
                                                            </button>
                                                        <?php endif; ?>
                                                        <?php if ($commission['manager_status'] === 'pending'): ?>
                                                            <button class="btn btn-sm btn-primary" onclick="payCommission(<?php echo $commission['id']; ?>, 'manager', <?php echo $commission['manager_commission']; ?>)">
                                                                <i class="fas fa-money-bill"></i> پرداخت منیجر
                                                            </button>
                                                        <?php endif; ?>
                                                        <button class="btn btn-sm btn-info" onclick="viewCommissionDetails(<?php echo $commission['id']; ?>)">
                                                            <i class="fas fa-eye"></i> جزئیات
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="11" class="text-center text-muted">هیچ پورسانتی یافت نشد</td>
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

    <!-- Modal پرداخت پورسانت -->
    <div class="modal fade" id="payCommissionModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">پرداخت پورسانت</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="payCommissionForm">
                        <input type="hidden" id="commissionId" name="commission_id">
                        <input type="hidden" id="paidTo" name="paid_to">
                        <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                        
                        <div class="mb-3">
                            <label class="form-label">مبلغ پرداخت:</label>
                            <input type="number" class="form-control" id="amount" name="amount" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">یادداشت:</label>
                            <textarea class="form-control" name="note" rows="3" placeholder="یادداشت اختیاری..."></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                    <button type="button" class="btn btn-success" onclick="submitPayment()">تأیید پرداخت</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function payCommission(commissionId, paidTo, amount) {
            document.getElementById('commissionId').value = commissionId;
            document.getElementById('paidTo').value = paidTo;
            document.getElementById('amount').value = amount;
            
            const modal = new bootstrap.Modal(document.getElementById('payCommissionModal'));
            modal.show();
        }

        function submitPayment() {
            const form = document.getElementById('payCommissionForm');
            const formData = new FormData(form);
            
            fetch('ajax/pay_commission.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('پرداخت با موفقیت انجام شد');
                    location.reload();
                } else {
                    alert('خطا: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('خطا در پردازش درخواست');
            });
        }

        function viewCommissionDetails(commissionId) {
            // پیاده‌سازی نمایش جزئیات پورسانت
            alert('جزئیات پورسانت ' + commissionId);
        }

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

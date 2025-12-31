<?php
/**
 * پنل محاسبه سود منیجر
 * نمایش آمار فروش و کمیسیون منیجر
 */
require_once dirname(dirname(__DIR__)) . '/config.php';

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی منیجر
if (!isLoggedIn() || $_SESSION['role'] !== 'manager') {
    redirect('../../login.php');
}

$db = Database::getInstance();
$managerId = $_SESSION['user_id'];

// دریافت نرخ کمیسیون منیجر از جدول تنظیمات
$db->query("
    SELECT setting_value 
    FROM commission_settings 
    WHERE setting_key = 'manager_percentage' 
    LIMIT 1
");
$managerRate = $db->getOne();
$managerPercentage = !empty($managerRate) ? floatval($managerRate['setting_value']) : 0;

// محاسبه نرخ کمیسیون (تبدیل درصد به اعشار)
$commissionRate = $managerPercentage / 100;

// دریافت آمار کلی منیجر فعلی
$db->query("
    SELECT 
        COUNT(DISTINCT r.id) as total_referrers,
        COUNT(c.id) as total_sales,
        SUM(c.total_amount - COALESCE(c.discount_amount, 0)) as total_sales_amount,
        SUM((c.total_amount - COALESCE(c.discount_amount, 0)) * :rate1) as total_commission,
        SUM(CASE WHEN c.payment_credit > 0 THEN (c.total_amount - COALESCE(c.discount_amount, 0)) * :rate2 ELSE 0 END) as pending_commission,
        SUM(CASE WHEN c.payment_credit = 0 THEN (c.total_amount - COALESCE(c.discount_amount, 0)) * :rate3 ELSE 0 END) as settled_commission
    FROM referrers r
    LEFT JOIN customers c ON c.referrer_id = r.id
    WHERE r.manager_id = :managerId
", [
    'managerId' => $managerId,
    'rate1' => $commissionRate,
    'rate2' => $commissionRate,
    'rate3' => $commissionRate
]);

$stats = $db->getOne();

// دریافت آمار ماهانه (6 ماه اخیر) منیجر فعلی
$db->query("
    SELECT 
        DATE_FORMAT(c.created_at, '%Y-%m') as month,
        COUNT(c.id) as sales_count,
        SUM(c.total_amount - COALESCE(c.discount_amount, 0)) as sales_amount,
        SUM((c.total_amount - COALESCE(c.discount_amount, 0)) * :rate) as commission
    FROM customers c
    INNER JOIN referrers r ON c.referrer_id = r.id
    WHERE r.manager_id = :managerId 
    AND c.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(c.created_at, '%Y-%m')
    ORDER BY month DESC
", [
    'managerId' => $managerId,
    'rate' => $commissionRate
]);

$monthlyStats = $db->getAll();

// دریافت جزئیات فروش‌های اخیر منیجر فعلی
$db->query("
    SELECT 
        c.id,
        c.name as customer_name,
        c.phone as customer_phone,
        (c.total_amount - COALESCE(c.discount_amount, 0)) as total_amount,
        c.payment_credit,
        c.created_at,
        r.name as referrer_name,
        ((c.total_amount - COALESCE(c.discount_amount, 0)) * :rate) as commission
    FROM customers c
    INNER JOIN referrers r ON c.referrer_id = r.id
    WHERE r.manager_id = :managerId
    ORDER BY c.created_at DESC
    LIMIT 20
", [
    'managerId' => $managerId,
    'rate' => $commissionRate
]);

$recentSales = $db->getAll();

$pageTitle = 'محاسبه سود منیجر';
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> | <?php echo SITE_NAME; ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../css/style.css" rel="stylesheet">
    <!-- Mobile Menu CSS -->
    <link href="../assets/css/mobile_menu.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Hide old menu toggle button and sidebar in mobile */
        @media (max-width: 768px) {
            .menu-toggle {
                display: none !important;
            }
            .sidebar {
                display: none !important;
            }
            .dashboard-layout .sidebar {
                display: none !important;
            }
        }
        .commission-header {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            text-align: center;
        }
        .commission-header h1 {
            margin: 0 0 10px 0;
            font-size: 2.5rem;
            font-weight: bold;
        }
        .commission-header p {
            margin: 0;
            opacity: 0.9;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border-top: 4px solid #007bff;
        }
        .stat-card.commission {
            border-top-color: #28a745;
            background: linear-gradient(135deg, #f8fff9 0%, #e8f5e8 100%);
        }
        .stat-card.sales {
            border-top-color: #17a2b8;
        }
        .stat-card.pending {
            border-top-color: #ffc107;
        }
        .stat-card.settled {
            border-top-color: #28a745;
        }
        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: #333;
            margin-bottom: 10px;
        }
        .stat-label {
            font-size: 1.1rem;
            color: #666;
            margin-bottom: 5px;
        }
        .stat-icon {
            font-size: 2rem;
            margin-bottom: 15px;
            opacity: 0.7;
        }
        .chart-container {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .chart-title {
            font-size: 1.3rem;
            font-weight: bold;
            margin-bottom: 20px;
            color: #333;
            text-align: center;
        }
        .sales-table {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        .table th,
        .table td {
            padding: 12px;
            text-align: right;
            border-bottom: 1px solid #eee;
        }
        .table th {
            background: #f8f9fa;
            font-weight: bold;
            color: #333;
        }
        .table tr:hover {
            background: #f8f9fa;
        }
        .status-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: bold;
        }
        .status-settled {
            background: #d4edda;
            color: #155724;
        }
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        .commission-rate {
            background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            margin-bottom: 30px;
            display:none;
        }
        .commission-rate h3 {
            margin: 0 0 10px 0;
            font-size: 1.5rem;
        }
        .commission-rate .rate {
            font-size: 3rem;
            font-weight: bold;
            margin: 10px 0;
        }
    </style>
</head>
<body>
    <!-- Include Mobile Menu -->
    <?php include realpath(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'mobile_menu.php'; ?>

    <div class="dashboard-layout">
        <!-- سایدبار -->
        <?php 
        // استفاده از سایدبار اصلی با مسیر مطلق از ریشه
        require_once(dirname(__DIR__) . '/includes/sidebar.php');
        renderSidebar('commission');
        ?>

        <main class="main-content">
            <div class="commission-header">
                <h1><i class="fa-solid fa-calculator"></i> پنل محاسبه سود</h1>
                <p>آمار فروش و کمیسیون شما - <?php echo htmlspecialchars($_SESSION['name']); ?></p>
            </div>

            <!-- نرخ کمیسیون -->
            <div class="commission-rate">
                <h3><i class="fa-solid fa-percent"></i> نرخ کمیسیون شما</h3>
                <div class="rate"><?php echo number_format($managerPercentage, 2); ?>%</div>
                <p>از هر فروش معرف‌های شما</p>
            </div>

            <!-- آمار کلی -->
            <div class="stats-grid">
                <div class="stat-card commission">
                    <i class="fa-solid fa-money-bill-wave stat-icon"></i>
                    <div class="stat-number"><?php echo number_format($stats['total_commission'] ?? 0); ?></div>
                    <div class="stat-label">کل کمیسیون (ریال)</div>
                </div>
                <div class="stat-card settled">
                    <i class="fa-solid fa-check-circle stat-icon"></i>
                    <div class="stat-number"><?php echo number_format($stats['settled_commission'] ?? 0); ?></div>
                    <div class="stat-label">کمیسیون تسویه شده</div>
                </div>
                <div class="stat-card pending">
                    <i class="fa-solid fa-clock stat-icon"></i>
                    <div class="stat-number"><?php echo number_format($stats['pending_commission'] ?? 0); ?></div>
                    <div class="stat-label">کمیسیون در انتظار</div>
                </div>
                <div class="stat-card sales">
                    <i class="fa-solid fa-chart-line stat-icon"></i>
                    <div class="stat-number"><?php echo number_format($stats['total_sales'] ?? 0); ?></div>
                    <div class="stat-label">تعداد فروش</div>
                </div>
            </div>

            <!-- نمودار ماهانه -->
            <div class="chart-container">
                <h2 class="chart-title"><i class="fa-solid fa-chart-column"></i> آمار ماهانه (6 ماه اخیر)</h2>
                <canvas id="monthlyChart" width="400" height="200"></canvas>
            </div>

            <!-- جدول فروش‌های اخیر -->
            <div class="sales-table">
                <h2><i class="fa-solid fa-list"></i> فروش‌های اخیر</h2>
                <?php if (empty($recentSales)): ?>
                    <div class="text-center py-4">
                        <i class="fa-solid fa-cart-shopping fa-2x text-muted mb-3"></i>
                        <p class="text-muted">هنوز هیچ فروشی ثبت نشده است</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>مشتری</th>
                                    <th>شماره تماس</th>
                                    <th>معرف</th>
                                    <th>مبلغ فروش</th>
                                    <th>کمیسیون</th>
                                    <th>وضعیت</th>
                                    <th>تاریخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentSales as $sale): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($sale['customer_name']); ?></td>
                                        <td><?php echo htmlspecialchars($sale['customer_phone']); ?></td>
                                        <td><?php echo htmlspecialchars($sale['referrer_name']); ?></td>
                                        <td><?php echo number_format($sale['total_amount'] ?? 0); ?> ریال</td>
                                        <td><?php echo number_format($sale['commission'] ?? 0); ?> ریال</td>
                                        <td>
                                            <?php if ($sale['payment_credit'] > 0): ?>
                                                <span class="status-badge status-pending">در انتظار</span>
                                            <?php else: ?>
                                                <span class="status-badge status-settled">تسویه شده</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo JalaliDate::toJalali($sale['created_at'], 'Y/m/d'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script>
        // نمودار ماهانه
        const monthlyData = <?php echo json_encode($monthlyStats); ?>;
        
        // بررسی وجود داده
        if (monthlyData && monthlyData.length > 0) {
            const ctx = document.getElementById('monthlyChart').getContext('2d');
            const chart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: monthlyData.map(item => {
                        const [year, month] = item.month.split('-');
                        return `${year}/${month}`;
                    }).reverse(),
                    datasets: [{
                        label: 'کمیسیون (ریال)',
                        data: monthlyData.map(item => parseFloat(item.commission) || 0).reverse(),
                        borderColor: '#28a745',
                        backgroundColor: 'rgba(40, 167, 69, 0.1)',
                        tension: 0.4,
                        fill: true
                    }, {
                        label: 'فروش (ریال)',
                        data: monthlyData.map(item => parseFloat(item.sales_amount) || 0).reverse(),
                        borderColor: '#007bff',
                        backgroundColor: 'rgba(0, 123, 255, 0.1)',
                        tension: 0.4,
                        fill: true,
                        yAxisID: 'y1'
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'top',
                        },
                        title: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            title: {
                                display: true,
                                text: 'کمیسیون (ریال)'
                            }
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'left',
                            title: {
                                display: true,
                                text: 'فروش (ریال)'
                            },
                            grid: {
                                drawOnChartArea: false,
                            },
                        }
                    }
                }
            });
        } else {
            // نمایش پیام عدم وجود داده
            document.getElementById('monthlyChart').style.display = 'none';
            const chartContainer = document.querySelector('.chart-container');
            const noDataMessage = document.createElement('div');
            noDataMessage.className = 'text-center py-4';
            noDataMessage.innerHTML = '<i class="fa-solid fa-chart-column fa-2x text-muted mb-3"></i><p class="text-muted">داده‌ای برای نمایش نمودار وجود ندارد</p>';
            chartContainer.appendChild(noDataMessage);
        }
    </script>
    
    <!-- Mobile Menu JS -->
    <script src="../assets/js/mobile_menu.js"></script>
</body>
</html>

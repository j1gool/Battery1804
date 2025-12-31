<?php
/**
 * صفحه گزارش‌گیری و آمار - نسخه جدید
 */
require_once(dirname(__DIR__) . '/config.php');
require_once(__DIR__ . '/includes/sidebar.php');

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی ادمین
if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    redirect('../login.php');
}

$pageTitle = 'گزارش‌گیری و آمار';

// لیست منیجرها برای فیلتر معرف‌ها
$managerOptions = [];
try {
    $db = Database::getInstance();
    $db->query("SELECT id, name FROM users WHERE role IN ('admin','manager') ORDER BY name ASC");
    $managerOptions = $db->getAll();
} catch (Exception $e) {
    $managerOptions = [];
}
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
    <link rel="stylesheet" href="/assets/fontawesome/css/all.min.css">
    
    <!-- CSS -->
    <link href="/css/style.css" rel="stylesheet">
    <link href="/css/sidebar-styles.css" rel="stylesheet">
    <link href="/css/space-optimization.css" rel="stylesheet">
    <link href="/css/modal.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <script>window.csrf_token = '<?php echo Utils::generateCSRFToken(); ?>';</script>
    
    <style>
        :root {
            --primary-color: #094251;
            --accent-color: #FFD166;
            --bg-color: #F9FAFB;
            --text-dark: #333;
            --text-light: #666;
        }

        * {
            font-family: 'Vazirmatn', sans-serif;
        }

        body {
            background-color: var(--bg-color);
            color: var(--text-dark);
        }

        .reports-container {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(9, 66, 81, 0.1);
            overflow: hidden;
        }

        .reports-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, #0a4a5a 100%);
            color: var(--accent-color);
            padding: 2rem;
            text-align: center;
        }

        .reports-header h1 {
            font-size: 2rem;
            font-weight: 700;
            margin: 0;
        }

        .reports-header p {
            margin: 0.5rem 0 0 0;
            opacity: 0.9;
        }

        .nav-tabs {
            border-bottom: 2px solid #E3E7EB;
            background: #fff;
        }

        .nav-tabs .nav-link {
            color: var(--text-light);
            font-weight: 600;
            border: none;
            padding: 1rem 1.5rem;
            transition: all 0.3s ease;
        }

        .nav-tabs .nav-link:hover {
            color: var(--primary-color);
            background: rgba(9, 66, 81, 0.05);
        }

        .nav-tabs .nav-link.active {
            color: var(--primary-color);
            background: var(--accent-color);
            border: none;
        }

        .tab-content {
            padding: 2rem;
        }

        .stat-card {
            background: linear-gradient(135deg, var(--primary-color) 0%, #0a4a5a 100%);
            color: var(--accent-color);
            border-radius: 12px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 6px 20px rgba(9, 66, 81, 0.25);
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
        }

        .stat-card .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .stat-card .stat-label {
            font-size: 1rem;
            opacity: 0.9;
        }

        .table-modern {
            background: #fff;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }

        .table-modern thead {
            background: var(--primary-color);
            color: var(--accent-color);
        }

        .table-modern thead th {
            border: none;
            padding: 1rem;
            font-weight: 600;
        }

        .table-modern tbody tr {
            transition: background 0.3s ease;
        }

        .table-modern tbody tr:hover {
            background: rgba(9, 66, 81, 0.05);
        }

        .table-modern tbody td {
            padding: 1rem;
            border-top: 1px solid #f0f0f0;
            vertical-align: middle;
        }

        .trophy-icon {
            color: var(--accent-color);
            font-size: 1.2rem;
        }

        .trophy-icon.gold {
            color: #FFD700;
        }

        .trophy-icon.silver {
            color: #C0C0C0;
        }

        .trophy-icon.bronze {
            color: #CD7F32;
        }

        .loading-spinner {
            text-align: center;
            padding: 2rem;
            color: var(--text-light);
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--text-light);
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: var(--text-light);
        }

        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .filter-item {
            display: flex;
            flex-direction: column;
            font-size: 0.9rem;
            color: var(--text-light);
            min-width: 180px;
        }

        .filter-item label {
            margin-bottom: 0.35rem;
            font-weight: 600;
        }

        .filter-item select,
        .filter-item input {
            border: 1px solid #d8dde3;
            border-radius: 8px;
            padding: 0.45rem 0.75rem;
            font-size: 0.95rem;
        }

        .chart-container {
            background: #fff;
            border-radius: 8px;
            padding: 1.5rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            margin-top: 1rem;
        }

        /* Chart styling with Persian font */
        canvas, .chartjs-tooltip {
            font-family: 'Vazirmatn', sans-serif !important;
        }

        @media (max-width: 768px) {
            .reports-header {
                padding: 1.5rem;
            }
            
            .reports-header h1 {
                font-size: 1.5rem;
            }
            
            .tab-content {
                padding: 1rem;
            }
            
            .stat-card {
                margin-bottom: 1rem;
            }
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- Sidebar -->
        <?php renderSidebar('reports'); ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <div class="content-wrapper">
                <div class="page-header">
                    <h1><i class="fa-solid fa-chart-line"></i> گزارش‌گیری و آمار</h1>
                    <p class="text-muted">نمایش جامع آمار فروش، گردش مالی و رتبه‌بندی معرف‌ها</p>
                </div>
                
                <div class="reports-container">

            <!-- Navigation Tabs -->
            <ul class="nav nav-tabs" id="reportsTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="tabRecent" data-bs-toggle="tab" data-bs-target="#recentPurchases" type="button" role="tab">
                        <i class="fa-solid fa-cart-shopping"></i> خریدهای اخیر
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tabFinancial" data-bs-toggle="tab" data-bs-target="#financialOverview" type="button" role="tab">
                        <i class="fa-solid fa-chart-column"></i> گردش مالی
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tabRanking" data-bs-toggle="tab" data-bs-target="#referrerRanking" type="button" role="tab">
                        <i class="fa-solid fa-trophy"></i> رتبه‌بندی معرف‌ها
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tabManagerRanking" data-bs-toggle="tab" data-bs-target="#managerRanking" type="button" role="tab">
                        <i class="fa-solid fa-user-tie"></i> رتبه‌بندی منیجرها
                    </button>
                </li>
            </ul>

            <!-- Tab Content -->
            <div class="tab-content" id="reportsTabContent">
                <!-- Recent Purchases Tab -->
                <div class="tab-pane fade show active" id="recentPurchases" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h3><i class="fa-solid fa-cart-shopping"></i> آخرین خریدها</h3>
                        <button class="btn btn-outline-primary" onclick="loadLatestInvoices()">
                            <i class="fa-solid fa-arrow-rotate-right"></i> بروزرسانی
                        </button>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table table-modern" id="latestPurchasesTable">
                            <thead>
                                <tr>
                                    <th>شماره فاکتور</th>
                                    <th>نام مشتری</th>
                                    <th>شماره تماس</th>
                                    <th>معرف</th>
                                    <th>کد معرف</th>
                                    <th>مبلغ</th>
                                    <th>تاریخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td colspan="7" class="loading-spinner">
                                        <i class="fa-solid fa-spinner fa-spin"></i> در حال بارگذاری...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Financial Overview Tab -->
                <div class="tab-pane fade" id="financialOverview" role="tabpanel">
                    <h3><i class="fa-solid fa-chart-column"></i> گردش مالی</h3>
                    
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <div class="stat-card">
                                <div class="stat-number" id="totalSales">0</div>
                                <div class="stat-label">کل فروش</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stat-card">
                                <div class="stat-number" id="avgDaily">0</div>
                                <div class="stat-label">میانگین روزانه</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stat-card">
                                <div class="stat-number" id="totalInvoices">0</div>
                                <div class="stat-label">تعداد فاکتورها</div>
                            </div>
                        </div>
                    </div>

                    <div class="chart-container">
                        <h5><i class="fa-solid fa-chart-line"></i> نمودار فروش (آخرین 7 روز)</h5>
                        <div style="height: 300px; position: relative;">
                            <canvas id="salesChart"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Referrer Ranking Tab -->
                <div class="tab-pane fade" id="referrerRanking" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h3><i class="fa-solid fa-trophy"></i> رتبه‌بندی معرف‌ها</h3>
                        <button class="btn btn-outline-primary" onclick="loadRefRanking()">
                            <i class="fa-solid fa-arrow-rotate-right"></i> بروزرسانی
                        </button>
                    </div>
                    
                    <div class="filter-bar">
                        <div class="filter-item">
                            <label for="refRankingPeriod">بازه زمانی</label>
                            <select id="refRankingPeriod">
                                <option value="30d">۳۰ روز اخیر</option>
                                <option value="90d">۹۰ روز اخیر</option>
                                <option value="365d">سال جاری</option>
                                <option value="all" selected>کل زمان</option>
                            </select>
                        </div>
                        <div class="filter-item">
                            <label for="refRankingManager">منیجر مسئول</label>
                            <select id="refRankingManager">
                                <option value="">همه منیجرها</option>
                                <?php foreach ($managerOptions as $manager): ?>
                                    <option value="<?php echo $manager['id']; ?>">
                                        <?php echo htmlspecialchars($manager['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table table-modern" id="rankingTable">
                            <thead>
                                <tr>
                                    <th>رتبه</th>
                                    <th>نام معرف</th>
                                    <th>شماره تماس</th>
                                    <th>تعداد فروش</th>
                                    <th>مبلغ کل</th>
                                    <th>کمیسیون</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td colspan="6" class="loading-spinner">
                                        <i class="fa-solid fa-spinner fa-spin"></i> در حال بارگذاری...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Manager Ranking Tab -->
                <div class="tab-pane fade" id="managerRanking" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h3><i class="fa-solid fa-user-tie"></i> رتبه‌بندی منیجرها</h3>
                        <button class="btn btn-outline-primary" onclick="loadManagerRanking()">
                            <i class="fa-solid fa-arrow-rotate-right"></i> بروزرسانی
                        </button>
                    </div>
                    
                    <div class="filter-bar">
                        <div class="filter-item">
                            <label for="managerRankingPeriod">بازه زمانی</label>
                            <select id="managerRankingPeriod">
                                <option value="30d">۳۰ روز اخیر</option>
                                <option value="90d">۹۰ روز اخیر</option>
                                <option value="365d">سال جاری</option>
                                <option value="all" selected>کل زمان</option>
                            </select>
                        </div>
                        <div class="filter-item">
                            <label for="managerRoleFilter">نقش کاربر</label>
                            <select id="managerRoleFilter">
                                <option value="">همه نقش‌ها</option>
                                <option value="manager">منیجر</option>
                                <option value="operator">اپراتور</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table table-modern" id="managerRankingTable">
                            <thead>
                                <tr>
                                    <th>رتبه</th>
                                    <th>نام منیجر</th>
                                    <th>تعداد فاکتور</th>
                                    <th>مجموع فروش</th>
                                    <th>کمیسیون</th>
                                    <th>تعداد معرف</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td colspan="6" class="loading-spinner">
                                        <i class="fa-solid fa-spinner fa-spin"></i> در حال بارگذاری...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <script>
        let salesChart = null;

        $(document).ready(function() {
            // بارگذاری اولیه
            loadLatestInvoices();
            
            // Event handlers برای تب‌ها
            $('#tabFinancial').on('click', function() {
                if ($('#totalSales').text() === '0') {
                    loadFinancialOverview();
                }
            });
            
            $('#tabRanking').on('click', function() {
                if ($('#rankingTable tbody tr').length === 1) {
                    loadRefRanking();
                }
            });
            
            $('#tabManagerRanking').on('click', function() {
                if ($('#managerRankingTable tbody tr').length === 1) {
                    loadManagerRanking();
                }
            });

            $('#refRankingPeriod, #refRankingManager').on('change', function() {
                loadRefRanking();
            });

            $('#managerRankingPeriod, #managerRoleFilter').on('change', function() {
                loadManagerRanking();
            });
        });

        function loadLatestInvoices() {
            $.get('ajax/get_latest_invoices.php', function(res) {
                if (res.success && res.invoices) {
                    const rows = res.invoices.map(invoice => `
                        <tr>
                            <td>${invoice.id}</td>
                            <td>${invoice.customer_name || 'نامشخص'}</td>
                            <td>${invoice.customer_phone || '---'}</td>
                            <td>${invoice.referrer || '---'}</td>
                            <td>${invoice.referrer_code || '---'}</td>
                            <td>${numberFormat(invoice.final_price)} ریال</td>
                            <td>${invoice.created_at_jalali || formatDate(invoice.created_at)}</td>
                        </tr>
                    `);
                    $('#latestPurchasesTable tbody').html(rows.join(''));
                } else {
                    $('#latestPurchasesTable tbody').html(`
                        <tr>
                            <td colspan="7" class="empty-state">
                                <i class="fa-solid fa-cart-shopping"></i>
                                <div>هیچ خرید اخیری یافت نشد</div>
                            </td>
                        </tr>
                    `);
                }
            }, 'json').fail(function() {
                $('#latestPurchasesTable tbody').html(`
                    <tr>
                        <td colspan="7" class="text-center text-danger">
                            خطا در بارگذاری داده‌ها
                        </td>
                    </tr>
                `);
            });
        }

        function loadFinancialOverview() {
            $.get('ajax/get_financial_stats.php', function(res) {
                if (res.success) {
                    $('#totalSales').text(numberFormat(res.total_sales));
                    $('#avgDaily').text(numberFormat(res.avg_daily));
                    $('#totalInvoices').text(res.total_invoices);
                    
                    if (res.chart_data && res.chart_data.length > 0) {
                        drawChart(res.chart_data);
                    }
                }
            }, 'json').fail(function() {
                $('#totalSales, #avgDaily, #totalInvoices').text('خطا');
            });
        }

        function loadRefRanking() {
            $('#rankingTable tbody').html(`
                <tr>
                    <td colspan="6" class="loading-spinner">
                        <i class="fa-solid fa-spinner fa-spin"></i> در حال بارگذاری...
                    </td>
                </tr>
            `);

            const params = {
                period: $('#refRankingPeriod').val() || 'all',
                manager_id: $('#refRankingManager').val() || ''
            };

            $.get('ajax/get_ref_ranking.php', params, function(res) {
                if (res.success && res.referrers) {
                    const rows = res.referrers.map((referrer, index) => {
                        const rank = index + 1;
                        let trophyClass = '';
                        if (rank === 1) trophyClass = 'gold';
                        else if (rank === 2) trophyClass = 'silver';
                        else if (rank === 3) trophyClass = 'bronze';
                        
                        return `
                            <tr>
                                <td>
                                    <i class="fa-solid fa-trophy trophy-icon ${trophyClass}"></i>
                                    ${rank}
                                </td>
                                <td>${referrer.name}</td>
                                <td>${referrer.phone}</td>
                                <td>${referrer.sales_count}</td>
                                <td>${numberFormat(referrer.total_sales)} ریال</td>
                                <td>${numberFormat(referrer.total_commission || 0)} ریال</td>
                            </tr>
                        `;
                    });
                    $('#rankingTable tbody').html(rows.join(''));
                } else {
                    $('#rankingTable tbody').html(`
                        <tr>
                            <td colspan="6" class="empty-state">
                                <i class="fa-solid fa-trophy"></i>
                                <div>هیچ معرفی یافت نشد</div>
                            </td>
                        </tr>
                    `);
                }
            }, 'json').fail(function() {
                $('#rankingTable tbody').html(`
                    <tr>
                        <td colspan="6" class="text-center text-danger">
                            خطا در بارگذاری داده‌ها
                        </td>
                    </tr>
                `);
            });
        }

        function loadManagerRanking() {
            $('#managerRankingTable tbody').html(`
                <tr>
                    <td colspan="6" class="loading-spinner">
                        <i class="fa-solid fa-spinner fa-spin"></i> در حال بارگذاری...
                    </td>
                </tr>
            `);

            const params = {
                period: $('#managerRankingPeriod').val() || 'all',
                role: $('#managerRoleFilter').val() || ''
            };

            $.get('ajax/get_manager_ranking.php', params, function(res) {
                if (res.success && res.managers) {
                    const rows = res.managers.map((manager, index) => {
                        const rank = index + 1;
                        let trophyIcon = '';
                        let rankClass = '';
                        
                        if (rank === 1) {
                            trophyIcon = '<i class="fa-solid fa-crown" style="color: #FFD700; font-size: 1.5em;"></i>';
                            rankClass = 'gold-rank';
                        } else if (rank === 2) {
                            trophyIcon = '<i class="fa-solid fa-medal" style="color: #C0C0C0; font-size: 1.3em;"></i>';
                            rankClass = 'silver-rank';
                        } else if (rank === 3) {
                            trophyIcon = '<i class="fa-solid fa-award" style="color: #CD7F32; font-size: 1.3em;"></i>';
                            rankClass = 'bronze-rank';
                        } else {
                            trophyIcon = '<span class="rank-number">' + rank + '</span>';
                        }
                        
                        return `
                            <tr class="${rankClass}">
                                <td style="font-weight: bold; font-size: 1.1em;">${trophyIcon}</td>
                                <td style="font-weight: 600;">${manager.name}</td>
                                <td>${numberFormat(manager.invoice_count)}</td>
                                <td style="color: #094251; font-weight: 600;">${numberFormat(manager.total_sales)} ریال</td>
                                <td style="color: #FFD166; font-weight: 600;">${numberFormat(manager.total_commission || 0)} ریال</td>
                                <td>${manager.referrer_count} معرف</td>
                            </tr>
                        `;
                    });
                    $('#managerRankingTable tbody').html(rows.join(''));
                } else {
                    $('#managerRankingTable tbody').html(`
                        <tr>
                            <td colspan="6" class="empty-state">
                                <i class="fa-solid fa-user-tie"></i>
                                <div>هیچ منیجری یافت نشد</div>
                            </td>
                        </tr>
                    `);
                }
            }, 'json').fail(function() {
                $('#managerRankingTable tbody').html(`
                    <tr>
                        <td colspan="6" class="text-center text-danger">
                            خطا در بارگذاری داده‌ها
                        </td>
                    </tr>
                `);
            });
        }

        function drawChart(data) {
            const ctx = document.getElementById('salesChart').getContext('2d');
            
            if (salesChart) {
                salesChart.destroy();
            }
            
            salesChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: data.map(item => item.date),
                    datasets: [{
                        label: 'فروش روزانه',
                        data: data.map(item => item.amount),
                        borderColor: '#094251',
                        backgroundColor: 'rgba(9, 66, 81, 0.1)',
                        tension: 0.4,
                        fill: true,
                        pointBackgroundColor: '#FFD166',
                        pointBorderColor: '#094251',
                        pointBorderWidth: 2,
                        pointRadius: 5
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            titleFont: {
                                family: 'Vazirmatn'
                            },
                            bodyFont: {
                                family: 'Vazirmatn'
                            },
                            callbacks: {
                                label: function(context) {
                                    return 'فروش: ' + numberFormat(context.parsed.y) + ' ریال';
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            ticks: {
                                font: {
                                    family: 'Vazirmatn'
                                }
                            }
                        },
                        y: {
                            beginAtZero: true,
                            ticks: {
                                font: {
                                    family: 'Vazirmatn'
                                },
                                callback: function(value) {
                                    return numberFormat(value) + ' ریال';
                                }
                            }
                        }
                    }
                }
            });
        }

        function numberFormat(num) {
            return new Intl.NumberFormat('fa-IR').format(num || 0);
        }

        function formatDate(dateString) {
            const date = new Date(dateString);
            return date.toLocaleDateString('fa-IR');
        }
    </script>
</body>
</html>

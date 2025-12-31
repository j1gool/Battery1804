<?php
/**
 * داشبورد مدیریت - نسخه ری‌دیزاین شده با داده‌های واقعی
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

$pageTitle = 'داشبورد مدیریت';

// دریافت آمار واقعی از دیتابیس
try {
    $db = Database::getInstance();
    
    // آمار کلی مشتریان
    $db->query("SELECT COUNT(*) as total FROM customers");
    $total_customers = $db->getOne()['total'];
    
    // مجموع فروش کل
    $db->query("SELECT COALESCE(SUM(total_amount - COALESCE(discount_amount, 0)), 0) as total FROM customers");
    $total_sales = $db->getOne()['total'];
    
    // فروش امروز
    $db->query("SELECT COALESCE(SUM(total_amount - COALESCE(discount_amount, 0)), 0) as total FROM customers WHERE DATE(created_at) = CURDATE()");
    $today_sales = $db->getOne()['total'];
    
    // فروش این ماه
    $db->query("SELECT COALESCE(SUM(total_amount - COALESCE(discount_amount, 0)), 0) as total FROM customers WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
    $month_sales = $db->getOne()['total'];
    
    // تعداد معرف‌ها
    $db->query("SELECT COUNT(*) as total FROM referrers");
    $total_referrers = $db->getOne()['total'];
    
    // تعداد منیجرها و اپراتورها
    $db->query("SELECT COUNT(*) as total FROM users WHERE role IN ('manager', 'operator')");
    $total_managers = $db->getOne()['total'];
    
    // تعداد فاکتورهای امروز
    $db->query("SELECT COUNT(*) as total FROM customers WHERE DATE(created_at) = CURDATE()");
    $today_invoices = $db->getOne()['total'];
    
    // تعداد فاکتورهای این ماه
    $db->query("SELECT COUNT(*) as total FROM customers WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
    $month_invoices = $db->getOne()['total'];
    
    // میانگین فروش روزانه
    $db->query("SELECT COUNT(DISTINCT DATE(created_at)) as days FROM customers");
    $active_days = $db->getOne()['days'];
    $avg_daily_sales = $active_days > 0 ? intval($total_sales / $active_days) : 0;
    
} catch (Exception $e) {
    // در صورت خطا، مقادیر پیش‌فرض
    $total_customers = 0;
    $total_sales = 0;
    $today_sales = 0;
    $month_sales = 0;
    $total_referrers = 0;
    $total_managers = 0;
    $today_invoices = 0;
    $month_invoices = 0;
    $avg_daily_sales = 0;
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
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" referrerpolicy="no-referrer">
    
    <script>window.csrf_token = '<?php echo Utils::generateCSRFToken(); ?>';</script>
    
    <style>
        :root {
            --primary-color: #094251;
            --accent-color: #FFD166;
            --bg-color: #F9FAFB;
            --text-dark: #333;
            --text-light: #666;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --info-color: #17a2b8;
            --danger-color: #dc3545;
        }

        * {
            font-family: 'Vazirmatn', sans-serif;
        }

        body {
            background-color: var(--bg-color);
            color: var(--text-dark);
        }

        .main-content {
            width: 100%;
            max-width: 100%;
        }

        .content-wrapper {
            width: 100%;
            max-width: 100%;
            padding: 1rem;
            margin: 0;
            box-sizing: border-box;
        }

        .dashboard-container {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(9, 66, 81, 0.1);
            overflow: hidden;
            margin-bottom: 2rem;
            max-width: 100%;
            width: 100%;
        }

        .dashboard-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, #0a4a5a 100%);
            color: var(--accent-color);
            padding: 2rem;
            text-align: center;
        }

        .dashboard-header h1 {
            font-size: 2rem;
            font-weight: 700;
            margin: 0;
        }

        .dashboard-header p {
            margin: 0.5rem 0 0 0;
            opacity: 0.9;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            padding: 0;
            width: 100%;
            margin: 0;
        }

        .stat-card {
            background: #fff;
            border-radius: 12px;
            padding: 1.25rem 0.75rem;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            border: 1px solid #f0f0f0;
            transition: all 0.3s ease;
            min-height: 140px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            overflow: hidden;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .stat-card.primary {
            border-top: 4px solid var(--primary-color);
        }

        .stat-card.success {
            border-top: 4px solid var(--success-color);
        }

        .stat-card.warning {
            border-top: 4px solid var(--warning-color);
        }

        .stat-card.info {
            border-top: 4px solid var(--info-color);
        }

        .stat-card.danger {
            border-top: 4px solid var(--danger-color);
        }

        .stat-icon {
            font-size: 2rem;
            margin-bottom: 0.75rem;
            opacity: 0.8;
        }

        .stat-card.primary .stat-icon {
            color: var(--primary-color);
        }

        .stat-card.success .stat-icon {
            color: var(--success-color);
        }

        .stat-card.warning .stat-icon {
            color: var(--warning-color);
        }

        .stat-card.info .stat-icon {
            color: var(--info-color);
        }

        .stat-card.danger .stat-icon {
            color: var(--danger-color);
        }

        .stat-number {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            color: var(--text-dark);
            word-break: break-word;
            overflow-wrap: break-word;
            line-height: 1.3;
            padding: 0 0.25rem;
        }

        .stat-label {
            font-size: 0.85rem;
            color: var(--text-light);
            font-weight: 500;
            line-height: 1.3;
        }

        .stat-subtitle {
            font-size: 0.85rem;
            color: var(--text-light);
            margin-top: 0.5rem;
            opacity: 0.8;
        }

        .chart-container {
            background: #fff;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 2rem;
        }

        .chart-title {
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 1rem;
            color: var(--text-dark);
            text-align: center;
        }

        .activity-container {
            background: #fff;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
        }

        .activity-item {
            background: #fff;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 0.75rem;
            transition: all 0.3s ease;
        }

        .activity-item:hover {
            border-color: var(--primary-color);
            box-shadow: 0 2px 8px rgba(9, 66, 81, 0.1);
        }

        .activity-header {
            display: flex;
            align-items: center;
            margin-bottom: 0.5rem;
        }

        .activity-icon {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-left: 0.75rem;
            font-size: 1rem;
            background: rgba(9, 66, 81, 0.1);
            color: var(--primary-color);
        }

        .activity-title {
            font-weight: 600;
            color: var(--text-dark);
            font-size: 1rem;
        }

        .activity-subtitle {
            font-size: 0.85rem;
            color: var(--text-light);
            margin-bottom: 0.25rem;
        }

        .activity-details {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 0.5rem;
        }

        .activity-time {
            font-size: 0.8rem;
            color: var(--text-light);
        }

        .activity-amount {
            font-weight: 600;
            color: var(--success-color);
            font-size: 0.9rem;
        }

        .activity-actions {
            margin-top: 0.5rem;
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .btn-edit {
            background: var(--accent-color);
            color: var(--primary-color);
            border: none;
            padding: 0.25rem 0.75rem;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
        }

        .btn-edit:hover {
            background: #e6c04d;
            color: var(--primary-color);
            text-decoration: none;
        }

        .btn-delete {
            background: var(--danger-color);
            color: #fff;
            border: none;
            padding: 0.25rem 0.75rem;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
        }

        .btn-delete:hover {
            background: #c82333;
            color: #fff;
            text-decoration: none;
        }

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 0.5rem;
            margin-top: 1rem;
        }

        .page-btn {
            background: #fff;
            border: 1px solid #e0e0e0;
            color: var(--text-dark);
            padding: 0.5rem 0.75rem;
            border-radius: 6px;
            text-decoration: none;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            min-width: 40px;
            text-align: center;
        }

        .page-btn:hover {
            background: var(--primary-color);
            color: #fff;
            border-color: var(--primary-color);
            text-decoration: none;
        }

        .page-btn.active {
            background: var(--primary-color);
            color: #fff;
            border-color: var(--primary-color);
        }

        .page-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .pagination-info {
            text-align: center;
            margin-top: 0.5rem;
            font-size: 0.85rem;
            color: var(--text-light);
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
            opacity: 0.5;
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 0.75rem;
                padding: 0;
            }
            
            .dashboard-header {
                padding: 1.5rem;
            }
            
            .dashboard-header h1 {
                font-size: 1.5rem;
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
                    <h1><i class="fa-solid fa-tachometer-alt"></i> داشبورد مدیریت</h1>
                    <p class="text-muted">نمای کلی از وضعیت سیستم و آمار فروش</p>
                </div>
                
                <?php if (isset($_GET['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fa-solid fa-check-circle"></i>
                        <?php
                        switch ($_GET['success']) {
                            case 'customer_deleted':
                                echo 'سفارش با موفقیت حذف شد';
                                break;
                            default:
                                echo 'عملیات با موفقیت انجام شد';
                        }
                        ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_GET['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fa-solid fa-exclamation-triangle"></i>
                        <?php
                        switch ($_GET['error']) {
                            case 'invalid_customer_id':
                                echo 'شناسه مشتری نامعتبر است';
                                break;
                            case 'customer_not_found':
                                echo 'مشتری مورد نظر یافت نشد';
                                break;
                            case 'delete_failed':
                                echo 'حذف سفارش ناموفق بود';
                                break;
                            case 'delete_error':
                                echo 'خطا در حذف سفارش';
                                break;
                            default:
                                echo 'خطایی رخ داده است';
                        }
                        ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <!-- آمار کلی -->
                <div class="dashboard-container">
                    <div class="dashboard-header">
                        <h1><i class="fa-solid fa-chart-line"></i> آمار کلی سیستم</h1>
                        <p>آخرین بروزرسانی: <?php echo JalaliDate::toJalali(date('Y-m-d H:i:s'), 'Y/m/d H:i'); ?></p>
                    </div>
                    
                    <div class="stats-grid">
                        <!-- فروش کل -->
                        <div class="stat-card primary">
                            <i class="fa-solid fa-money-bill-wave stat-icon"></i>
                            <div class="stat-number"><?php echo number_format($total_sales); ?></div>
                            <div class="stat-label">فروش کل (ریال)</div>
                            <div class="stat-subtitle">مجموع تمام فروش‌ها</div>
                        </div>
                        
                        <!-- فروش امروز -->
                        <div class="stat-card success">
                            <i class="fa-solid fa-calendar-day stat-icon"></i>
                            <div class="stat-number"><?php echo number_format($today_sales); ?></div>
                            <div class="stat-label">فروش امروز (ریال)</div>
                            <div class="stat-subtitle"><?php echo $today_invoices; ?> فاکتور</div>
                        </div>
                        
                        <!-- فروش این ماه -->
                        <div class="stat-card warning">
                            <i class="fa-solid fa-calendar-alt stat-icon"></i>
                            <div class="stat-number"><?php echo number_format($month_sales); ?></div>
                            <div class="stat-label">فروش این ماه (ریال)</div>
                            <div class="stat-subtitle"><?php echo $month_invoices; ?> فاکتور</div>
                        </div>
                        
                        <!-- میانگین روزانه -->
                        <div class="stat-card info">
                            <i class="fa-solid fa-chart-bar stat-icon"></i>
                            <div class="stat-number"><?php echo number_format($avg_daily_sales); ?></div>
                            <div class="stat-label">میانگین روزانه (ریال)</div>
                            <div class="stat-subtitle"><?php echo $active_days; ?> روز فعال</div>
                        </div>
                        
                        <!-- تعداد مشتریان -->
                        <div class="stat-card primary">
                            <i class="fa-solid fa-users stat-icon"></i>
                            <div class="stat-number"><?php echo number_format($total_customers); ?></div>
                            <div class="stat-label">تعداد مشتریان</div>
                            <div class="stat-subtitle">کل مشتریان ثبت شده</div>
                        </div>
                        
                        <!-- تعداد معرف‌ها -->
                        <div class="stat-card success">
                            <i class="fa-solid fa-handshake stat-icon"></i>
                            <div class="stat-number"><?php echo number_format($total_referrers); ?></div>
                            <div class="stat-label">تعداد معرف‌ها</div>
                            <div class="stat-subtitle">معرف‌های فعال</div>
                        </div>
                        
                        <!-- تعداد منیجرها -->
                        <div class="stat-card warning">
                            <i class="fa-solid fa-user-tie stat-icon"></i>
                            <div class="stat-number"><?php echo number_format($total_managers); ?></div>
                            <div class="stat-label">تعداد منیجرها</div>
                            <div class="stat-subtitle">منیجرها و اپراتورها</div>
                        </div>
                        
                        <!-- تعداد فاکتورها -->
                        <div class="stat-card info">
                            <i class="fa-solid fa-file-invoice stat-icon"></i>
                            <div class="stat-number"><?php echo number_format($total_customers); ?></div>
                            <div class="stat-label">تعداد فاکتورها</div>
                            <div class="stat-subtitle">کل فاکتورهای صادر شده</div>
                        </div>
                    </div>
                </div>

                <!-- نمودار فروش -->
                <div class="chart-container">
                    <h3 class="chart-title"><i class="fa-solid fa-chart-line"></i> نمودار فروش (آخرین 7 روز)</h3>
                    <div style="height: 300px; position: relative;">
                        <canvas id="salesChart"></canvas>
                    </div>
                </div>

                <!-- فعالیت‌های اخیر -->
                <div class="activity-container">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h3><i class="fa-solid fa-clock"></i> فعالیت‌های اخیر</h3>
                        <div class="activity-controls">
                            <button class="btn btn-sm btn-outline-primary" onclick="refreshActivities()">
                                <i class="fa-solid fa-sync-alt"></i> بروزرسانی
                            </button>
                        </div>
                    </div>
                    <div id="recentActivities">
                        <div class="loading-spinner">
                            <i class="fa-solid fa-spinner fa-spin"></i> در حال بارگذاری فعالیت‌ها...
                        </div>
                    </div>
                    <div id="activityPagination" class="mt-3"></div>
                </div>
            </div>
        </main>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <!-- Chart.js -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- Responsive Sidebar JS -->
    <script src="/js/sidebar-responsive.js"></script>

    <script>
        let salesChart = null;

        $(document).ready(function() {
            // بارگذاری فعالیت‌های اخیر
            loadRecentActivities();
            
            // بارگذاری نمودار فروش
            loadSalesChart();
        });

        let currentPage = 1;

        function loadRecentActivities(page = 1) {
            currentPage = page;
            console.log('شروع بارگذاری فعالیت‌های اخیر - صفحه:', page);
            
            $('#recentActivities').html(`
                <div class="loading-spinner">
                    <i class="fa-solid fa-spinner fa-spin"></i> در حال بارگذاری فعالیت‌ها...
                </div>
            `);
            
            $.get('ajax/get_recent_activity.php', { page: page }, function(res) {
                console.log('پاسخ فعالیت‌های اخیر:', res);
                if (res.success && res.activities) {
                    const activitiesHtml = res.activities.map(activity => `
                        <div class="activity-item">
                            <div class="activity-header">
                                <div class="activity-icon">
                                    <i class="fas ${activity.icon}"></i>
                                </div>
                                <div class="activity-title">${activity.title}</div>
                            </div>
                            <div class="activity-subtitle">${activity.subtitle}</div>
                            <div class="activity-details">
                                <div class="activity-time">${activity.time}</div>
                                <div class="activity-amount">${activity.amount}</div>
                            </div>
                            <div class="activity-actions">
                                <a href="invoice_edit.php?customer_id=${activity.id}" class="btn-edit">
                                    <i class="fa-solid fa-edit"></i> ویرایش فاکتور
                                </a>
                                <a href="delete_invoice.php?customer_id=${activity.id}" class="btn-delete" 
                                   onclick="return confirm('آیا از حذف این سفارش مطمئن هستید؟');">
                                    <i class="fa-solid fa-trash"></i> حذف سفارش
                                </a>
                            </div>
                        </div>
                    `).join('');
                    
                    $('#recentActivities').html(activitiesHtml);
                    
                    // نمایش صفحه‌بندی
                    if (res.pagination && res.pagination.total_pages > 1) {
                        const paginationHtml = generatePagination(res.pagination);
                        $('#activityPagination').html(paginationHtml);
                    } else {
                        $('#activityPagination').html('');
                    }
                    
                    console.log('فعالیت‌های اخیر بارگذاری شد - تعداد: ' + res.activities.length);
                } else {
                    $('#recentActivities').html(`
                        <div class="empty-state">
                            <i class="fa-solid fa-clock"></i>
                            <div>هیچ فعالیت اخیری یافت نشد</div>
                        </div>
                    `);
                    $('#activityPagination').html('');
                }
            }, 'json').fail(function(xhr, status, error) {
                console.error('خطا در بارگذاری فعالیت‌های اخیر:', error);
                $('#recentActivities').html(`
                    <div class="empty-state">
                        <i class="fa-solid fa-exclamation-triangle"></i>
                        <div>خطا در بارگذاری فعالیت‌ها</div>
                    </div>
                `);
                $('#activityPagination').html('');
            });
        }

        function generatePagination(pagination) {
            let html = '<div class="pagination">';
            
            // دکمه قبلی
            if (pagination.has_prev) {
                html += `<a href="#" class="page-btn" onclick="loadRecentActivities(${pagination.current_page - 1})">
                    <i class="fa-solid fa-chevron-right"></i>
                </a>`;
            } else {
                html += '<span class="page-btn" disabled><i class="fa-solid fa-chevron-right"></i></span>';
            }
            
            // شماره صفحات
            const startPage = Math.max(1, pagination.current_page - 2);
            const endPage = Math.min(pagination.total_pages, pagination.current_page + 2);
            
            if (startPage > 1) {
                html += `<a href="#" class="page-btn" onclick="loadRecentActivities(1)">1</a>`;
                if (startPage > 2) {
                    html += '<span class="page-btn" disabled>...</span>';
                }
            }
            
            for (let i = startPage; i <= endPage; i++) {
                const activeClass = i === pagination.current_page ? 'active' : '';
                html += `<a href="#" class="page-btn ${activeClass}" onclick="loadRecentActivities(${i})">${i}</a>`;
            }
            
            if (endPage < pagination.total_pages) {
                if (endPage < pagination.total_pages - 1) {
                    html += '<span class="page-btn" disabled>...</span>';
                }
                html += `<a href="#" class="page-btn" onclick="loadRecentActivities(${pagination.total_pages})">${pagination.total_pages}</a>`;
            }
            
            // دکمه بعدی
            if (pagination.has_next) {
                html += `<a href="#" class="page-btn" onclick="loadRecentActivities(${pagination.current_page + 1})">
                    <i class="fa-solid fa-chevron-left"></i>
                </a>`;
            } else {
                html += '<span class="page-btn" disabled><i class="fa-solid fa-chevron-left"></i></span>';
            }
            
            html += '</div>';
            
            // اطلاعات صفحه‌بندی
            html += `<div class="pagination-info">
                نمایش ${((pagination.current_page - 1) * pagination.items_per_page) + 1} تا 
                ${Math.min(pagination.current_page * pagination.items_per_page, pagination.total_items)} 
                از ${pagination.total_items} مورد
            </div>`;
            
            return html;
        }

        function refreshActivities() {
            loadRecentActivities(currentPage);
        }

        function loadSalesChart() {
            console.log('شروع بارگذاری نمودار فروش...');
            $.get('ajax/get_financial_stats.php', function(res) {
                console.log('پاسخ نمودار فروش:', res);
                if (res.success && res.chart_data && res.chart_data.length > 0) {
                    drawChart(res.chart_data);
                    console.log('نمودار فروش رسم شد - تعداد نقاط: ' + res.chart_data.length);
                } else {
                    console.log('داده‌ای برای نمودار وجود ندارد');
                    $('#salesChart').parent().html('<div class="empty-state"><i class="fa-solid fa-chart-line"></i><div>داده‌ای برای نمایش نمودار وجود ندارد</div></div>');
                }
            }, 'json').fail(function(xhr, status, error) {
                console.error('خطا در بارگذاری نمودار فروش:', error);
                $('#salesChart').parent().html('<div class="empty-state"><i class="fa-solid fa-exclamation-triangle"></i><div>خطا در بارگذاری نمودار</div></div>');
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
    </script>
</body>
</html>

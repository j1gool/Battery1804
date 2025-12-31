<?php
/**
 * صفحه تسویه حساب - نسخه با سایدبار
 */
require_once(dirname(dirname(__DIR__)) . '/config.php');
require_once(dirname(__DIR__) . '/includes/sidebar.php');

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی ادمین
if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    redirect('../../login.php');
}

$pageTitle = 'تسویه حساب';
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
    <link href="/css/settlement.css" rel="stylesheet">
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

        .settlement-container {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(9, 66, 81, 0.1);
            overflow: hidden;
        }

        .settlement-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, #0a4a5a 100%);
            color: var(--accent-color);
            padding: 2rem;
            text-align: center;
        }

        .settlement-header h1 {
            font-size: 2rem;
            font-weight: 700;
            margin: 0;
        }

        .settlement-header p {
            margin: 0.5rem 0 0 0;
            opacity: 0.9;
        }

        .settlement-stats {
            display: flex;
            gap: 20px;
            margin-bottom: 30px;
            flex-wrap: wrap;
        }

        .stat-card {
            background: linear-gradient(135deg, var(--primary-color) 0%, #0a4a5a 100%);
            color: var(--accent-color);
            border-radius: 12px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 6px 20px rgba(9, 66, 81, 0.25);
            transition: transform 0.3s ease;
            flex: 1;
            min-width: 200px;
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

        .settlement-table {
            background: #fff;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }

        .settlement-table thead {
            background: var(--primary-color);
            color: var(--accent-color);
        }

        .settlement-table thead th {
            border: none;
            padding: 1rem;
            font-weight: 600;
        }

        .settlement-table tbody tr {
            transition: background 0.3s ease;
        }

        .settlement-table tbody tr:hover {
            background: rgba(9, 66, 81, 0.05);
        }

        .settlement-table tbody td {
            padding: 1rem;
            border-top: 1px solid #f0f0f0;
            vertical-align: middle;
        }

        .user-info {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            color: #333;
            margin-bottom: 3px;
        }

        .user-phone {
            font-size: 0.85rem;
            color: #666;
        }

        .role-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .role-badge.manager {
            background: #e3f2fd;
            color: #1976d2;
        }

        .role-badge.introducer {
            background: #f3e5f5;
            color: #7b1fa2;
        }

        .balance-amount {
            font-weight: bold;
            color: #27ae60;
            font-size: 1.1rem;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            justify-content: center;
        }

        .action-buttons .btn {
            padding: 6px 12px;
            font-size: 0.8rem;
            border-radius: 6px;
            border: none;
            transition: all 0.3s ease;
        }

        .action-buttons .btn-info {
            background: #17a2b8;
            color: white;
        }

        .action-buttons .btn-info:hover {
            background: #138496;
            transform: translateY(-2px);
        }

        .action-buttons .btn-success {
            background: #28a745;
            color: white;
        }

        .action-buttons .btn-success:hover {
            background: #218838;
            transform: translateY(-2px);
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #666;
        }

        .empty-state i {
            font-size: 4rem;
            color: #ddd;
            margin-bottom: 20px;
        }

        .empty-state h4 {
            color: #999;
            margin-bottom: 10px;
        }

        .loading-spinner {
            text-align: center;
            padding: 2rem;
            color: var(--text-light);
        }

        .settlement-success {
            background: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .settlement-error {
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        /* تب‌ها */
        .settlement-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 2px solid #e0e0e0;
            padding-bottom: 0;
        }

        .settlement-tab {
            background: #fff;
            border: none;
            border-bottom: 3px solid transparent;
            color: #666;
            font-family: 'Vazirmatn', sans-serif;
            font-weight: 600;
            font-size: 1rem;
            padding: 12px 24px;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
            top: 2px;
        }

        .settlement-tab:hover {
            color: var(--primary-color);
            background: rgba(9, 66, 81, 0.05);
        }

        .settlement-tab.active {
            color: var(--primary-color);
            border-bottom-color: var(--primary-color);
            background: #fff;
        }

        .settlement-tab i {
            margin-left: 8px;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        /* بخش تاریخچه */
        .history-search-box {
            background: #f8f9fa;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }

        .history-search-box input {
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            padding: 10px 15px;
            transition: all 0.3s ease;
        }

        .history-search-box input:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(9, 66, 81, 0.1);
            outline: none;
        }

        .history-search-box i {
            color: var(--text-light);
            margin-left: 10px;
        }

        .history-table {
            background: #fff;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }

        .history-table thead {
            background: linear-gradient(135deg, var(--primary-color) 0%, #0a4a5a 100%);
            color: var(--accent-color);
        }

        .history-table thead th {
            border: none;
            padding: 1rem;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .history-table tbody tr {
            transition: background 0.3s ease;
        }

        .history-table tbody tr:hover {
            background: rgba(9, 66, 81, 0.05);
        }

        .history-table tbody td {
            padding: 0.85rem;
            border-top: 1px solid #f0f0f0;
            vertical-align: middle;
            font-size: 0.9rem;
        }

        @media (max-width: 768px) {
            .settlement-stats {
                flex-direction: column;
                align-items: center;
            }
            
            .stat-card {
                width: 100%;
                max-width: 300px;
            }
            
            .settlement-table {
                font-size: 0.9rem;
            }
            
            .action-buttons {
                flex-direction: column;
                gap: 5px;
            }
            
            .action-buttons .btn {
                width: 100%;
            }

            .settlement-tabs {
                flex-direction: column;
            }

            .settlement-tab {
                width: 100%;
                text-align: center;
            }

            .history-table {
                font-size: 0.85rem;
            }

            .history-table thead th,
            .history-table tbody td {
                padding: 0.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- Sidebar -->
        <?php renderSidebar('settlement'); ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <div class="content-wrapper">
                <div class="page-header">
                    <h1><i class="fas fa-calculator"></i> تسویه حساب</h1>
                    <p class="text-muted">مدیریت تسویه حساب منیجرها و معرف‌ها</p>
                </div>

                <!-- تب‌ها -->
                <div class="settlement-tabs">
                    <button class="settlement-tab active" onclick="switchTab('current')" id="tab-current-btn">
                        <i class="fas fa-wallet"></i> تسویه فعال
                    </button>
                    <button class="settlement-tab" onclick="switchTab('history')" id="tab-history-btn">
                        <i class="fas fa-history"></i> تاریخچه تسویه‌ها
                    </button>
                </div>

                <!-- تب تسویه فعال -->
                <div id="tab-current" class="tab-content active">
                    <div class="settlement-container">
                    <div class="settlement-header">
                        <h1><i class="fas fa-calculator"></i> تسویه حساب</h1>
                        <p>مدیریت تسویه حساب منیجرها و معرف‌ها</p>
                        <button class="btn btn-outline-light mt-3" onclick="loadSettlementData()">
                            <i class="fas fa-sync"></i> بروزرسانی
                        </button>
                    </div>

                    <div class="p-4">
                        <!-- Notifications -->
                        <div id="settlementNotifications"></div>
                        
                        <!-- Summary Cards -->
                        <div class="settlement-stats">
                            <div class="stat-card">
                                <div class="stat-number" id="totalBalance">0</div>
                                <div class="stat-label">مجموع کمیسیون قابل تسویه (ریال)</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-number" id="totalCommission">0</div>
                                <div class="stat-label">مجموع فروش (ریال)</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-number" id="totalUsers">0</div>
                                <div class="stat-label">کاربران قابل تسویه</div>
                            </div>
                        </div>

                        <!-- Settlement List -->
                        <div class="table-responsive">
                            <table class="table settlement-table" id="settlementTable">
                                <thead>
                                    <tr>
                                        <th>نام کاربر</th>
                                        <th>نقش</th>
                                        <th>تعداد فروش</th>
                                        <th>کمیسیون قابل تسویه (ریال)</th>
                                        <th>مجموع فروش (ریال)</th>
                                        <th>عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td colspan="6" class="loading-spinner">
                                            <i class="fas fa-spinner fa-spin"></i> در حال بارگذاری...
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                    </div>
                </div>

                <!-- تب تاریخچه تسویه‌ها -->
                <div id="tab-history" class="tab-content">
                    <div class="settlement-container">
                        <div class="settlement-header">
                            <h1><i class="fas fa-history"></i> تاریخچه تسویه حساب‌ها</h1>
                            <p>مشاهده تمام تراکنش‌های تسویه شده</p>
                        </div>

                        <div class="p-4">
                            <!-- باکس جستجو -->
                            <div class="history-search-box">
                                <div class="d-flex align-items-center">
                                    <i class="fas fa-search"></i>
                                    <input type="text" id="historySearchInput" class="form-control" 
                                           placeholder="جستجو بر اساس نام، نقش، یا شماره تماس..." 
                                           onkeyup="filterHistory()">
                                </div>
                            </div>

                            <!-- جدول تاریخچه -->
                            <div id="historyTableContainer">
                                <div class="text-center py-4">
                                    <div class="spinner-border text-primary" role="status">
                                        <span class="visually-hidden">در حال بارگذاری...</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- بخش قدیمی تاریخچه (حذف می‌شود) -->
            <div class="settlement-container mt-4" style="display: none;">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-history text-primary"></i>
                            تاریخچه تسویه حساب‌ها
                        </h5>
                        <button class="btn btn-sm btn-outline-primary" onclick="loadSettlementHistory()">
                            <i class="fas fa-sync"></i> بروزرسانی
                        </button>
                    </div>
                    <div class="card-body">
                        <div id="settlementHistoryTable">
                            <div class="text-center py-4">
                                <div class="spinner-border" role="status">
                                    <span class="visually-hidden">در حال بارگذاری...</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- User Details Modal -->
    <div class="modal fade" id="userDetailsModal" tabindex="-1" aria-labelledby="userDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="userDetailsModalLabel">جزئیات کاربر</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="userDetailsContent">
                        <div class="text-center">
                            <div class="spinner-border" role="status">
                                <span class="visually-hidden">در حال بارگذاری...</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">بستن</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <script>
        let allHistoryData = []; // ذخیره تمام داده‌های تاریخچه

        $(document).ready(function() {
            loadSettlementData();
        });

        function switchTab(tabName) {
            // تغییر وضعیت تب‌ها
            if (tabName === 'current') {
                $('#tab-current').addClass('active');
                $('#tab-history').removeClass('active');
                $('#tab-current-btn').addClass('active');
                $('#tab-history-btn').removeClass('active');
            } else if (tabName === 'history') {
                $('#tab-history').addClass('active');
                $('#tab-current').removeClass('active');
                $('#tab-history-btn').addClass('active');
                $('#tab-current-btn').removeClass('active');
                
                // بارگذاری تاریخچه هنگام باز شدن تب
                if (allHistoryData.length === 0) {
                    loadSettlementHistory();
                }
            }
        }

        function filterHistory() {
            const searchTerm = $('#historySearchInput').val().toLowerCase().trim();
            
            if (!searchTerm) {
                // اگر جستجو خالی است، همه رکوردها را نمایش بده
                renderHistoryTable(allHistoryData);
                return;
            }

            const filtered = allHistoryData.filter(item => {
                const name = (item.user_name || '').toLowerCase();
                const role = (item.role_label || '').toLowerCase();
                const phone = (item.user_phone || '').toLowerCase();
                const amount = item.amount.toString();
                const admin = (item.admin_name || '').toLowerCase();
                const note = (item.note || '').toLowerCase();
                
                return name.includes(searchTerm) || 
                       role.includes(searchTerm) || 
                       phone.includes(searchTerm) ||
                       amount.includes(searchTerm) ||
                       admin.includes(searchTerm) ||
                       note.includes(searchTerm);
            });

            renderHistoryTable(filtered);
        }

        function loadSettlementData() {
            $.get('/Manager/admin/ajax/get_settlement_data.php', function(res) {
                if (res.success && res.data) {
                    // بروزرسانی کارت‌های خلاصه
                    $('#totalBalance').text(numberFormat(res.data.stats.total_balance));
                    $('#totalCommission').text(numberFormat(res.data.stats.total_commission));
                    $('#totalUsers').text(res.data.stats.total_users);

                    // بروزرسانی جدول
                    if (res.data.users && res.data.users.length > 0) {
                        const rows = res.data.users.map(user => `
                            <tr>
                                <td>
                                    <div class="user-info">
                                        <div class="user-name">${user.name}</div>
                                        <div class="user-phone">${user.phone || '---'}</div>
                                    </div>
                                </td>
                                <td>
                                    <span class="role-badge ${user.role}">
                                        ${user.role === 'manager' ? 'منیجر' : 'معرف'}
                                    </span>
                                </td>
                                <td>${user.sales_count !== undefined ? user.sales_count : 0}</td>
                                <td class="balance-amount">${numberFormat(user.commission_amount || 0)}</td>
                                <td class="balance-amount">${numberFormat(user.total_sales || 0)}</td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn btn-info btn-sm" onclick="viewUserDetails(${user.id})">
                                            <i class="fas fa-eye"></i> جزئیات
                                        </button>
                                        <button class="btn btn-success btn-sm" onclick="settleUser(${user.id}, '${user.name}', ${user.commission_amount})">
                                            <i class="fas fa-check"></i> تسویه
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        `);
                        $('#settlementTable tbody').html(rows.join(''));
                    } else {
                        $('#settlementTable tbody').html(`
                            <tr>
                                <td colspan="6" class="empty-state">
                                    <i class="fas fa-users"></i>
                                    <h4>هیچ کاربری برای تسویه موجود نیست</h4>
                                    <p>همه کاربران تسویه شده‌اند یا موجودی صفر دارند</p>
                                </td>
                            </tr>
                        `);
                    }
                } else {
                    $('#settlementTable tbody').html(`
                        <tr>
                            <td colspan="6" class="text-center text-danger">
                                خطا در بارگذاری داده‌ها
                            </td>
                        </tr>
                    `);
                }
            }, 'json').fail(function() {
                $('#settlementTable tbody').html(`
                    <tr>
                        <td colspan="6" class="text-center text-danger">
                            خطا در اتصال به سرور
                        </td>
                    </tr>
                `);
            });
        }

        function viewUserDetails(userId) {
            // نمایش جزئیات کاربر
            $('#userDetailsModal').modal('show');
            $('#userDetailsContent').html(`
                <div class="text-center">
                    <div class="spinner-border" role="status">
                        <span class="visually-hidden">در حال بارگذاری...</span>
                    </div>
                </div>
            `);
            
            $.get('/Manager/admin/ajax/get_user_settlement_details.php', {
                user_id: userId
            }, function(res) {
                if (res.success && res.data) {
                    const user = res.data;
                    $('#userDetailsContent').html(`
                        <div class="row">
                            <div class="col-md-6">
                                <div class="info-card">
                                    <h6><i class="fas fa-user"></i> اطلاعات کاربر</h6>
                                    <p><strong>نام:</strong> ${user.name}</p>
                                    <p><strong>شماره تماس:</strong> ${user.phone || '---'}</p>
                                    <p><strong>نقش:</strong> 
                                        <span class="role-badge ${user.role}">
                                            ${user.role === 'manager' ? 'منیجر' : 'معرف'}
                                        </span>
                                    </p>
                                    <p><strong>تاریخ آخرین تسویه:</strong> ${user.last_settlement_at || 'هیچ‌گاه'}</p>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-card">
                                    <h6><i class="fas fa-wallet"></i> اطلاعات مالی</h6>
                                    <p><strong>موجودی فعلی:</strong> <span class="balance-amount">${numberFormat(user.balance)} ریال</span></p>
                                    <p><strong>مجموع فروش:</strong> ${numberFormat(user.total_sales)} ریال</p>
                                    <p><strong>کمیسیون محاسبه شده:</strong> ${numberFormat(user.commission_amount)} ریال</p>
                                    <p><strong>تعداد زیرمجموعه‌ها:</strong> ${user.referrers_count}</p>
                                </div>
                            </div>
                        </div>
                        ${user.recent_sales && user.recent_sales.length > 0 ? `
                        <div class="info-card">
                            <h6><i class="fas fa-shopping-cart"></i> آخرین فروش‌ها</h6>
                            <div class="table-responsive">
                                <table class="table table-sm">
                                    <thead>
                                        <tr>
                                            <th>شماره فاکتور</th>
                                            <th>مشتری</th>
                                            <th>مبلغ</th>
                                            <th>تاریخ</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${user.recent_sales.map(sale => `
                                            <tr>
                                                <td>${sale.id}</td>
                                                <td>${sale.customer_name}</td>
                                                <td>${numberFormat(sale.total_amount)} ریال</td>
                                                <td>${sale.created_at}</td>
                                            </tr>
                                        `).join('')}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        ` : ''}
                    `);
                } else {
                    $('#userDetailsContent').html(`
                        <div class="text-center text-danger">
                            <i class="fas fa-exclamation-triangle"></i>
                            <p>خطا در بارگذاری جزئیات کاربر</p>
                        </div>
                    `);
                }
            }, 'json').fail(function() {
                $('#userDetailsContent').html(`
                    <div class="text-center text-danger">
                        <i class="fas fa-exclamation-triangle"></i>
                        <p>خطا در اتصال به سرور</p>
                    </div>
                `);
            });
        }

        function settleUser(userId, userName, amount) {
            if (confirm(`آیا از تسویه حساب ${userName} به مبلغ ${numberFormat(amount)} ریال اطمینان دارید؟`)) {
                const note = prompt('یادداشت (اختیاری):', 'تسویه حساب انجام شد');
                
                // نمایش loading
                showNotification('در حال پردازش تسویه حساب...', 'info');
                
                $.post('/Manager/admin/ajax/process_settlement.php', {
                    user_id: userId,
                    note: note || '',
                    csrf_token: window.csrf_token
                }, function(res) {
                    if (res.success) {
                        showNotification(`تسویه حساب ${userName} با موفقیت انجام شد`, 'success');
                        loadSettlementData(); // بروزرسانی لیست
                        
                        // اگر تب تاریخچه باز است، بروزرسانی کن
                        if ($('#tab-history').hasClass('active')) {
                            allHistoryData = []; // پاک کردن cache
                            loadSettlementHistory();
                        }
                    } else {
                        showNotification('خطا: ' + (res.error || 'خطای نامشخص'), 'error');
                    }
                }, 'json').fail(function() {
                    showNotification('خطا در اتصال به سرور', 'error');
                });
            }
        }

        function showNotification(message, type) {
            const alertClass = type === 'success' ? 'alert-success' : 
                             type === 'error' ? 'alert-danger' : 
                             type === 'info' ? 'alert-info' : 'alert-secondary';
            
            const notification = $(`
                <div class="alert ${alertClass} alert-dismissible fade show" role="alert">
                    <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-triangle' : 'info-circle'}"></i>
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            `);
            
            $('#settlementNotifications').html(notification);
            
            // حذف خودکار بعد از 5 ثانیه
            setTimeout(() => {
                notification.alert('close');
            }, 5000);
        }

        function numberFormat(num) {
            return new Intl.NumberFormat('fa-IR').format(num || 0);
        }

        function loadSettlementHistory() {
            $.get('/Manager/admin/ajax/get_settlement_history.php', function(res) {
                if (res.success && res.data && res.data.settlements) {
                    allHistoryData = res.data.settlements;
                    renderHistoryTable(allHistoryData);
                } else {
                    $('#historyTableContainer').html(`
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle"></i>
                            خطا در بارگذاری تاریخچه
                        </div>
                    `);
                }
            }, 'json').fail(function() {
                $('#historyTableContainer').html(`
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle"></i>
                        خطا در اتصال به سرور
                    </div>
                `);
            });
        }

        function renderHistoryTable(settlements) {
            if (!settlements || settlements.length === 0) {
                $('#historyTableContainer').html(`
                    <div class="text-center py-5">
                        <i class="fas fa-history fa-4x text-muted mb-3"></i>
                        <h5>هیچ تسویه‌ای ثبت نشده است</h5>
                        <p class="text-muted">تاریخچه تسویه‌ها در اینجا نمایش داده می‌شود</p>
                    </div>
                `);
                return;
            }

            const historyHTML = `
                <div class="table-responsive">
                    <table class="table history-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>نام کاربر</th>
                                <th>نقش</th>
                                <th>مبلغ (ریال)</th>
                                <th>تاریخ</th>
                                <th>ساعت</th>
                                <th>کاربر تسویه‌کننده</th>
                                <th>توضیحات</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${settlements.map((settlement, index) => `
                                <tr>
                                    <td>${index + 1}</td>
                                    <td>
                                        <div class="user-info">
                                            <div class="user-name">${settlement.user_name || 'نامشخص'}</div>
                                            <small class="text-muted">${settlement.user_phone || '---'}</small>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge ${settlement.role === 'manager' ? 'bg-primary' : 'bg-success'}">
                                            ${settlement.role_label}
                                        </span>
                                    </td>
                                    <td class="balance-amount">${numberFormat(settlement.amount)}</td>
                                    <td>${settlement.settled_at_jalali}</td>
                                    <td>${settlement.settled_at_time}</td>
                                    <td>${settlement.admin_name || 'سیستم'}</td>
                                    <td><small class="text-muted">${settlement.note || '---'}</small></td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            `;
            
            $('#historyTableContainer').html(historyHTML);
        }
    </script>
</body>
</html>

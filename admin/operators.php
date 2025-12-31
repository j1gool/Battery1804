<?php
/**
 * صفحه مدیریت اپراتورها - نسخه جدید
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

$pageTitle = 'مدیریت منیجرها';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> - سیستم مشتریان</title>
    
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Vazir:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/fontawesome/css/all.min.css">
    
    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- CSS -->
    <link href="/css/style.css" rel="stylesheet">
    <link href="/css/sidebar-styles.css" rel="stylesheet">
    <link href="/css/modal.css" rel="stylesheet">
    <link href="/css/manager-admin.css" rel="stylesheet">
    <link href="/css/space-optimization.css" rel="stylesheet">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- JavaScript -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="/js/modal.js"></script>
    
    <?php $csrfToken = Utils::generateCSRFToken(); ?>
    <meta name="csrf-token" content="<?php echo $csrfToken; ?>">
    <script>window.csrf_token = '<?php echo $csrfToken; ?>';</script>
    
    <style>
        /* استایل‌های اختصاصی مودال آمار منیجر - کاملاً مستقل */
        
        /* Overlay مودال */
        #managerStatsModal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.6);
            z-index: 9999;
            display: none;
            backdrop-filter: blur(4px);
        }
        
        #managerStatsModal.show {
            display: flex !important;
            align-items: center;
            justify-content: center;
        }
        
        /* Container اصلی مودال */
        #managerStatsModal .custom-modal-container {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            width: 95%;
            max-width: 1200px;
            max-height: 90vh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            animation: modalSlideIn 0.3s ease-out;
        }
        
        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: scale(0.95) translateY(-20px);
            }
            to {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }
        
        /* Header مودال */
        #managerStatsModal .custom-modal-header {
            background: linear-gradient(135deg, #1a5f7a 0%, #094251 100%);
            color: #ffffff;
            padding: 24px 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 3px solid #FFD166;
        }
        
        #managerStatsModal .custom-modal-title {
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
            color: #ffffff;
        }
        
        #managerStatsModal .custom-modal-title i {
            font-size: 1.3rem;
            color: #FFD166;
        }
        
        #managerStatsModal .custom-modal-close {
            background: rgba(255, 255, 255, 0.15);
            border: 2px solid rgba(255, 255, 255, 0.3);
            color: #ffffff;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 1.2rem;
        }
        
        #managerStatsModal .custom-modal-close:hover {
            background: rgba(255, 255, 255, 0.25);
            transform: rotate(90deg);
        }
        
        /* Body مودال */
        #managerStatsModal .custom-modal-body {
            padding: 32px;
            overflow-y: auto;
            flex: 1;
            background: #f8f9fa;
        }
        
        /* کارت‌های اطلاعات */
        #managerStatsModal .stats-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 32px;
        }
        
        #managerStatsModal .stat-info-card {
            background: #ffffff;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border-left: 4px solid #094251;
            transition: transform 0.2s ease;
        }
        
        #managerStatsModal .stat-info-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
        }
        
        #managerStatsModal .stat-info-card h6 {
            font-size: 0.9rem;
            font-weight: 600;
            color: #6c757d;
            margin: 0 0 16px 0;
            display: flex;
            align-items: center;
            gap: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        #managerStatsModal .stat-info-card h6 i {
            color: #094251;
            font-size: 1.1rem;
        }
        
        #managerStatsModal .stat-info-card p {
            margin: 12px 0;
            font-size: 0.95rem;
            color: #495057;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        #managerStatsModal .stat-info-card strong {
            color: #212529;
            font-weight: 600;
        }
        
        /* Tabs سفارشی */
        #managerStatsModal .custom-tabs-container {
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            overflow: hidden;
        }
        
        #managerStatsModal .custom-tabs-header {
            display: flex;
            background: #f1f3f5;
            border-bottom: 2px solid #dee2e6;
        }
        
        #managerStatsModal .custom-tab-btn {
            flex: 1;
            padding: 16px 24px;
            background: transparent;
            border: none;
            color: #6c757d;
            font-weight: 600;
            font-size: 0.95rem;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            position: relative;
        }
        
        #managerStatsModal .custom-tab-btn:hover {
            background: rgba(9, 66, 81, 0.05);
            color: #094251;
        }
        
        #managerStatsModal .custom-tab-btn.active {
            background: #ffffff;
            color: #094251;
            border-bottom: 3px solid #FFD166;
        }
        
        #managerStatsModal .custom-tab-btn i {
            font-size: 1.1rem;
        }
        
        #managerStatsModal .custom-tabs-content {
            padding: 24px;
        }
        
        #managerStatsModal .custom-tab-pane {
            display: none;
        }
        
        #managerStatsModal .custom-tab-pane.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        /* جدول سفارشی */
        #managerStatsModal .custom-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 0.9rem;
        }
        
        #managerStatsModal .custom-table thead {
            background: linear-gradient(135deg, #1a5f7a 0%, #094251 100%);
        }
        
        #managerStatsModal .custom-table thead th {
            padding: 14px 16px;
            text-align: right;
            font-weight: 600;
            color: #FFD166;
            border: none;
            font-size: 0.9rem;
        }
        
        #managerStatsModal .custom-table thead th:first-child {
            border-radius: 8px 0 0 0;
        }
        
        #managerStatsModal .custom-table thead th:last-child {
            border-radius: 0 8px 0 0;
        }
        
        #managerStatsModal .custom-table tbody tr {
            background: #ffffff;
            transition: all 0.2s ease;
        }
        
        #managerStatsModal .custom-table tbody tr:hover {
            background: #f8f9fa;
            transform: scale(1.01);
        }
        
        #managerStatsModal .custom-table tbody td {
            padding: 14px 16px;
            border-bottom: 1px solid #e9ecef;
            color: #495057;
        }
        
        #managerStatsModal .custom-table tbody tr:last-child td:first-child {
            border-radius: 0 0 0 8px;
        }
        
        #managerStatsModal .custom-table tbody tr:last-child td:last-child {
            border-radius: 0 0 8px 0;
        }
        
        /* Empty State */
        #managerStatsModal .custom-empty-state {
            text-align: center;
            padding: 48px 24px;
            color: #adb5bd;
        }
        
        #managerStatsModal .custom-empty-state i {
            font-size: 3rem;
            margin-bottom: 16px;
            opacity: 0.5;
        }
        
        #managerStatsModal .custom-empty-state p {
            margin: 0;
            font-size: 1rem;
        }
        
        /* Footer مودال */
        #managerStatsModal .custom-modal-footer {
            padding: 20px 32px;
            background: #f8f9fa;
            border-top: 1px solid #dee2e6;
            display: flex;
            justify-content: flex-end;
        }
        
        #managerStatsModal .custom-btn-close {
            background: #6c757d;
            color: #ffffff;
            border: none;
            padding: 12px 28px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.95rem;
        }
        
        #managerStatsModal .custom-btn-close:hover {
            background: #5a6268;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(108, 117, 125, 0.3);
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            #managerStatsModal .custom-modal-container {
                width: 98%;
                max-height: 95vh;
            }
            
            #managerStatsModal .custom-modal-header {
                padding: 16px 20px;
            }
            
            #managerStatsModal .custom-modal-title {
                font-size: 1.2rem;
            }
            
            #managerStatsModal .custom-modal-body {
                padding: 20px;
            }
            
            #managerStatsModal .stats-row {
                grid-template-columns: 1fr;
                gap: 16px;
            }
            
            #managerStatsModal .custom-tabs-header {
                flex-direction: column;
            }
            
            #managerStatsModal .custom-tab-btn {
                border-bottom: 1px solid #dee2e6;
            }
            
            #managerStatsModal .custom-table {
                font-size: 0.85rem;
            }
        }
        
        /* استایل‌های مودال آمار معرف - رنگ سازمانی */
        #referrerStatsModal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.6);
            z-index: 9999;
            display: none;
            backdrop-filter: blur(4px);
        }
        
        #referrerStatsModal.show {
            display: flex !important;
            align-items: center;
            justify-content: center;
        }
        
        #referrerStatsModal .custom-modal-container {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            width: 95%;
            max-width: 1200px;
            max-height: 90vh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            animation: modalSlideIn 0.3s ease-out;
        }
        
        #referrerStatsModal .custom-modal-header {
            background: linear-gradient(135deg, #1a5f7a 0%, #094251 100%);
            color: #ffffff;
            padding: 24px 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 3px solid #FFD166;
        }
        
        #referrerStatsModal .custom-modal-title {
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
            color: #ffffff;
        }
        
        #referrerStatsModal .custom-modal-title i {
            font-size: 1.3rem;
            color: #FFD166;
        }
        
        #referrerStatsModal .custom-modal-close {
            background: rgba(255, 255, 255, 0.15);
            border: 2px solid rgba(255, 255, 255, 0.3);
            color: #ffffff;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 1.2rem;
        }
        
        #referrerStatsModal .custom-modal-close:hover {
            background: rgba(255, 255, 255, 0.25);
            transform: rotate(90deg);
        }
        
        #referrerStatsModal .custom-modal-body {
            padding: 32px;
            overflow-y: auto;
            flex: 1;
            background: #f8f9fa;
        }
        
        #referrerStatsModal .stats-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 32px;
        }
        
        #referrerStatsModal .stat-info-card {
            background: #ffffff;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border-left: 4px solid #094251;
            transition: transform 0.2s ease;
        }
        
        #referrerStatsModal .stat-info-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
        }
        
        #referrerStatsModal .stat-info-card h6 {
            font-size: 0.9rem;
            font-weight: 600;
            color: #6c757d;
            margin: 0 0 16px 0;
            display: flex;
            align-items: center;
            gap: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        #referrerStatsModal .stat-info-card h6 i {
            color: #094251;
            font-size: 1.1rem;
        }
        
        #referrerStatsModal .stat-info-card p {
            margin: 12px 0;
            font-size: 0.95rem;
            color: #495057;
        }
        
        #referrerStatsModal .stat-info-card strong {
            color: #212529;
            font-weight: 600;
        }
        
        #referrerStatsModal .custom-tabs-container {
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            overflow: hidden;
        }
        
        #referrerStatsModal .custom-tabs-header {
            background: linear-gradient(135deg, #1a5f7a 0%, #094251 100%);
            padding: 16px 24px;
        }
        
        #referrerStatsModal .custom-tabs-header button {
            background: transparent;
            border: none;
            color: rgba(255, 255, 255, 0.9);
            font-weight: 600;
            font-size: 1rem;
            cursor: default;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        #referrerStatsModal .custom-tabs-header i {
            color: #FFD166;
        }
        
        #referrerStatsModal .custom-tabs-content {
            padding: 24px;
        }
        
        #referrerStatsModal .custom-modal-footer {
            padding: 20px 32px;
            background: #f8f9fa;
            border-top: 1px solid #dee2e6;
            display: flex;
            justify-content: flex-end;
        }
        
        #referrerStatsModal .custom-btn-close {
            background: #6c757d;
            color: #ffffff;
            border: none;
            padding: 12px 28px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.95rem;
        }
        
        #referrerStatsModal .custom-btn-close:hover {
            background: #5a6268;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(108, 117, 125, 0.3);
        }
        
        /* استایل برای لیست زیرمجموعه‌ها و مشتری‌ها */
        #referrerStatsModal .sub-item,
        #referrerStatsModal .customer-item {
            padding: 12px 16px;
            border-bottom: 1px solid #e9ecef;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: background 0.2s ease;
        }
        
        #referrerStatsModal .sub-item:hover,
        #referrerStatsModal .customer-item:hover {
            background: #f8f9fa;
        }
        
        #referrerStatsModal .sub-item:last-child,
        #referrerStatsModal .customer-item:last-child {
            border-bottom: none;
        }
        
        #referrerStatsModal .sub-name,
        #referrerStatsModal .customer-name {
            font-weight: 600;
            color: #094251;
            margin-bottom: 4px;
        }
        
        #referrerStatsModal .sub-phone,
        #referrerStatsModal .customer-phone {
            font-size: 0.85rem;
            color: #6c757d;
        }
        
        #referrerStatsModal .sub-sales {
            background: #FFD166;
            color: #094251;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        
        #referrerStatsModal .customer-date {
            background: #e9ecef;
            color: #495057;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        
        @media (max-width: 768px) {
            #referrerStatsModal .custom-modal-container {
                width: 98%;
                max-height: 95vh;
            }
            
            #referrerStatsModal .stats-row {
                grid-template-columns: 1fr;
                gap: 16px;
            }
        }
    </style>
</head>
<body>
    <div class="layout-wrapper">
        <?php renderSidebar('operators'); ?>
        
        <!-- محتوای اصلی -->
        <main class="content">
            <div class="page-header">
                <div class="page-header-main">
                    <h1><i class="fas fa-user-tie"></i> مدیریت منیجرها</h1>
                    <div class="content-actions" id="content-actions">
                        <!-- دکمه افزودن منیجر - فقط در تب لیست منیجرها -->
                        <button class="btn-add" id="btnAddOperator" onclick="managerTabNav.showAddManagerModal()">
                            ➕ افزودن منیجر
                        </button>
                        
                        <!-- دکمه اضافه کردن معرف - فقط در تب معرف‌های منیجرها -->
                        <button class="btn-add" id="btnAddReferrer" onclick="managerTabNav.showAddReferrerModal()" style="display: none;">
                            ➕ اضافه کردن معرف
                        </button>
                    </div>
                </div>
                <div class="manager-tabs">
                    <button class="tab active" data-section="list">
                        <i class="fas fa-list"></i> لیست منیجرها
                    </button>
                    <button class="tab" data-section="refers">
                        <i class="fas fa-user-tag"></i> معرف‌های منیجرها
                    </button>
                    <button class="tab" data-section="commission">
                        <i class="fas fa-percentage"></i> تنظیمات کمیسیون
                    </button>
                    <button class="tab" data-section="coworkers">
                        <i class="fas fa-user-friends"></i> همکاران
                    </button>
                </div>
                <div class="page-toolbar">
                    <div class="manager-search-bar global-search">
                        <form id="managerSearchForm" class="manager-search-form">
                            <div class="search-input-wrapper">
                                <i class="fas fa-search"></i>
                                <input type="text"
                                       id="managerSearchInput"
                                       name="search"
                                       class="manager-search-input"
                                       placeholder="جستجو بر اساس نام، شماره یا کد معرف">
                            </div>
                            <button type="submit" class="btn-search">
                                <i class="fas fa-search"></i> جستجو
                            </button>
                            <button type="button" id="managerSearchReset" class="btn-reset-search" disabled>
                                <i class="fas fa-times"></i> حذف فیلتر
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- محتوای اصلی -->
            <div id="manager-content"></div>
        </main>
    </div>

    <!-- مودال افزودن منیجر - نسخه Industrial‑Fantasy -->
    <div class="modal fade" id="addManagerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-md">
            <div class="modal-content manager-modal">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-user-plus"></i> افزودن منیجر جدید
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <form id="addManagerForm">
                        <div class="mb-3">
                            <label class="form-label">نام کامل *</label>
                            <input type="text" class="form-control" name="name" placeholder="مثلاً علی احمدی" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">شماره تماس *</label>
                            <input type="text" class="form-control" name="phone" placeholder="09123456789" required>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">رمز عبور *</label>
                                <input type="password" class="form-control" name="password" minlength="6" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">تایید رمز عبور *</label>
                                <input type="password" class="form-control" name="confirm_password" minlength="6" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">کد معرف (اختیاری)</label>
                            <input type="text" class="form-control" name="referral_code" placeholder="کد معرف اختصاصی منیجر">
                            <small class="text-muted">اگر خالی بگذارید، شماره تماس به عنوان کد معرف استفاده می‌شود</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">نقش کاربر</label>
                            <select class="form-select" name="role">
                                <option value="manager">منیجر</option>
                            </select>
                        </div>

                        <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                    </form>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                    <button type="button" class="btn btn-primary" onclick="managerTabNav.submitAddManager()">افزودن منیجر</button>
                </div>
            </div>
    </div>
</div>

<!-- مودال اضافه کردن معرف -->
<div class="modal fade" id="addReferrerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-user-plus"></i> اضافه کردن معرف جدید
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
            </div>
            <div class="modal-body">
                <form id="addReferrerForm">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="addRefName" class="form-label">نام معرف *</label>
                            <input type="text" class="form-control" id="addRefName" name="name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="addRefPhone" class="form-label">شماره تماس *</label>
                            <input type="text" class="form-control" id="addRefPhone" name="phone" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="addRefCode" class="form-label">کد معرف (اختیاری)</label>
                            <input type="text" class="form-control" id="addRefCode" name="referral_code" placeholder="کد معرف اختصاصی">
                            <small class="text-muted">اگر خالی بگذارید، شماره تماس استفاده می‌شود</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="addRefManager" class="form-label">منیجر مسئول (ادمین/منیجر) *</label>
<select class="form-select" id="addRefManager" name="manager_id" required>
                                <option value="">انتخاب منیجر</option>
                            </select>
                        </div>
                    </div>
                    <!-- CSRF token removed for this form -->
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                <button type="button" class="btn btn-primary" onclick="managerTabNav.submitAddReferrer()">
                    <i class="fas fa-plus"></i> اضافه کردن معرف
                </button>
            </div>
        </div>
    </div>
</div>

<!-- مودال ویرایش معرف - تک نسخه -->
<div class="modal fade" id="editReferrerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-edit"></i> ویرایش معرف
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
            </div>
            <div class="modal-body">
                <form id="editReferrerForm">
                    <input type="hidden" id="editReferrerId" name="id">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="editRefName" class="form-label">نام معرف *</label>
                            <input type="text" class="form-control" id="editRefName" name="name" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="editRefPhone" class="form-label">شماره تماس *</label>
                            <input type="text" class="form-control" id="editRefPhone" name="phone" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="editRefCode" class="form-label">کد معرف</label>
                            <input type="text" class="form-control" id="editRefCode" name="referral_code" placeholder="کد معرف اختصاصی">
                            <small class="text-muted">اگر خالی بگذارید، شماره تماس استفاده می‌شود</small>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                <button type="button" class="btn btn-primary" onclick="saveReferrerChanges()">
                    <i class="fas fa-save"></i> ذخیره تغییرات
                </button>
            </div>
        </div>
    </div>
</div>

<!-- مودال آمار معرف - طراحی سفارشی -->
<div id="referrerStatsModal">
    <div class="custom-modal-container">
        <!-- Header -->
        <div class="custom-modal-header">
            <h2 class="custom-modal-title">
                <i class="fas fa-chart-bar"></i>
                <span>آمار معرف</span>
            </h2>
            <button class="custom-modal-close" onclick="closeReferrerStatsModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <!-- Body -->
        <div class="custom-modal-body">
            <!-- کارت‌های آماری -->
            <div class="stats-row">
                <!-- اطلاعات معرف -->
                <div class="stat-info-card">
                    <h6><i class="fas fa-user"></i> اطلاعات معرف</h6>
                    <p><strong>نام:</strong> <span id="statsRefName">-</span></p>
                    <p><strong>شماره تماس:</strong> <span id="statsRefPhone">-</span></p>
                </div>
                
                <!-- آمار فروش -->
                <div class="stat-info-card">
                    <h6><i class="fas fa-shopping-cart"></i> آمار فروش</h6>
                    <p><strong>کل فروش‌ها:</strong> <span id="statsRefTotalSales" style="color: #4CAF50; font-weight: 700; font-size: 1.3rem;">0</span></p>
                    <p><strong>آخرین فروش:</strong> <span id="statsLastSale" style="color: #6c757d;">-</span></p>
                </div>
                
                <!-- زیرمجموعه‌ها -->
                <div class="stat-info-card">
                    <h6><i class="fas fa-users"></i> زیرمجموعه‌ها</h6>
                    <div id="statsSubRefs" style="max-height: 150px; overflow-y: auto;">
                        <div style="text-align: center; color: #6c757d; padding: 20px;">
                            <i class="fas fa-spinner fa-spin"></i> در حال بارگذاری...
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- لیست مشتری‌های مرتبط -->
            <div class="custom-tabs-container">
                <div class="custom-tabs-header">
                    <button class="custom-tab-btn active">
                        <i class="fas fa-user-friends"></i>
                        <span>مشتری‌های مرتبط</span>
                    </button>
                </div>
                
                <div class="custom-tabs-content">
                    <div class="custom-tab-pane active">
                        <div id="statsCustomers" style="max-height: 400px; overflow-y: auto;">
                            <div style="text-align: center; color: #6c757d; padding: 40px;">
                                <i class="fas fa-spinner fa-spin"></i> در حال بارگذاری...
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="custom-modal-footer">
            <button class="custom-btn-close" onclick="closeReferrerStatsModal()">
                <i class="fas fa-times"></i> بستن
            </button>
        </div>
    </div>
</div>

<script>
// توابع کنترل مودال آمار معرف
function closeReferrerStatsModal() {
    document.getElementById('referrerStatsModal').classList.remove('show');
}

// بستن مودال با کلیک روی overlay
document.getElementById('referrerStatsModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeReferrerStatsModal();
    }
});
</script>

<!-- مودال آمار منیجر - طراحی سفارشی -->
<div id="managerStatsModal">
    <div class="custom-modal-container">
        <!-- Header -->
        <div class="custom-modal-header">
            <h2 class="custom-modal-title">
                <i class="fas fa-chart-line"></i>
                <span>آمار منیجر</span>
            </h2>
            <button class="custom-modal-close" onclick="closeManagerStatsModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <!-- Body -->
        <div class="custom-modal-body">
            <!-- کارت‌های آماری -->
            <div class="stats-row">
                <!-- اطلاعات منیجر -->
                <div class="stat-info-card">
                    <h6><i class="fas fa-user-tie"></i> اطلاعات منیجر</h6>
                    <p><strong>نام:</strong> <span id="statsManagerName">-</span></p>
                    <p><strong>شماره تماس:</strong> <span id="statsManagerPhone">-</span></p>
                </div>
                
                <!-- آمار فروش -->
                <div class="stat-info-card">
                    <h6><i class="fas fa-chart-bar"></i> آمار فروش</h6>
                    <p>
                        <strong>فروش با واسطه معرف:</strong>
                        <span id="statsReferrerSales" style="color: #2196F3; font-weight: 600;">0</span> ریال
                    </p>
                    <p>
                        <strong>فروش مستقیم:</strong>
                        <span id="statsDirectSales" style="color: #FF9800; font-weight: 600;">0</span> ریال
                        <small style="color: #6c757d;">(<span id="statsDirectSalesCount">0</span> فاکتور)</small>
                    </p>
                    <p>
                        <strong>فروش کل:</strong>
                        <span id="statsTotalSales" style="color: #4CAF50; font-weight: 700; font-size: 1.1rem;">0</span> ریال
                    </p>
                </div>
                
                <!-- آمار معرف‌ها -->
                <div class="stat-info-card">
                    <h6><i class="fas fa-users"></i> آمار معرف‌ها</h6>
                    <p><strong>تعداد معرف‌ها:</strong> <span id="statsTotalRefs" style="font-size: 1.5rem; font-weight: 700; color: #094251;">0</span></p>
                </div>
            </div>
            
            <!-- Tabs سفارشی -->
            <div class="custom-tabs-container">
                <div class="custom-tabs-header">
                    <button class="custom-tab-btn active" onclick="switchCustomTab('referrers')">
                        <i class="fas fa-users"></i>
                        <span>لیست معرف‌ها (مرتب بر اساس فروش)</span>
                    </button>
                    <button class="custom-tab-btn" onclick="switchCustomTab('directSales')">
                        <i class="fas fa-shopping-cart"></i>
                        <span>فروش‌های مستقیم (<span id="directSalesCount">0</span>)</span>
                    </button>
                </div>
                
                <div class="custom-tabs-content">
                    <!-- تب لیست معرف‌ها -->
                    <div id="tab-referrers" class="custom-tab-pane active">
                        <table class="custom-table">
                            <thead>
                                <tr>
                                    <th>نام معرف</th>
                                    <th>شماره تماس</th>
                                    <th>تعداد فروش</th>
                                    <th>مبلغ کل</th>
                                </tr>
                            </thead>
                            <tbody id="statsRefList">
                                <tr>
                                    <td colspan="4" class="custom-empty-state">
                                        <i class="fas fa-spinner fa-spin"></i>
                                        <p>در حال بارگذاری...</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- تب فروش‌های مستقیم -->
                    <div id="tab-directSales" class="custom-tab-pane">
                        <table class="custom-table">
                            <thead>
                                <tr>
                                    <th>شماره فاکتور</th>
                                    <th>نام مشتری</th>
                                    <th>شماره تماس</th>
                                    <th>مبلغ نهایی</th>
                                    <th>تاریخ خرید</th>
                                </tr>
                            </thead>
                            <tbody id="statsDirectSalesList">
                                <tr>
                                    <td colspan="5" class="custom-empty-state">
                                        <i class="fas fa-spinner fa-spin"></i>
                                        <p>در حال بارگذاری...</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="custom-modal-footer">
            <button class="custom-btn-close" onclick="closeManagerStatsModal()">
                <i class="fas fa-times"></i> بستن
            </button>
        </div>
    </div>
</div>

<script>
// توابع کنترل مودال سفارشی
function closeManagerStatsModal() {
    document.getElementById('managerStatsModal').classList.remove('show');
}

function switchCustomTab(tabName) {
    // تغییر دکمه‌های تب
    const tabBtns = document.querySelectorAll('#managerStatsModal .custom-tab-btn');
    tabBtns.forEach(btn => btn.classList.remove('active'));
    event.currentTarget.classList.add('active');
    
    // تغییر محتوای تب
    const tabPanes = document.querySelectorAll('#managerStatsModal .custom-tab-pane');
    tabPanes.forEach(pane => pane.classList.remove('active'));
    document.getElementById('tab-' + tabName).classList.add('active');
}

// بستن مودال با کلیک روی overlay
document.getElementById('managerStatsModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeManagerStatsModal();
    }
});
</script>

    <!-- JavaScript -->
    <script src="/js/manager-admin.js"></script>
    <script>
        // تابع سراسری برای ذخیره تغییرات معرف
        async function saveReferrerChanges() {
            const id = document.getElementById('editReferrerId').value;
            const name = document.getElementById('editRefName').value;
            const phone = document.getElementById('editRefPhone').value;
            const referralCode = document.getElementById('editRefCode').value;
            
            try {
                const form = new FormData();
                form.append('id', id);
                form.append('name', name);
                form.append('phone', phone);
                form.append('referral_code', referralCode);
                
                const csrfToken = window.csrf_token || '';
                
                const res = await fetch('/Manager/admin/ajax/update_referrer.php', { 
                    method: 'POST', 
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    credentials: 'same-origin',
                    body: form 
                });
                
                const json = await res.json();
                
                if (json && json.success) {
                    const modalEl = document.getElementById('editReferrerModal');
                    const modal = bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                    
                    // نمایش پیام موفقیت
                    if (window.managerTabNav) {
                        window.managerTabNav.loadContent('refers');
                        window.managerTabNav.showAlert('success', 'تغییرات با موفقیت ذخیره شد');
                    } else {
                        alert('✅ تغییرات با موفقیت ذخیره شد');
                        location.reload();
                    }
                } else {
                    alert('❌ خطا: ' + (json.message || 'خطا در ذخیره تغییرات'));
                }
            } catch (err) {
                console.error(err);
                alert('❌ خطا در ذخیره تغییرات');
            }
        }
    </script>
    <script>
        // مدیریت سایدبار موبایل
        function toggleSidebar() {
            const sidebar = document.querySelector('.sidebar');
            sidebar.classList.toggle('show');
        }
        
        // بستن سایدبار هنگام کلیک روی محتوا در موبایل
        document.addEventListener('click', function(e) {
            if (window.innerWidth <= 768) {
                const sidebar = document.querySelector('.sidebar');
                const content = document.querySelector('.content');
                if (!sidebar.contains(e.target) && sidebar.classList.contains('show')) {
                    sidebar.classList.remove('show');
                }
            }
        });
    </script>
</body>
</html>

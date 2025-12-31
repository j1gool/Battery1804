<?php
/**
 * صفحه تسویه حساب - نسخه جدید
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
    <link rel="stylesheet" href="/assets/fontawesome/css/all.min.css">
    
    <!-- CSS -->
    <link href="/css/style.css" rel="stylesheet">
    <link href="/css/sidebar-styles.css" rel="stylesheet">
    <link href="/css/settlement.css" rel="stylesheet">
    <link href="/css/space-optimization.css" rel="stylesheet">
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
        }

        /* Modern Notification Styles */
        .notification-container {
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 9999;
            display: flex;
            flex-direction: column;
            gap: 12px;
            max-width: 400px;
        }

        .modern-notification {
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 8px 24px rgba(9, 66, 81, 0.15);
            padding: 16px 20px;
            display: flex;
            align-items: center;
            gap: 14px;
            border-right: 4px solid;
            animation: slideInLeft 0.3s ease-out;
            position: relative;
            overflow: hidden;
        }

        .modern-notification::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 4px;
            height: 100%;
            background: currentColor;
        }

        @keyframes slideInLeft {
            from {
                transform: translateX(-100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        @keyframes slideOutLeft {
            from {
                transform: translateX(0);
                opacity: 1;
            }
            to {
                transform: translateX(-100%);
                opacity: 0;
            }
        }

        .modern-notification.hiding {
            animation: slideOutLeft 0.3s ease-out forwards;
        }

        .modern-notification.success {
            border-right-color: #2563eb;
            background: linear-gradient(135deg, #ffffff 0%, #eff6ff 100%);
        }

        .modern-notification.error {
            border-right-color: #dc2626;
            background: linear-gradient(135deg, #ffffff 0%, #fef2f2 100%);
        }

        .modern-notification.info {
            border-right-color: #0284c7;
            background: linear-gradient(135deg, #ffffff 0%, #f0f9ff 100%);
        }

        .notification-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            flex-shrink: 0;
        }

        .modern-notification.success .notification-icon {
            background: #2563eb;
            color: #ffffff;
        }

        .modern-notification.error .notification-icon {
            background: #dc2626;
            color: #ffffff;
        }

        .modern-notification.info .notification-icon {
            background: #0284c7;
            color: #ffffff;
        }

        .notification-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .notification-message {
            font-size: 14px;
            font-weight: 500;
            color: #1e293b;
            line-height: 1.5;
        }

        .notification-close {
            background: none;
            border: none;
            color: #64748b;
            font-size: 18px;
            cursor: pointer;
            padding: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: color 0.2s;
            flex-shrink: 0;
        }

        .notification-close:hover {
            color: #1e293b;
        }

        /* Custom Modal Styles */
        .custom-modal .modal-content {
            border-radius: 16px;
            border: none;
            box-shadow: 0 12px 40px rgba(9, 66, 81, 0.2);
            overflow: hidden;
        }

        .custom-modal .modal-header {
            background: linear-gradient(135deg, #2563eb 0%, #1e40af 100%);
            color: #ffffff;
            border-bottom: none;
            padding: 20px 24px;
        }

        .custom-modal .modal-header .modal-title {
            font-weight: 600;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .custom-modal .modal-header .modal-title i {
            font-size: 20px;
        }

        .custom-modal .modal-header .btn-close {
            filter: brightness(0) invert(1);
            opacity: 0.9;
        }

        .custom-modal .modal-header .btn-close:hover {
            opacity: 1;
        }

        .custom-modal .modal-body {
            padding: 24px;
            background: #ffffff;
        }

        .custom-modal .modal-footer {
            border-top: 1px solid #e5e7eb;
            padding: 16px 24px;
            background: #f9fafb;
        }

        .custom-modal .form-label {
            font-weight: 500;
            color: #1e293b;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .custom-modal .form-control {
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 14px;
            transition: all 0.2s;
        }

        .custom-modal .form-control:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .custom-modal .btn-primary {
            background: linear-gradient(135deg, #2563eb 0%, #1e40af 100%);
            border: none;
            border-radius: 8px;
            padding: 10px 24px;
            font-weight: 500;
            transition: all 0.2s;
        }

        .custom-modal .btn-primary:hover {
            background: linear-gradient(135deg, #1e40af 0%, #1e3a8a 100%);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }

        .custom-modal .btn-secondary {
            background: #f1f5f9;
            color: #475569;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 24px;
            font-weight: 500;
            transition: all 0.2s;
        }

        .custom-modal .btn-secondary:hover {
            background: #e2e8f0;
            border-color: #cbd5e1;
        }

        .custom-modal .info-text {
            color: #64748b;
            font-size: 13px;
            margin-top: 8px;
        }

        .custom-modal .confirm-message {
            font-size: 15px;
            color: #1e293b;
            line-height: 1.6;
            padding: 12px;
            background: #f8fafc;
            border-radius: 8px;
            border-right: 4px solid #2563eb;
            margin-bottom: 10px;
        }
        
        /* استایل برای جدول آخرین فروش‌ها */
        .info-card {
            margin-top: 20px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 1px solid #e9ecef;
        }
        
        .info-card h6 {
            color: var(--primary-color);
            font-weight: 600;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--accent-color);
        }
        
        .info-card .table-sm {
            font-size: 0.9rem;
            background: white;
            border-radius: 6px;
            overflow: hidden;
        }
        
        .info-card .table-sm thead {
            background: linear-gradient(135deg, var(--primary-color) 0%, #0a4a5a 100%);
            color: white;
        }
        
        .info-card .table-sm thead th {
            padding: 10px;
            font-weight: 600;
            border: none;
        }
        
        .info-card .table-sm tbody tr {
            transition: background 0.2s;
        }
        
        .info-card .table-sm tbody tr:hover {
            background: rgba(9, 66, 81, 0.05);
        }
        
        .info-card .table-sm tbody td {
            padding: 10px;
            vertical-align: middle;
            border-top: 1px solid #e9ecef;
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
        
        /* استایل‌های مودال سفارشی جزئیات کاربر */
        #userDetailsModal {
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
        
        #userDetailsModal.show {
            display: flex !important;
            align-items: center;
            justify-content: center;
        }
        
        #userDetailsModal .custom-modal-container {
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
        
        #userDetailsModal .custom-modal-header {
            background: linear-gradient(135deg, #1a5f7a 0%, #094251 100%);
            color: #ffffff;
            padding: 24px 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 3px solid #FFD166;
        }
        
        #userDetailsModal .custom-modal-title {
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
            color: #ffffff;
        }
        
        #userDetailsModal .custom-modal-title i {
            font-size: 1.3rem;
            color: #FFD166;
        }
        
        #userDetailsModal .custom-modal-close {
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
        
        #userDetailsModal .custom-modal-close:hover {
            background: rgba(255, 255, 255, 0.25);
            transform: rotate(90deg);
        }
        
        #userDetailsModal .custom-modal-body {
            padding: 32px;
            overflow-y: auto;
            flex: 1;
            background: #f8f9fa;
        }
        
        #userDetailsModal .stats-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 32px;
        }
        
        #userDetailsModal .stat-info-card {
            background: #ffffff;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border-left: 4px solid #094251;
            transition: transform 0.2s ease;
        }
        
        #userDetailsModal .stat-info-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
        }
        
        #userDetailsModal .stat-info-card h6 {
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
        
        #userDetailsModal .stat-info-card h6 i {
            color: #094251;
            font-size: 1.1rem;
        }
        
        #userDetailsModal .stat-info-card p {
            margin: 12px 0;
            font-size: 0.95rem;
            color: #495057;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        #userDetailsModal .stat-info-card strong {
            color: #212529;
            font-weight: 600;
        }
        
        #userDetailsModal .custom-tabs-container {
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            overflow: hidden;
        }
        
        #userDetailsModal .custom-tabs-header {
            display: flex;
            background: #f1f3f5;
            border-bottom: 2px solid #dee2e6;
        }
        
        #userDetailsModal .custom-tab-btn {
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
        }
        
        #userDetailsModal .custom-tab-btn:hover {
            background: rgba(9, 66, 81, 0.05);
            color: #094251;
        }
        
        #userDetailsModal .custom-tab-btn.active {
            background: #ffffff;
            color: #094251;
            border-bottom: 3px solid #FFD166;
        }
        
        #userDetailsModal .custom-tab-btn i {
            font-size: 1.1rem;
        }
        
        #userDetailsModal .custom-tabs-content {
            padding: 24px;
        }
        
        #userDetailsModal .custom-tab-pane {
            display: none;
        }
        
        #userDetailsModal .custom-tab-pane.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        #userDetailsModal .custom-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 0.9rem;
        }
        
        #userDetailsModal .custom-table thead {
            background: linear-gradient(135deg, #1a5f7a 0%, #094251 100%);
        }
        
        #userDetailsModal .custom-table thead th {
            padding: 14px 16px;
            text-align: right;
            font-weight: 600;
            color: #FFD166;
            border: none;
            font-size: 0.9rem;
        }
        
        #userDetailsModal .custom-table thead th:first-child {
            border-radius: 8px 0 0 0;
        }
        
        #userDetailsModal .custom-table thead th:last-child {
            border-radius: 0 8px 0 0;
        }
        
        #userDetailsModal .custom-table tbody tr {
            background: #ffffff;
            transition: all 0.2s ease;
        }
        
        #userDetailsModal .custom-table tbody tr:hover {
            background: #f8f9fa;
            transform: scale(1.01);
        }
        
        #userDetailsModal .custom-table tbody td {
            padding: 14px 16px;
            border-bottom: 1px solid #e9ecef;
            color: #495057;
        }
        
        #userDetailsModal .custom-modal-footer {
            padding: 20px 32px;
            background: #f8f9fa;
            border-top: 1px solid #dee2e6;
            display: flex;
            justify-content: flex-end;
        }
        
        #userDetailsModal .custom-btn-close {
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
        
        #userDetailsModal .custom-btn-close:hover {
            background: #5a6268;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(108, 117, 125, 0.3);
        }
        
        @media (max-width: 768px) {
            #userDetailsModal .custom-modal-container {
                width: 98%;
                max-height: 95vh;
            }
            
            #userDetailsModal .stats-row {
                grid-template-columns: 1fr;
                gap: 16px;
            }
            
            #userDetailsModal .custom-table {
                font-size: 0.85rem;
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
                        <!-- Notifications Container -->
                        <div id="settlementNotifications" class="notification-container"></div>
                        
                        <!-- Summary Cards -->
                        <div class="settlement-stats">
                            <div class="stat-card">
                                <div class="stat-number" id="totalBalance">0</div>
                                <div class="stat-label">مجموع کمیسیون قابل تسویه (ریال)</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-number" id="totalPendingSales">0</div>
                                <div class="stat-label">تعداد فروش در انتظار</div>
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
                                        <th>تعداد فروش کل</th>
                                        <th>مجموع فروش (ریال)</th>
                                        <th>پیشنهاد تسویه</th>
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
        </main>
    </div>

    <!-- User Details Modal - طراحی سفارشی -->
    <div id="userDetailsModal">
        <div class="custom-modal-container">
            <!-- Header -->
            <div class="custom-modal-header">
                <h2 class="custom-modal-title">
                    <i class="fas fa-user-circle"></i>
                    <span id="userDetailsTitle">جزئیات کاربر</span>
                </h2>
                <button class="custom-modal-close" onclick="closeUserDetailsModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <!-- Body -->
            <div class="custom-modal-body" id="userDetailsContent">
                <div style="text-align: center; padding: 60px;">
                    <i class="fas fa-spinner fa-spin" style="font-size: 3rem; color: #094251;"></i>
                    <p style="margin-top: 20px; color: #6c757d;">در حال بارگذاری...</p>
                </div>
            </div>
            
            <!-- Footer -->
            <div class="custom-modal-footer">
                <button class="custom-btn-close" onclick="closeUserDetailsModal()">
                    <i class="fas fa-times"></i> بستن
                </button>
            </div>
        </div>
    </div>
    
    <script>
    // توابع کنترل مودال جزئیات کاربر
    function closeUserDetailsModal() {
        document.getElementById('userDetailsModal').classList.remove('show');
    }
    
    function switchUserDetailsTab(tabName) {
        // تغییر دکمه‌های تب
        const tabBtns = document.querySelectorAll('#userDetailsModal .custom-tab-btn');
        tabBtns.forEach(btn => btn.classList.remove('active'));
        event.currentTarget.classList.add('active');
        
        // تغییر محتوای تب
        const tabPanes = document.querySelectorAll('#userDetailsModal .custom-tab-pane');
        tabPanes.forEach(pane => pane.classList.remove('active'));
        const targetPane = document.getElementById('userTab-' + tabName);
        if (targetPane) {
            targetPane.classList.add('active');
        }
    }
    
    // بستن مودال با کلیک روی overlay
    document.getElementById('userDetailsModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeUserDetailsModal();
        }
    });
    </script>

    <!-- Modal برای وارد کردن تعداد فروش -->
    <div class="modal fade custom-modal" id="settleCountModal" tabindex="-1" aria-labelledby="settleCountModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="settleCountModalLabel">
                        <i class="fas fa-calculator"></i>
                        تعداد فروش برای تسویه
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="settleCountInput" class="form-label">تعداد فروش مورد نظر</label>
                        <input type="number" class="form-control" id="settleCountInput" min="1" placeholder="تعداد را وارد کنید">
                        <div class="info-text" id="settleCountInfo"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                    <button type="button" class="btn btn-primary" id="settleCountConfirmBtn">
                        <i class="fas fa-check"></i> ادامه
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal برای تایید تسویه -->
    <div class="modal fade custom-modal" id="settleConfirmModal" tabindex="-1" aria-labelledby="settleConfirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="settleConfirmModalLabel">
                        <i class="fas fa-check-circle"></i>
                        تایید تسویه حساب
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="confirm-message" id="settleConfirmMessage"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                    <button type="button" class="btn btn-primary" id="settleConfirmBtn">
                        <i class="fas fa-check"></i> تایید و ادامه
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal برای یادداشت -->
    <div class="modal fade custom-modal" id="settleNoteModal" tabindex="-1" aria-labelledby="settleNoteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="settleNoteModalLabel">
                        <i class="fas fa-sticky-note"></i>
                        یادداشت (اختیاری)
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="settleNoteInput" class="form-label">یادداشت</label>
                        <textarea class="form-control" id="settleNoteInput" rows="3" placeholder="یادداشت خود را وارد کنید..."></textarea>
                        <div class="info-text">این فیلد اختیاری است و می‌توانید آن را خالی بگذارید.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                    <button type="button" class="btn btn-primary" id="settleNoteConfirmBtn">
                        <i class="fas fa-check"></i> تایید و ارسال
                    </button>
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
            $.get('/admin/ajax/get_settlement_data.php', function(res) {
                if (res.success && res.data) {
                    // بروزرسانی کارت‌های خلاصه
                    $('#totalBalance').text(numberFormat(res.data.stats.total_balance));
                    $('#totalPendingSales').text(numberFormat(res.data.stats.total_pending_sales || 0));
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
                                <td>
                                    <div class="fw-bold">${numberFormat(user.lifetime_sales_count || 0)} نفر</div>
                                </td>
                                <td class="balance-amount">${numberFormat(user.total_sales || 0)}</td>
                                <td>${numberFormat(user.default_settle_count || user.pending_sales_count || 0)}</td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn btn-info btn-sm" onclick="viewUserDetails(${user.id})">
                                            <i class="fas fa-eye"></i> جزئیات
                                        </button>
                                        <button class="btn btn-success btn-sm" onclick="settleUser(${user.id}, '${user.name}', ${(typeof user.wallet_balance !== 'undefined' ? user.wallet_balance : (user.balance || 0))}, ${user.pending_sales_count || 0}, ${user.default_settle_count || 0})">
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
            // نمایش مودال سفارشی
            const modal = document.getElementById('userDetailsModal');
            modal.classList.add('show');
            
            $('#userDetailsContent').html(`
                <div style="text-align: center; padding: 60px;">
                    <i class="fas fa-spinner fa-spin" style="font-size: 3rem; color: #094251;"></i>
                    <p style="margin-top: 20px; color: #6c757d;">در حال بارگذاری...</p>
                </div>
            `);
            
            $.get('/admin/ajax/get_user_settlement_details.php', {
                user_id: userId
            }, function(res) {
                if (res.success && res.data) {
                    const data = res.data;
                    const user = data.user || res.data;
                    // آپدیت عنوان مودال
                    $('#userDetailsTitle').text('جزئیات کاربر: ' + user.name);
                    
                    const hasReferrerSales = data.referrer_sales && data.referrer_sales.length > 0;
                    const hasDirectSales = data.direct_sales && data.direct_sales.length > 0;
                    const hasSales = hasReferrerSales || hasDirectSales;
                    
                    $('#userDetailsContent').html(`
                        <!-- کارت‌های آماری -->
                        <div class="stats-row">
                            <!-- اطلاعات کاربر -->
                            <div class="stat-info-card">
                                <h6><i class="fas fa-user"></i> اطلاعات کاربر</h6>
                                <p><strong>نام:</strong> ${user.name}</p>
                                <p><strong>شماره تماس:</strong> ${user.phone || '---'}</p>
                                <p><strong>نقش:</strong> <span style="background: #094251; color: #FFD166; padding: 4px 12px; border-radius: 12px; font-size: 0.85rem; font-weight: 600;">${user.role === 'manager' ? 'منیجر' : 'معرف'}</span></p>
                                <p><strong>آخرین تسویه:</strong> <span style="color: #6c757d;">${user.last_settlement_at || 'هیچ‌گاه'}</span></p>
                            </div>
                            
                            <!-- اطلاعات مالی -->
                            <div class="stat-info-card">
                                <h6><i class="fas fa-wallet"></i> اطلاعات مالی</h6>
                                <p><strong>موجودی فعلی:</strong> <span style="color: #4CAF50; font-weight: 700; font-size: 1.2rem;">${numberFormat(user.balance)} ریال</span></p>
                                <p><strong>میانگین هر تسویه:</strong> ${numberFormat(user.average_sale_amount || 0)} ریال</p>
                                <p><strong>مجموع فروش:</strong> ${numberFormat(user.total_sales || 0)} ریال</p>
                                <p><strong>کمیسیون:</strong> ${numberFormat(user.commission_amount || 0)} ریال</p>
                            </div>
                            
                            <!-- آمار فروش -->
                            <div class="stat-info-card">
                                <h6><i class="fas fa-chart-bar"></i> آمار فروش (تسویه نشده)</h6>
                                <p><strong>در انتظار تسویه:</strong> <span style="color: #FF9800; font-weight: 700; font-size: 1.3rem;">${numberFormat(user.pending_sales_count || 0)}</span> نفر</p>
                                <p><strong>کل فروش:</strong> ${numberFormat(user.lifetime_sales_count || 0)} نفر</p>
                                <p><strong>پیشنهاد تسویه:</strong> ${numberFormat(user.default_settle_count || 0)} نفر</p>
                                ${user.role === 'manager' ? `<p><strong>تعداد معرف‌ها:</strong> ${user.referrers_count || 0}</p>` : ''}
                            </div>
                        </div>
                        
                        ${hasSales ? `
                        <!-- Tabs سفارشی برای فروش‌ها -->
                        <div class="custom-tabs-container">
                            <div class="custom-tabs-header">
                                ${hasReferrerSales ? `
                                <button class="custom-tab-btn active" onclick="switchUserDetailsTab('referrerSales')">
                                    <i class="fas fa-users"></i>
                                    <span>فروش با واسطه معرف (${data.stats.referrer_sales_count || 0})</span>
                                </button>
                                ` : ''}
                                ${hasDirectSales ? `
                                <button class="custom-tab-btn ${!hasReferrerSales ? 'active' : ''}" onclick="switchUserDetailsTab('directSales')">
                                    <i class="fas fa-shopping-cart"></i>
                                    <span>فروش‌های مستقیم (${data.stats.direct_sales_count || 0})</span>
                                </button>
                                ` : ''}
                            </div>
                            
                            <div class="custom-tabs-content">
                                ${hasReferrerSales ? `
                                <div id="userTab-referrerSales" class="custom-tab-pane active">
                                    <table class="custom-table">
                                        <thead>
                                            <tr>
                                                <th>شماره فاکتور</th>
                                                <th>مشتری</th>
                                                <th>معرف</th>
                                                <th>مبلغ نهایی</th>
                                                <th>تاریخ</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            ${data.referrer_sales.map(sale => `
                                                <tr>
                                                    <td><strong style="color: #094251;">#${sale.invoice_number || sale.id}</strong></td>
                                                    <td>
                                                        <div style="font-weight: 500;">${sale.customer_name || 'نامشخص'}</div>
                                                        ${sale.customer_phone ? `<small style="color: #6c757d;">${sale.customer_phone}</small>` : ''}
                                                    </td>
                                                    <td style="color: #2196F3;">${sale.referrer_name_raw || '-'}</td>
                                                    <td style="font-weight: 700; color: #4CAF50; font-size: 1.05rem;">${numberFormat(sale.final_amount || 0)} ریال</td>
                                                    <td style="color: #6c757d; direction: ltr; text-align: right;">${sale.created_at_jalali}</td>
                                                </tr>
                                            `).join('')}
                                        </tbody>
                                    </table>
                                </div>
                                ` : ''}
                                
                                ${hasDirectSales ? `
                                <div id="userTab-directSales" class="custom-tab-pane ${!hasReferrerSales ? 'active' : ''}">
                                    <table class="custom-table">
                                        <thead>
                                            <tr>
                                                <th>شماره فاکتور</th>
                                                <th>مشتری</th>
                                                <th>شماره تماس</th>
                                                <th>مبلغ نهایی</th>
                                                <th>تاریخ</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            ${data.direct_sales.map(sale => `
                                                <tr>
                                                    <td><strong style="color: #094251;">#${sale.invoice_number || sale.id}</strong></td>
                                                    <td style="font-weight: 500;">${sale.customer_name || 'نامشخص'}</td>
                                                    <td style="color: #6c757d;">${sale.customer_phone || '-'}</td>
                                                    <td style="font-weight: 700; color: #4CAF50; font-size: 1.05rem;">${numberFormat(sale.final_amount || 0)} ریال</td>
                                                    <td style="color: #6c757d; direction: ltr; text-align: right;">${sale.purchase_date_jalali || sale.created_at_jalali}</td>
                                                </tr>
                                            `).join('')}
                                        </tbody>
                                    </table>
                                </div>
                                ` : ''}
                            </div>
                        </div>
                        ` : `
                        <div style="text-align: center; padding: 60px; color: #6c757d;">
                            <i class="fas fa-inbox" style="font-size: 3rem; opacity: 0.5;"></i>
                            <p style="margin-top: 16px; font-size: 1.1rem;">هیچ فروش تسویه نشده‌ای یافت نشد</p>
                        </div>
                        `}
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

        // متغیرهای سراسری برای ذخیره اطلاعات تسویه
        let currentSettleData = {
            userId: null,
            userName: '',
            balance: 0,
            pendingCount: 0,
            settleCount: 0,
            estimatedAmount: 0
        };

        function settleUser(userId, userName, balance, pendingCount, suggestedCount) {
            if (!pendingCount || pendingCount <= 0) {
                showNotification('این کاربر فروش در انتظار برای تسویه ندارد.', 'error');
                return;
            }
            
            // ذخیره اطلاعات در متغیر سراسری
            currentSettleData.userId = userId;
            currentSettleData.userName = userName;
            currentSettleData.balance = balance;
            currentSettleData.pendingCount = pendingCount;
            
            const defaultCount = suggestedCount && suggestedCount > 0 ? suggestedCount : pendingCount;
            
            // نمایش مودال تعداد فروش
            $('#settleCountInput').val(defaultCount);
            $('#settleCountInfo').html(`در انتظار: <strong>${numberFormat(pendingCount)}</strong> فروش`);
            $('#settleCountModal').modal('show');
            
            // فوکوس روی input
            setTimeout(() => {
                $('#settleCountInput').focus().select();
            }, 300);
        }

        // مدیریت مودال تعداد فروش
        $('#settleCountConfirmBtn').on('click', function() {
            const countInput = $('#settleCountInput').val();
            if (!countInput || countInput.trim() === '') {
                showNotification('لطفاً تعداد فروش را وارد کنید.', 'error');
                return;
            }
            
            const settleCount = parseInt(countInput, 10);
            if (isNaN(settleCount) || settleCount <= 0) {
                showNotification('تعداد وارد شده معتبر نیست.', 'error');
                return;
            }
            
            if (settleCount > currentSettleData.pendingCount) {
                showNotification('تعداد وارد شده بیشتر از فروش‌های در انتظار است.', 'error');
                return;
            }
            
            currentSettleData.settleCount = settleCount;
            currentSettleData.estimatedAmount = currentSettleData.pendingCount > 0 ? 
                Math.round((currentSettleData.balance / currentSettleData.pendingCount) * settleCount) : 0;
            
            // بستن مودال تعداد و نمایش مودال تایید
            $('#settleCountModal').modal('hide');
            setTimeout(() => {
                showConfirmModal();
            }, 300);
        });

        // مدیریت Enter در input تعداد
        $('#settleCountInput').on('keypress', function(e) {
            if (e.which === 13) {
                $('#settleCountConfirmBtn').click();
            }
        });

        // نمایش مودال تایید
        function showConfirmModal() {
            const message = `آیا از تسویه <strong>${numberFormat(currentSettleData.settleCount)}</strong> فروش 
                (تقریباً <strong>${numberFormat(currentSettleData.estimatedAmount)}</strong> ریال) 
                برای <strong>${currentSettleData.userName}</strong> مطمئن هستید؟`;
            
            $('#settleConfirmMessage').html(message);
            $('#settleConfirmModal').modal('show');
        }

        // مدیریت مودال تایید
        $('#settleConfirmBtn').on('click', function() {
            $('#settleConfirmModal').modal('hide');
            setTimeout(() => {
                showNoteModal();
            }, 300);
        });

        // نمایش مودال یادداشت
        function showNoteModal() {
            $('#settleNoteInput').val('تسویه حساب انجام شد');
            $('#settleNoteModal').modal('show');
            
            setTimeout(() => {
                $('#settleNoteInput').focus().select();
            }, 300);
        }

        // مدیریت مودال یادداشت
        $('#settleNoteConfirmBtn').on('click', function() {
            const note = $('#settleNoteInput').val() || '';
            
            $('#settleNoteModal').modal('hide');
            showNotification('در حال پردازش تسویه حساب...', 'info');
            
            // ارسال درخواست تسویه
            $.post('/admin/ajax/process_settlement.php', {
                user_id: currentSettleData.userId,
                settle_count: currentSettleData.settleCount,
                note: note,
                csrf_token: window.csrf_token
            }, function(res) {
                if (res.success) {
                    showNotification(`تسویه ${currentSettleData.settleCount} فروش برای ${currentSettleData.userName} ثبت شد`, 'success');
                    loadSettlementData();
                    
                    if ($('#tab-history').hasClass('active')) {
                        allHistoryData = [];
                        loadSettlementHistory();
                    }
                } else {
                    showNotification('خطا: ' + (res.error || 'خطای نامشخص'), 'error');
                }
            }, 'json').fail(function() {
                showNotification('خطا در اتصال به سرور', 'error');
            });
        });

        // مدیریت Enter در textarea یادداشت
        $('#settleNoteInput').on('keydown', function(e) {
            if (e.which === 13 && e.ctrlKey) {
                $('#settleNoteConfirmBtn').click();
            }
        });

        // ریست کردن مودال‌ها هنگام بستن
        $('#settleCountModal, #settleConfirmModal, #settleNoteModal').on('hidden.bs.modal', function() {
            if ($(this).attr('id') === 'settleNoteModal') {
                // اگر مودال یادداشت بسته شد، همه چیز را ریست کن
                currentSettleData = {
                    userId: null,
                    userName: '',
                    balance: 0,
                    pendingCount: 0,
                    settleCount: 0,
                    estimatedAmount: 0
                };
            }
        });

        function showNotification(message, type) {
            // تعیین آیکون و کلاس بر اساس نوع
            let iconClass = 'fa-info-circle';
            let notificationType = 'info';
            
            if (type === 'success') {
                iconClass = 'fa-check-circle';
                notificationType = 'success';
            } else if (type === 'error') {
                iconClass = 'fa-exclamation-triangle';
                notificationType = 'error';
            } else {
                iconClass = 'fa-info-circle';
                notificationType = 'info';
            }
            
            // ایجاد نوتیفیکیشن
            const notificationId = 'notif_' + Date.now();
            const notification = $(`
                <div id="${notificationId}" class="modern-notification ${notificationType}">
                    <div class="notification-icon">
                        <i class="fas ${iconClass}"></i>
                    </div>
                    <div class="notification-content">
                        <div class="notification-message">${message}</div>
                    </div>
                    <button type="button" class="notification-close" onclick="closeNotification('${notificationId}')">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `);
            
            // اضافه کردن به container
            $('#settlementNotifications').append(notification);
            
            // حذف خودکار بعد از 5 ثانیه
            setTimeout(() => {
                closeNotification(notificationId);
            }, 5000);
        }

        function closeNotification(notificationId) {
            const notification = $('#' + notificationId);
            if (notification.length) {
                notification.addClass('hiding');
                setTimeout(() => {
                    notification.remove();
                }, 300);
            }
        }

        function numberFormat(num) {
            return new Intl.NumberFormat('fa-IR').format(num || 0);
        }

        function loadSettlementHistory() {
            $.get('/admin/ajax/get_settlement_history.php', function(res) {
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
                                <th>تعداد فروش</th>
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
                                    <td>${settlement.settled_sales_count || 0}</td>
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

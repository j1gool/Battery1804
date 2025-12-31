<?php
/**
 * صفحه خریدها - نمایش تمام فاکتورها
 * شامل فاکتورهای اضافه شده از سیستم پیک با حاشیه نارنجی
 */
require_once 'config.php';
require_once 'admin/includes/sidebar.php';
require_once __DIR__ . '/services/CustomerItemService.php';

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی
if (!isLoggedIn()) {
    redirect('login.php');
}

// بررسی رول کاربر - منیجرها نباید به این صفحه دسترسی داشته باشند
if (isset($_SESSION['role']) && $_SESSION['role'] === 'manager') {
    redirect('Manager/manager/commission.php');
}

$db = Database::getInstance();
$pageTitle = 'خریدها';

// دریافت پارامترهای جستجو و فیلتر
$searchQuery = isset($_GET['search']) ? Utils::sanitize($_GET['search']) : '';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// ساخت کوئری
$whereConditions = [];
$searchParams = [];

if (!empty($searchQuery)) {
    $whereConditions[] = "(c.name LIKE :search1 OR c.phone LIKE :search2 OR c.national_id LIKE :search3 OR c.invoice_number LIKE :search4 OR ci.item_name LIKE :search5)";
    $searchParams['search1'] = '%' . $searchQuery . '%';
    $searchParams['search2'] = '%' . $searchQuery . '%';
    $searchParams['search3'] = '%' . $searchQuery . '%';
    $searchParams['search4'] = '%' . $searchQuery . '%';
    $searchParams['search5'] = '%' . $searchQuery . '%';
}

$whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// تعداد کل رکوردها
$baseFromClause = "FROM customers c LEFT JOIN customer_items ci ON ci.customer_id = c.id";
$countQuery = "SELECT COUNT(*) as total $baseFromClause $whereClause";
// Only pass params if there's a WHERE clause
$countParams = !empty($whereClause) ? $searchParams : [];
$db->query($countQuery, $countParams);
$totalRecords = $db->getOne()['total'] ?? 0;
$totalPages = ceil($totalRecords / $perPage);

// دریافت داده‌ها
// For LIMIT and OFFSET, use integer values directly (safer for PDO)
$limitValue = (int)$perPage;
$offsetValue = (int)$offset;

$query = "SELECT 
    c.id, c.name, c.phone, c.national_id, c.address, 
    c.invoice_number, c.purchase_date, c.warranty_date,
    c.total_amount, c.discount_amount, c.payment_cash, c.payment_card, c.payment_check, c.payment_credit,
    c.new_battery_ampere, c.new_battery_type, c.battery_serial_number,
    c.used_battery_received, c.used_battery_ampere, c.used_battery_type, c.used_battery_desc,
    c.referrer_name, c.notes, c.courier_name, c.created_at,
    ci.id AS item_id, ci.item_name, ci.quantity AS item_quantity, ci.price AS item_price,
    ci.ampere AS item_ampere, ci.warranty_date AS item_warranty_date, ci.serial_number AS item_serial_number
FROM customers c
LEFT JOIN customer_items ci ON ci.customer_id = c.id
$whereClause
ORDER BY c.created_at DESC, c.purchase_date DESC, ci.id ASC
LIMIT $limitValue OFFSET $offsetValue";

// Create separate params array for the main query (only search params, no LIMIT/OFFSET)
$queryParams = !empty($whereClause) ? $searchParams : [];

$db->query($query, $queryParams);
$purchases = $db->getAll() ?: [];

// بررسی اینکه کدام خریدها از پیک آمده‌اند (بر اساس notes)
foreach ($purchases as &$purchase) {
    $itemPrice = (int)($purchase['item_price'] ?? 0);
    $itemQty = max(1, (int)($purchase['item_quantity'] ?? 1));
    $purchase['item_total_amount'] = $itemPrice * $itemQty;

    $purchase['is_from_peik'] = (strpos($purchase['notes'] ?? '', 'سفارش از سیستم پیک') !== false);
    $purchase['peik_order_id'] = null;
    if ($purchase['is_from_peik'] && preg_match('/کد سفارش: (\d+)/', $purchase['notes'] ?? '', $matches)) {
        $purchase['peik_order_id'] = $matches[1];
    }
}
unset($purchase);

?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> - سیستم مشتریان</title>
    
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Vazir:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/toastify-js/src/toastify.min.css">
    
    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- CSS -->
    <link href="/css/style.css" rel="stylesheet">
    <link href="/css/sidebar-styles.css" rel="stylesheet">
    
    <style>
        .purchases-container {
            padding: 20px;
            max-width: 95%;
            margin: 0 auto;
            position: relative;
            z-index: 1;
        }
        
        /* Ensure no overlays block interactions */
        .purchases-container * {
            pointer-events: auto;
        }
        
        .stats-summary {
            pointer-events: auto;
            position: relative;
            z-index: 1;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }
        
        @media (min-width: 1920px) {
            .stats-summary {
                gap: 30px;
            }
        }
        
        @media (min-width: 768px) and (max-width: 1023px) {
            .stats-summary {
                grid-template-columns: repeat(3, 1fr);
                gap: 15px;
            }
        }
        
        .purchases-list {
            position: relative;
            z-index: 1;
        }
        
        .table-responsive-wrapper {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            width: 100%;
        }
        
        @media (min-width: 1024px) {
            .table-responsive-wrapper {
                overflow-x: visible;
            }
        }
        
        .purchases-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e0e0e0;
        }
        
        .purchases-header h1 {
            font-size: 28px;
            color: #333;
            margin: 0;
        }

        
        .search-box {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 20px;
            width: 100%;
        }
        
        .search-box input {
            flex: 1;
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            height: 40px;
            box-sizing: border-box;
        }
        
        .search-box button {
            padding: 10px 20px;
            background: #007bff;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            height: 40px;
            width: 110px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-sizing: border-box;
            position: relative;
            z-index: 20;
            pointer-events: auto !important;
        }
        
        .search-box .btn-secondary {
            height: 40px;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            z-index: 20;
            pointer-events: auto !important;
        }
        
        .search-box {
            position: relative;
            z-index: 15;
        }
        
        .search-box input {
            position: relative;
            z-index: 15;
        }
        
        .purchases-list {
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .purchases-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: auto;
        }
        
        .purchases-table thead {
            background: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
        }
        
        .purchases-table th {
            padding: 12px 16px;
            text-align: right;
            font-weight: 600;
            color: #495057;
            font-size: 14px;
            border-bottom: 2px solid #dee2e6;
            white-space: nowrap;
        }
        
        .purchases-table td {
            padding: 12px 16px;
            border-bottom: 1px solid #e9ecef;
            vertical-align: middle;
            font-size: 14px;
        }
        
        .purchases-table tbody tr {
            transition: background-color 0.2s ease;
            position: relative;
        }
        
        .purchases-table tbody tr:hover {
            background-color: #f8f9fa;
        }
        
        .purchases-table tbody tr:hover td:last-child {
            background-color: transparent !important;
        }
        
        /* Prevent row from blocking clicks on last column */
        .purchases-table tbody tr {
            pointer-events: none;
        }
        
        .purchases-table tbody tr td {
            pointer-events: auto;
        }
        
        .purchases-table tbody tr td:last-child {
            pointer-events: auto !important;
        }
        
        .purchases-table tbody td {
            position: relative;
            z-index: 1;
        }
        
        .purchases-table tbody td:has(.view-icon-btn),
        .purchases-table tbody td:last-child {
            z-index: 999 !important;
            pointer-events: auto !important;
        }
        
        /* Ensure the last column is fully clickable */
        .purchases-table tbody tr td:last-child {
            pointer-events: auto !important;
            z-index: 999 !important;
        }
        
        .purchases-table tbody tr td:last-child * {
            pointer-events: auto !important;
        }
        
        .purchases-table tbody tr.from-peik {
            border-right: 4px solid #ff9800;
            background-color: #fff9e6;
        }
        
        .purchases-table tbody tr.from-peik:hover {
            background-color: #fff4d6;
        }
        
        .peik-badge {
            display: inline-block;
            background: #ff9800;
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: bold;
            margin-left: 5px;
        }
        
        .customer-name {
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
        }
        
        .customer-details {
            font-size: 12px;
            color: #666;
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .customer-details span {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .invoice-number {
            font-weight: 600;
            color: #007bff;
            direction: ltr;
            text-align: left;
            font-variant-numeric: tabular-nums;
        }
        
        .date-cell {
            text-align: center;
            direction: rtl;
            font-variant-numeric: tabular-nums;
        }
        
        .invoice-date {
            font-size: 12px;
            color: #999;
            margin-top: 5px;
            direction: rtl;
        }
        
        .battery-info {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        
        .battery-info span {
            font-size: 13px;
        }
        
        .amount-info {
            text-align: right;
            direction: ltr;
        }
        
        .amount-total {
            font-weight: 600;
            color: #007bff;
            font-size: 15px;
            font-variant-numeric: tabular-nums;
        }
        
        .amount-breakdown {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
            direction: ltr;
            text-align: right;
        }
        
        .amount-breakdown span {
            font-variant-numeric: tabular-nums;
        }
        
        .referrer-name {
            color: #28a745;
            font-weight: 500;
        }
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 12px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 13px;
        }
        
        .status-badge.paid {
            color: #28a745;
            background-color: #d4edda;
        }
        
        .status-badge.credit {
            color: #dc3545;
            background-color: #f8d7da;
        }
        
        .phone-number {
            direction: ltr;
            text-align: left;
            font-variant-numeric: tabular-nums;
        }
        
        .national-id {
            direction: ltr;
            text-align: left;
            font-variant-numeric: tabular-nums;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            gap: 5px;
            margin-top: 30px;
        }
        
        .pagination a, .pagination span {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            text-decoration: none;
            color: #333;
        }
        
        .pagination a:hover {
            background: #f0f0f0;
        }
        
        .pagination .active {
            background: #007bff;
            color: white;
            border-color: #007bff;
        }
        
        
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            text-align: center;
            min-height: 90px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            border: 1px solid #e9ecef;
        }
        
        .stat-card .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: #007bff;
            margin: 10px 0;
            font-variant-numeric: tabular-nums;
        }
        
        .stat-card .stat-label {
            font-size: 14px;
            color: #666;
            margin: 0;
        }
        
        /* Column width optimization - New order: Invoice, Name, Phone, National ID, Battery Info, Referrer, Amount, Payment, Status, View */
        .purchases-table th:nth-child(1),
        .purchases-table td:nth-child(1) {
            min-width: 100px;
            text-align: center;
        }
        
        .purchases-table th:nth-child(2),
        .purchases-table td:nth-child(2) {
            min-width: 150px;
        }
        
        .purchases-table th:nth-child(3),
        .purchases-table td:nth-child(3) {
            min-width: 120px;
        }
        
        .purchases-table th:nth-child(4),
        .purchases-table td:nth-child(4) {
            min-width: 120px;
        }
        
        .purchases-table th:nth-child(5),
        .purchases-table td:nth-child(5) {
            min-width: 150px;
        }
        
        .purchases-table th:nth-child(6),
        .purchases-table td:nth-child(6) {
            min-width: 120px;
        }
        
        .purchases-table th:nth-child(7),
        .purchases-table td:nth-child(7) {
            min-width: 140px;
        }
        
        .purchases-table th:nth-child(8),
        .purchases-table td:nth-child(8) {
            min-width: 150px;
        }
        
        .purchases-table th:nth-child(9),
        .purchases-table td:nth-child(9) {
            min-width: 120px;
            text-align: center;
        }
        
        .purchases-table th:nth-child(10),
        .purchases-table td:nth-child(10) {
            min-width: 80px;
            text-align: center;
        }
        
        .view-icon-btn {
            background: none !important;
            border: none !important;
            color: #007bff !important;
            cursor: pointer !important;
            font-size: 18px;
            padding: 8px 12px;
            transition: all 0.2s;
            position: relative !important;
            z-index: 9999 !important;
            pointer-events: auto !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            min-width: 40px;
            min-height: 40px;
            opacity: 1 !important;
            visibility: visible !important;
        }
        
        .view-icon-btn:hover {
            color: #0056b3 !important;
            background-color: rgba(0, 123, 255, 0.1) !important;
            transform: scale(1.1);
            border-radius: 4px;
            cursor: pointer !important;
        }
        
        .view-icon-btn:active {
            transform: scale(0.95);
            background-color: rgba(0, 123, 255, 0.2) !important;
        }
        
        .view-icon-btn:focus {
            outline: 2px solid #007bff;
            outline-offset: 2px;
        }
        
        .view-icon-btn i {
            pointer-events: none;
        }
        
        /* Edit icon button styling - same as view button */
        .edit-icon-btn {
            background: none !important;
            border: none !important;
            color: #007bff !important;
            cursor: pointer !important;
            font-size: 18px;
            padding: 8px 12px;
            transition: all 0.2s;
            position: relative !important;
            z-index: 9999 !important;
            pointer-events: auto !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            min-width: 40px;
            min-height: 40px;
            outline: none !important;
            box-shadow: none !important;
        }
        
        .edit-icon-btn:hover {
            color: #0056b3 !important;
            background-color: rgba(0, 123, 255, 0.1) !important;
            transform: scale(1.1);
            border-radius: 4px;
            cursor: pointer !important;
        }
        
        .edit-icon-btn:active {
            transform: scale(0.95);
            background-color: rgba(0, 123, 255, 0.2) !important;
        }
        
        .edit-icon-btn:focus {
            outline: 2px solid #007bff;
            outline-offset: 2px;
        }
        
        .edit-icon-btn i {
            pointer-events: none;
        }
        
        /* Modal styles - Responsive UX/UI */
        .purchase-detail-modal .modal-dialog {
            max-width: 480px;
            width: 95%;
            margin: 1.75rem auto;
        }
        
        .purchase-detail-modal .modal-dialog-centered {
            display: flex;
            align-items: center;
            min-height: calc(100% - 3.5rem);
        }
        
        .purchase-detail-modal .modal-content {
            max-height: 90vh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            border-radius: 12px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.15);
        }
        
        /* Header */
        .purchase-detail-modal .modal-header {
            background: #094251;
            color: #fff;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-weight: 600;
            border-radius: 12px 12px 0 0;
            flex-shrink: 0;
            border-bottom: none;
        }
        
        .purchase-detail-modal .modal-header .modal-title {
            color: #fff;
            margin: 0;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .purchase-detail-modal .modal-header .modal-title i {
            font-size: 1rem;
        }
        
        .purchase-detail-modal .modal-header .btn-close {
            filter: invert(1) grayscale(100%) brightness(200%);
            opacity: 0.9;
            transition: opacity 0.2s ease;
        }
        
        .purchase-detail-modal .modal-header .btn-close:hover {
            opacity: 1;
        }
        
        /* Body */
        .purchase-detail-modal .modal-body {
            padding: 20px;
            overflow-y: auto;
            overflow-x: hidden;
            flex: 1;
            min-height: 0;
            scrollbar-width: thin;
            scrollbar-color: #cbd5e0 #f7fafc;
        }
        
        .purchase-detail-modal .modal-body::-webkit-scrollbar {
            width: 6px;
        }
        
        .purchase-detail-modal .modal-body::-webkit-scrollbar-track {
            background: #f7fafc;
        }
        
        .purchase-detail-modal .modal-body::-webkit-scrollbar-thumb {
            background: #cbd5e0;
            border-radius: 3px;
        }
        
        .purchase-detail-modal .modal-body::-webkit-scrollbar-thumb:hover {
            background: #a0aec0;
        }
        
        .detail-section {
            margin-bottom: 18px;
            border-bottom: 1px solid #f1f1f1;
            padding-bottom: 12px;
        }
        
        .detail-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        
        .detail-section h6 {
            font-size: 14px;
            color: #094251;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 6px;
            font-weight: 600;
        }
        
        .detail-row {
            display: grid;
            grid-template-columns: 150px 1fr;
            gap: 12px;
            margin: 2px 0;
            align-items: start;
        }
        
        .detail-label {
            font-weight: 600;
            color: #666;
            font-size: 13px;
        }
        
        .detail-value {
            color: #333;
            font-size: 13px;
            line-height: 1.5;
            word-break: break-word;
        }
        
        /* Footer */
        .purchase-detail-modal .modal-footer {
            border-top: 1px solid #eee;
            padding: 12px 20px;
            text-align: left;
            flex-shrink: 0;
            background: #fff;
        }
        
        .purchase-detail-modal .modal-footer .btn {
            background: #094251;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 8px 20px;
            font-size: 13px;
            cursor: pointer;
            transition: background 0.2s ease;
        }
        
        .purchase-detail-modal .modal-footer .btn:hover {
            background: #0b5669;
        }
        
        .purchase-detail-modal .modal-footer .btn-secondary {
            background: #094251;
        }
        
        .purchase-detail-modal .modal-footer .btn-secondary:hover {
            background: #0b5669;
        }
        
        /* Prevent body scroll when modal is open */
        body.modal-open {
            overflow: hidden;
            padding-right: 0 !important;
        }
        
        /* Responsive modal */
        @media (max-width: 768px) {
            .purchase-detail-modal .modal-dialog {
                width: 95%;
                max-height: 95vh;
                margin: 0.5rem auto;
            }
            
            .purchase-detail-modal .modal-content {
                max-height: 95vh;
                border-radius: 10px;
            }
            
            .purchase-detail-modal .modal-header {
                font-size: 14px;
                padding: 10px 14px;
            }
            
            .purchase-detail-modal .modal-header .modal-title {
                font-size: 14px;
            }
            
            .purchase-detail-modal .modal-body {
                padding: 16px;
            }
            
            .detail-section h6 {
                font-size: 13px;
            }
            
            .detail-label,
            .detail-value {
                font-size: 12px;
            }
            
            .detail-row {
                grid-template-columns: 1fr;
                gap: 4px;
            }
            
            .purchase-detail-modal .modal-footer {
                padding: 10px 14px;
            }
            
            .purchase-detail-modal .modal-footer .btn {
                width: 100%;
                text-align: center;
            }
        }
        
        /* Responsive design */
        /* Responsive Design for Desktop/Laptop Screens */
        
        /* Large Desktops (1920px and above) */
        @media (min-width: 1920px) {
            .purchases-container {
                max-width: 1800px;
                padding: 30px;
            }
            
            .purchases-table {
                font-size: 15px;
            }
            
            .purchases-table th,
            .purchases-table td {
                padding: 14px 18px;
            }
            
            .purchases-header h1 {
                font-size: 32px;
            }
        }
        
        /* Standard Desktops (1440px - 1919px) */
        @media (min-width: 1440px) and (max-width: 1919px) {
            .purchases-container {
                max-width: 95%;
                padding: 25px;
            }
            
            .purchases-table {
                font-size: 14px;
            }
            
            .purchases-table th,
            .purchases-table td {
                padding: 12px 16px;
            }
            
            .purchases-header h1 {
                font-size: 28px;
            }
        }
        
        /* Laptops (1024px - 1439px) */
        @media (min-width: 1024px) and (max-width: 1439px) {
            .purchases-container {
                max-width: 98%;
                padding: 20px;
            }
            
            .purchases-table {
                font-size: 13px;
            }
            
            .purchases-table th,
            .purchases-table td {
                padding: 10px 14px;
            }
            
            .purchases-header h1 {
                font-size: 26px;
            }
            
            /* Reduce column min-widths for better fit */
            .purchases-table th:nth-child(1),
            .purchases-table td:nth-child(1) {
                min-width: 90px;
            }
            
            .purchases-table th:nth-child(2),
            .purchases-table td:nth-child(2) {
                min-width: 130px;
            }
            
            .purchases-table th:nth-child(3),
            .purchases-table td:nth-child(3) {
                min-width: 110px;
            }
            
            .purchases-table th:nth-child(4),
            .purchases-table td:nth-child(4) {
                min-width: 110px;
            }
            
            .purchases-table th:nth-child(5),
            .purchases-table td:nth-child(5) {
                min-width: 130px;
            }
            
            .purchases-table th:nth-child(6),
            .purchases-table td:nth-child(6) {
                min-width: 110px;
            }
            
            .purchases-table th:nth-child(7),
            .purchases-table td:nth-child(7) {
                min-width: 130px;
            }
            
            .purchases-table th:nth-child(8),
            .purchases-table td:nth-child(8) {
                min-width: 130px;
            }
            
            .purchases-table th:nth-child(9),
            .purchases-table td:nth-child(9) {
                min-width: 110px;
            }
        }
        
        /* Small Laptops (768px - 1023px) */
        @media (min-width: 768px) and (max-width: 1023px) {
            .purchases-container {
                max-width: 100%;
                padding: 15px;
            }
            
            .purchases-table {
                font-size: 12px;
                display: block;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
            
            .purchases-table thead,
            .purchases-table tbody,
            .purchases-table tr {
                display: table;
                width: 100%;
                table-layout: fixed;
            }
            
            .purchases-table th,
            .purchases-table td {
                padding: 8px 10px;
            }
            
            .purchases-header h1 {
                font-size: 24px;
            }
            
            .stats-summary {
                grid-template-columns: repeat(3, 1fr);
                gap: 10px;
            }
            
            .stat-card {
                min-width: auto;
                padding: 15px;
            }
            
            /* Further reduce column widths */
            .purchases-table th:nth-child(1),
            .purchases-table td:nth-child(1) {
                min-width: 80px;
            }
            
            .purchases-table th:nth-child(2),
            .purchases-table td:nth-child(2) {
                min-width: 120px;
            }
            
            .purchases-table th:nth-child(3),
            .purchases-table td:nth-child(3) {
                min-width: 100px;
            }
            
            .purchases-table th:nth-child(4),
            .purchases-table td:nth-child(4) {
                min-width: 100px;
            }
            
            .purchases-table th:nth-child(5),
            .purchases-table td:nth-child(5) {
                min-width: 120px;
            }
            
            .purchases-table th:nth-child(6),
            .purchases-table td:nth-child(6) {
                min-width: 100px;
            }
            
            .purchases-table th:nth-child(7),
            .purchases-table td:nth-child(7) {
                min-width: 120px;
            }
            
            .purchases-table th:nth-child(8),
            .purchases-table td:nth-child(8) {
                min-width: 120px;
            }
            
            .purchases-table th:nth-child(9),
            .purchases-table td:nth-child(9) {
                min-width: 100px;
            }
        }
        
        /* Tablets and Mobile (below 768px) */
        @media (max-width: 767px) {
            .purchases-container {
                max-width: 100%;
                padding: 10px;
            }
            
            .purchases-table {
                display: block;
                overflow-x: auto;
                white-space: nowrap;
                -webkit-overflow-scrolling: touch;
            }
            
            .purchases-table thead {
                display: none;
            }
            
            .purchases-table tbody {
                display: block;
            }
            
            .purchases-table tr {
                display: block;
                margin-bottom: 15px;
                border: 1px solid #ddd;
                border-radius: 8px;
                padding: 10px;
            }
            
            .purchases-table td {
                display: block;
                text-align: right;
                padding: 8px 0;
                border-bottom: 1px solid #eee;
            }
            
            .purchases-table td:before {
                content: attr(data-label);
                font-weight: 600;
                display: inline-block;
                width: 120px;
                color: #666;
            }
            
            .stats-summary {
                grid-template-columns: 1fr;
                gap: 10px;
            }
            
            .search-box {
                flex-direction: column;
            }
            
            .search-box input {
                width: 100%;
            }
            
            .search-box button {
                width: 100%;
            }
            
            .purchases-header h1 {
                font-size: 22px;
            }

        }
    </style>
</head>
<body>
    <div class="layout-wrapper">
        <?php renderSidebar('purchases'); ?>
        
        <main class="content">
            <div class="purchases-container" style="direction: rtl;">
                <div class="purchases-header">
                    <h1><i class="fas fa-shopping-cart"></i> خریدها</h1>
                </div>
                
                <!-- آمار کلی -->
                <?php
                $db->query("SELECT COUNT(*) as total FROM customers");
                $totalPurchases = $db->getOne()['total'] ?? 0;
                
                $db->query("SELECT COUNT(*) as total FROM customers WHERE notes LIKE '%سفارش از سیستم پیک%'");
                $peikPurchases = $db->getOne()['total'] ?? 0;
                
                $db->query("SELECT SUM(total_amount - discount_amount) as total FROM customers");
                $totalRevenue = $db->getOne()['total'] ?? 0;
                ?>
                
                <div class="stats-summary">
                    <div class="stat-card">
                        <div class="stat-label">کل خریدها</div>
                        <div class="stat-value"><?php echo number_format($totalPurchases); ?></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-label">خریدهای پیک</div>
                        <div class="stat-value" style="color: #ff9800;"><?php echo number_format($peikPurchases); ?></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-label">درآمد کل</div>
                        <div class="stat-value" style="color: #28a745;"><?php echo number_format($totalRevenue); ?> ریال</div>
                    </div>
                </div>
                
                <!-- جستجو -->
                <form method="GET" class="search-box">
                    <input 
                        type="text" 
                        name="search" 
                        placeholder="جستجو بر اساس نام، شماره تماس، کد ملی یا شماره فاکتور..."
                        value="<?php echo htmlspecialchars($searchQuery ?? ''); ?>"
                    >
                    <button type="submit">
                        <i class="fas fa-search"></i> جستجو
                    </button>
                    <?php if (!empty($searchQuery)): ?>
                        <a href="purchases.php" class="btn btn-secondary">پاک کردن</a>
                    <?php endif; ?>
                </form>
                
                <!-- لیست خریدها - Vertical List Layout -->
                <div class="purchases-list">
                    <?php if (empty($purchases)): ?>
                        <div class="alert alert-info" style="margin: 20px;">
                            <i class="fas fa-info-circle"></i> هیچ خریدی یافت نشد.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive-wrapper">
                            <table class="purchases-table">
                            <thead>
                                <tr>
                                    <th>شماره فاکتور</th>
                                    <th>نام</th>
                                    <th>شماره تلفن</th>
                                    <th>کد ملی</th>
                                    <th>اطلاعات باطری</th>
                                    <th>معرف</th>
                                    <th>مبلغ</th>
                                    <th>پرداخت</th>
                                    <th>وضعیت</th>
                                    <th>مشاهده</th>
                                    <th>ویرایش</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($purchases as $purchase): 
                                    $finalAmount = $purchase['total_amount'] - $purchase['discount_amount'];
                                    $totalPaid = $purchase['payment_cash'] + $purchase['payment_card'] + $purchase['payment_check'];
                                    $isPaid = $purchase['payment_credit'] == 0;
                                    $itemQuantity = max(1, (int)($purchase['item_quantity'] ?? 1));
                                    $itemUnitPrice = (int)($purchase['item_price'] ?? 0);
                                    $itemLineTotal = !empty($purchase['item_total_amount']) ? $purchase['item_total_amount'] : ($itemUnitPrice * $itemQuantity);
                                    if ($itemLineTotal <= 0) {
                                        $itemLineTotal = $finalAmount;
                                    }
                                    $displayAmp = $purchase['item_ampere'] ?? $purchase['new_battery_ampere'] ?? '-';
                                    $displayType = $purchase['item_name'] ?? $purchase['new_battery_type'] ?? '-';
                                    $displaySerial = $purchase['item_serial_number'] ?? $purchase['battery_serial_number'] ?? '';
                                ?>
                                    <tr class="<?php echo $purchase['is_from_peik'] ? 'from-peik' : ''; ?>" data-purchase-id="<?php echo $purchase['id']; ?>">
                                        <!-- شماره فاکتور (اولین ستون) -->
                                        <td>
                                            <div class="invoice-number">#<?php echo htmlspecialchars($purchase['invoice_number'] ?? ''); ?></div>
                                        </td>
                                        
                                        <!-- نام -->
                                        <td>
                                            <div class="customer-name">
                                                <?php echo htmlspecialchars($purchase['name'] ?? ''); ?>
                                                <?php if ($purchase['is_from_peik']): ?>
                                                    <span class="peik-badge">🛒 پیک</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($purchase['is_from_peik'] && !empty($purchase['peik_order_id'])): ?>
                                                <div style="font-size: 11px; color: #ff9800; margin-top: 3px;">
                                                    <i class="fas fa-shopping-bag"></i> سفارش پیک: #<?php echo htmlspecialchars($purchase['peik_order_id'] ?? ''); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($purchase['is_from_peik'] && !empty($purchase['courier_name'])): ?>
                                                <div style="font-size: 11px; color: #28a745; margin-top: 3px;">
                                                    <i class="fas fa-motorcycle"></i> پیک: <?php echo htmlspecialchars($purchase['courier_name'] ?? ''); ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <!-- شماره تلفن -->
                                        <td>
                                            <span class="phone-number"><?php echo htmlspecialchars($purchase['phone'] ?? ''); ?></span>
                                        </td>
                                        
                                        <!-- کد ملی -->
                                        <td>
                                            <?php if (!empty($purchase['national_id'])): ?>
                                                <span class="national-id"><?php echo htmlspecialchars($purchase['national_id'] ?? ''); ?></span>
                                            <?php else: ?>
                                                <span style="color: #999;">-</span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <!-- اطلاعات باطری -->
                                        <td>
                                            <div class="battery-info">
                                                <span><strong>محصول:</strong> <?php echo htmlspecialchars($displayType ?? ''); ?></span>
                                                <span><strong>آمپر:</strong> <?php echo htmlspecialchars($displayAmp ?? ''); ?></span>
                                                <span><strong>تعداد:</strong> <?php echo number_format($itemQuantity); ?></span>
                                                <?php if (!empty($displaySerial)): ?>
                                                    <span><strong>سریال:</strong> <?php echo htmlspecialchars($displaySerial ?? ''); ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($purchase['item_warranty_date'])): ?>
                                                    <span><strong>گارانتی:</strong> <?php echo htmlspecialchars($purchase['item_warranty_date'] ?? ''); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        
                                        <!-- معرف -->
                                        <td>
                                            <?php if (!empty($purchase['referrer_name'])): ?>
                                                <span class="referrer-name">
                                                    <i class="fas fa-user-tag"></i> <?php echo htmlspecialchars($purchase['referrer_name'] ?? ''); ?>
                                                </span>
                                            <?php else: ?>
                                                <span style="color: #999;">-</span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <!-- مبلغ -->
                                        <td>
                                            <div class="amount-info">
                                                <div class="amount-total"><?php echo number_format($itemLineTotal); ?> ریال</div>
                                                <div class="amount-breakdown">
                                                    <span>واحد: <?php echo $itemUnitPrice > 0 ? number_format($itemUnitPrice) . ' ریال' : '-'; ?></span><br>
                                                    <span>جمع فاکتور: <?php echo number_format($finalAmount); ?> ریال</span>
                                                    <?php if ($purchase['discount_amount'] > 0): ?>
                                                        <br><span>تخفیف فاکتور: <span style="color: #28a745;">-<?php echo number_format($purchase['discount_amount']); ?> ریال</span></span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        
                                        <!-- پرداخت -->
                                        <td>
                                            <div class="amount-breakdown">
                                                <?php if ($purchase['payment_cash'] > 0): ?>
                                                    نقدی: <?php echo number_format($purchase['payment_cash']); ?><br>
                                                <?php endif; ?>
                                                <?php if ($purchase['payment_card'] > 0): ?>
                                                    کارت: <?php echo number_format($purchase['payment_card']); ?><br>
                                                <?php endif; ?>
                                                <?php if ($purchase['payment_check'] > 0): ?>
                                                    چک: <?php echo number_format($purchase['payment_check']); ?><br>
                                                <?php endif; ?>
                                                <?php if ($purchase['payment_credit'] > 0): ?>
                                                    <span style="color: #dc3545;">نسیه: <?php echo number_format($purchase['payment_credit']); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        
                                        <!-- وضعیت -->
                                        <td>
                                            <?php if ($isPaid): ?>
                                                <span class="status-badge paid">
                                                    <i class="fas fa-check-circle"></i> پرداخت شده
                                                </span>
                                            <?php else: ?>
                                                <span class="status-badge credit">
                                                    <i class="fas fa-exclamation-circle"></i> نسیه
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        
                                        <!-- مشاهده -->
                                        <td class="view-cell" style="position: relative !important; z-index: 9999 !important; pointer-events: auto !important; background: transparent !important;">
                                            <button 
                                                type="button" 
                                                class="view-icon-btn" 
                                                data-purchase-id="<?php echo $purchase['id']; ?>"
                                                onclick="event.stopPropagation(); event.preventDefault(); showPurchaseDetailsById(<?php echo $purchase['id']; ?>); return false;"
                                                title="مشاهده جزئیات"
                                                style="z-index: 9999 !important; pointer-events: auto !important; cursor: pointer !important; position: relative !important;"
                                            >
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </td>
                                        
                                        <!-- ویرایش -->
                                        <td class="edit-cell" style="position: relative !important; z-index: 9999 !important; pointer-events: auto !important; background: transparent !important;">
                                            <button 
                                                type="button" 
                                                class="edit-icon-btn" 
                                                data-purchase-id="<?php echo $purchase['id']; ?>"
                                                onclick="event.stopPropagation(); event.preventDefault(); editInvoice(<?php echo $purchase['id']; ?>); return false;"
                                                title="ویرایش فاکتور"
                                                style="z-index: 9999 !important; pointer-events: auto !important; cursor: pointer !important; position: relative !important;"
                                            >
                                                <i class="fas fa-edit"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?page=<?php echo $page - 1; ?><?php echo !empty($searchQuery) ? '&search=' . urlencode($searchQuery) : ''; ?>">
                                <i class="fas fa-chevron-right"></i> قبلی
                            </a>
                        <?php endif; ?>
                        
                        <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                            <?php if ($i == $page): ?>
                                <span class="active"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="?page=<?php echo $i; ?><?php echo !empty($searchQuery) ? '&search=' . urlencode($searchQuery) : ''; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        
                        <?php if ($page < $totalPages): ?>
                            <a href="?page=<?php echo $page + 1; ?><?php echo !empty($searchQuery) ? '&search=' . urlencode($searchQuery) : ''; ?>">
                                بعدی <i class="fas fa-chevron-left"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/toastify-js"></script>
    
    <!-- Purchase Details Modal -->
    <div class="modal fade purchase-detail-modal" id="purchaseDetailModal" tabindex="-1" aria-labelledby="purchaseDetailModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="purchaseDetailModalLabel">
                        <i class="fas fa-info-circle"></i> جزئیات خرید
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
                </div>
                <div class="modal-body" id="purchaseDetailContent">
                    <!-- Content will be populated by JavaScript -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">بستن</button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Store purchase data in a global object
        const purchaseData = <?php 
            $purchaseDataArray = [];
            foreach ($purchases as $p) {
                $purchaseDataArray[$p['id']] = $p;
            }
            echo json_encode($purchaseDataArray, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT);
        ?>;
        
        // Ensure buttons are clickable after page load
        document.addEventListener('DOMContentLoaded', function() {
            // Force pointer events on all buttons
            const viewButtons = document.querySelectorAll('.view-icon-btn');
            viewButtons.forEach(btn => {
                btn.style.pointerEvents = 'auto';
                btn.style.zIndex = '9999';
                btn.style.position = 'relative';
                btn.style.cursor = 'pointer';
                btn.style.opacity = '1';
                btn.style.visibility = 'visible';
                
                // Remove any event blockers
                btn.onclick = function(e) {
                    e.stopPropagation();
                    e.preventDefault();
                    const purchaseId = parseInt(btn.getAttribute('data-purchase-id'));
                    if (purchaseId) {
                        showPurchaseDetailsById(purchaseId);
                    }
                    return false;
                };
            });
            
            // Also handle clicks on the cell
            const viewCells = document.querySelectorAll('.view-cell, .purchases-table tbody td:last-child');
            viewCells.forEach(cell => {
                cell.style.pointerEvents = 'auto';
                cell.style.zIndex = '9999';
                cell.style.position = 'relative';
            });
            
            const searchButtons = document.querySelectorAll('.search-box button');
            searchButtons.forEach(btn => {
                btn.style.pointerEvents = 'auto';
                btn.style.zIndex = '20';
                btn.style.cursor = 'pointer';
            });
            
            // Event delegation as fallback
            document.addEventListener('click', function(e) {
                if (e.target.closest('.view-icon-btn')) {
                    e.stopPropagation();
                    e.preventDefault();
                    const btn = e.target.closest('.view-icon-btn');
                    const purchaseId = parseInt(btn.getAttribute('data-purchase-id'));
                    if (purchaseId) {
                        showPurchaseDetailsById(purchaseId);
                    }
                }
            }, true);
        });
        
        function showPurchaseDetailsById(purchaseId) {
            const purchase = purchaseData[purchaseId];
            if (!purchase) {
                console.error('Purchase data not found for ID:', purchaseId);
                return false;
            }
            showPurchaseDetails(purchase);
            return false;
        }
        
        function showPurchaseDetails(purchase) {
            // Format dates
            function formatDate(dateStr) {
                if (!dateStr || dateStr === '-' || dateStr === '0000-00-00') return '-';
                try {
                    const parts = dateStr.split('/');
                    if (parts.length === 3) {
                        const year = parts[0].padStart(4, '0');
                        const month = parts[1].padStart(2, '0');
                        const day = parts[2].padStart(2, '0');
                        return year + '/' + month + '/' + day;
                    }
                    return dateStr;
                } catch(e) {
                    return dateStr;
                }
            }
            
            const purchaseDate = formatDate(purchase.purchase_date || purchase.created_at);
            const warrantyDate = formatDate(purchase.warranty_date);
            
            // Build modal content
            let html = `
                <div class="detail-section">
                    <h6><i class="fas fa-user"></i> اطلاعات مشتری</h6>
                    <div class="detail-row">
                        <div class="detail-label">نام:</div>
                        <div class="detail-value">${purchase.name || '-'}</div>
                    </div>
                    <div class="detail-row">
                        <div class="detail-label">شماره تماس:</div>
                        <div class="detail-value" style="direction: ltr; text-align: left;">${purchase.phone || '-'}</div>
                    </div>
                    <div class="detail-row">
                        <div class="detail-label">کد ملی:</div>
                        <div class="detail-value" style="direction: ltr; text-align: left;">${purchase.national_id || '-'}</div>
                    </div>
                    ${purchase.address ? `
                    <div class="detail-row">
                        <div class="detail-label">آدرس:</div>
                        <div class="detail-value">${purchase.address}</div>
                    </div>
                    ` : ''}
                </div>
                
                <div class="detail-section">
                    <h6><i class="fas fa-file-invoice"></i> اطلاعات فاکتور</h6>
                    <div class="detail-row">
                        <div class="detail-label">شماره فاکتور:</div>
                        <div class="detail-value" style="direction: ltr; text-align: left;">#${purchase.invoice_number || '-'}</div>
                    </div>
                    <div class="detail-row">
                        <div class="detail-label">تاریخ خرید:</div>
                        <div class="detail-value">${purchaseDate}</div>
                    </div>
                    ${warrantyDate !== '-' ? `
                    <div class="detail-row">
                        <div class="detail-label">تاریخ گارانتی:</div>
                        <div class="detail-value">${warrantyDate}</div>
                    </div>
                    ` : ''}
                    ${purchase.referrer_name ? `
                    <div class="detail-row">
                        <div class="detail-label">معرف:</div>
                        <div class="detail-value" style="color: #28a745; font-weight: 500;">${purchase.referrer_name}</div>
                    </div>
                    ` : ''}
                </div>
                
                <div class="detail-section">
                    <h6><i class="fas fa-battery-full"></i> اطلاعات باطری</h6>
                    <div class="detail-row">
                        <div class="detail-label">آمپر باطری نو:</div>
                        <div class="detail-value">${purchase.new_battery_ampere || '-'}</div>
                    </div>
                    <div class="detail-row">
                        <div class="detail-label">نوع باطری نو:</div>
                        <div class="detail-value">${purchase.new_battery_type || '-'}</div>
                    </div>
                    ${purchase.battery_serial_number ? `
                    <div class="detail-row">
                        <div class="detail-label">سریال باطری:</div>
                        <div class="detail-value" style="direction: ltr; text-align: left; font-family: monospace;">${purchase.battery_serial_number}</div>
                    </div>
                    ` : ''}
                </div>
                
                ${purchase.used_battery_received == 1 ? `
                <div class="detail-section">
                    <h6><i class="fas fa-battery-empty"></i> اطلاعات باطری فرسوده</h6>
                    <div class="detail-row">
                        <div class="detail-label">باطری فرسوده دریافت شده:</div>
                        <div class="detail-value"><span style="color: #28a745;">✓ بله</span></div>
                    </div>
                    ${purchase.used_battery_ampere ? `
                    <div class="detail-row">
                        <div class="detail-label">آمپر باطری فرسوده:</div>
                        <div class="detail-value">${purchase.used_battery_ampere}</div>
                    </div>
                    ` : ''}
                    ${purchase.used_battery_type ? `
                    <div class="detail-row">
                        <div class="detail-label">نوع باطری فرسوده:</div>
                        <div class="detail-value">${purchase.used_battery_type}</div>
                    </div>
                    ` : ''}
                    ${purchase.used_battery_desc ? `
                    <div class="detail-row">
                        <div class="detail-label">توضیحات:</div>
                        <div class="detail-value">${purchase.used_battery_desc}</div>
                    </div>
                    ` : ''}
                </div>
                ` : ''}
                
                <div class="detail-section">
                    <h6><i class="fas fa-money-bill-wave"></i> اطلاعات مالی</h6>
                    <div class="detail-row">
                        <div class="detail-label">مبلغ کل:</div>
                        <div class="detail-value" style="direction: ltr; text-align: right;">${parseInt(purchase.total_amount || 0).toLocaleString('fa-IR')} ریال</div>
                    </div>
                    ${parseInt(purchase.discount_amount || 0) > 0 ? `
                    <div class="detail-row">
                        <div class="detail-label">تخفیف:</div>
                        <div class="detail-value" style="color: #28a745; direction: ltr; text-align: right;">-${parseInt(purchase.discount_amount).toLocaleString('fa-IR')} ریال</div>
                    </div>
                    ` : ''}
                    <div class="detail-row">
                        <div class="detail-label">مبلغ نهایی:</div>
                        <div class="detail-value" style="font-weight: 600; color: #007bff; direction: ltr; text-align: right;">${(parseInt(purchase.total_amount || 0) - parseInt(purchase.discount_amount || 0)).toLocaleString('fa-IR')} ریال</div>
                    </div>
                    <div class="detail-row">
                        <div class="detail-label">پرداخت نقدی:</div>
                        <div class="detail-value" style="direction: ltr; text-align: right;">${parseInt(purchase.payment_cash || 0).toLocaleString('fa-IR')} ریال</div>
                    </div>
                    <div class="detail-row">
                        <div class="detail-label">پرداخت کارت:</div>
                        <div class="detail-value" style="direction: ltr; text-align: right;">${parseInt(purchase.payment_card || 0).toLocaleString('fa-IR')} ریال</div>
                    </div>
                    <div class="detail-row">
                        <div class="detail-label">پرداخت چک:</div>
                        <div class="detail-value" style="direction: ltr; text-align: right;">${parseInt(purchase.payment_check || 0).toLocaleString('fa-IR')} ریال</div>
                    </div>
                    ${parseInt(purchase.payment_credit || 0) > 0 ? `
                    <div class="detail-row">
                        <div class="detail-label">باقیمانده (نسیه):</div>
                        <div class="detail-value" style="color: #dc3545; direction: ltr; text-align: right;">${parseInt(purchase.payment_credit).toLocaleString('fa-IR')} ریال</div>
                    </div>
                    ` : ''}
                </div>
                
                ${purchase.notes ? `
                <div class="detail-section">
                    <h6><i class="fas fa-sticky-note"></i> یادداشت‌ها</h6>
                    <div class="detail-value">${purchase.notes}</div>
                </div>
                ` : ''}
            `;
            
            document.getElementById('purchaseDetailContent').innerHTML = html;
            
            const modalElement = document.getElementById('purchaseDetailModal');
            
            // Remove any existing modal instances
            const existingModal = bootstrap.Modal.getInstance(modalElement);
            if (existingModal) {
                existingModal.dispose();
            }
            
            // Create new modal instance
            const modal = new bootstrap.Modal(modalElement, {
                backdrop: true,
                keyboard: true,
                focus: true
            });
            
            // Show the modal
            modal.show();
        }
        
        // Edit Invoice Function
        async function editInvoice(customerId) {
            try {
                // Show loading state
                const editModal = document.getElementById('editInvoiceModal');
                const editModalBody = document.getElementById('editInvoiceContent');
                editModalBody.innerHTML = '<div class="text-center p-4"><i class="fas fa-spinner fa-spin"></i> در حال بارگذاری...</div>';
                
                // Show modal
                const modal = new bootstrap.Modal(editModal);
                modal.show();
                
                // Fetch invoice data
                const response = await fetch(`ajax/get_invoice_data.php?customer_id=${customerId}`);
                const result = await response.json();
                
                if (!result.success) {
                    editModalBody.innerHTML = `<div class="alert alert-danger">${result.message || 'خطا در دریافت اطلاعات'}</div>`;
                    return;
                }
                
                const data = result.data;
                
                // Debug: Log dates to console
                console.log('Invoice data received:', {
                    birth_date: data.birth_date,
                    warranty_date: data.warranty_date,
                    has_birth_date: !!data.birth_date,
                    has_warranty_date: !!data.warranty_date,
                    birth_date_type: typeof data.birth_date,
                    warranty_date_type: typeof data.warranty_date,
                    birth_date_length: data.birth_date ? data.birth_date.length : 0,
                    warranty_date_length: data.warranty_date ? data.warranty_date.length : 0
                });
                
                // Build form HTML
                const formHtml = `
                    <form id="editInvoiceForm" onsubmit="saveInvoiceEdit(event, ${customerId})">
                        <input type="hidden" name="customer_id" value="${customerId}">
                        
                        <!-- Customer Info -->
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">نام مشتری <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="customer_name" value="${escapeHtml(data.customer_name)}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">شماره تلفن <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="customer_phone" value="${escapeHtml(data.customer_phone)}" required>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">کد ملی</label>
                                <input type="text" class="form-control" name="national_id" value="${escapeHtml(data.national_id)}" maxlength="10">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">آدرس</label>
                                <input type="text" class="form-control" name="address" value="${escapeHtml(data.address || '')}">
                            </div>
                        </div>
                        
                        <!-- Amount Info -->
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label class="form-label">مبلغ کل (ریال) <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="total_amount" value="${escapeHtml(data.total_amount)}" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">مبلغ تخفیف (ریال)</label>
                                <input type="text" class="form-control" name="discount_amount" value="${escapeHtml(data.discount_amount)}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">تخفیف درصد (%)</label>
                                <input type="number" step="0.01" min="0" max="100" class="form-control" name="discount_percent" value="${escapeHtml(data.discount_percent || '')}">
                            </div>
                        </div>
                        
                        <!-- Dates -->
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">تاریخ تولد</label>
                                <input type="text" class="form-control" name="birth_date" value="${escapeHtml(data.birth_date || '')}" placeholder="مثال: 1403/01/15">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">تاریخ گارانتی</label>
                                <input type="text" class="form-control" name="warranty_date" value="${escapeHtml(data.warranty_date || '')}" placeholder="مثال: 1403/01/15">
                            </div>
                        </div>
                        
                        <!-- Battery Info -->
                        <h6 class="mt-4 mb-3"><i class="fas fa-battery-full"></i> اطلاعات باطری</h6>
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label class="form-label">نوع باطری نو</label>
                                <input type="text" class="form-control" name="new_battery_type" value="${escapeHtml(data.new_battery_type || '')}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">آمپر باطری نو</label>
                                <input type="text" class="form-control" name="new_battery_ampere" value="${escapeHtml(data.new_battery_ampere || '')}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">سریال باطری</label>
                                <input type="text" class="form-control" name="battery_serial_number" value="${escapeHtml(data.battery_serial_number || '')}">
                            </div>
                        </div>
                        
                        <!-- Used Battery -->
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">باطری فرسوده دریافت شد؟</label>
                                <select class="form-select" name="used_battery_received">
                                    <option value="0" ${data.used_battery_received == 0 ? 'selected' : ''}>خیر</option>
                                    <option value="1" ${data.used_battery_received == 1 ? 'selected' : ''}>بله</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">نوع باطری فرسوده</label>
                                <input type="text" class="form-control" name="used_battery_type" value="${escapeHtml(data.used_battery_type || '')}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">آمپر باطری فرسوده</label>
                                <input type="text" class="form-control" name="used_battery_ampere" value="${escapeHtml(data.used_battery_ampere || '')}">
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-12">
                                <label class="form-label">توضیحات باطری فرسوده</label>
                                <textarea class="form-control" name="used_battery_desc" rows="2">${escapeHtml(data.used_battery_desc || '')}</textarea>
                            </div>
                        </div>
                        
                        <!-- Payment Methods -->
                        <hr class="my-4">
                        <h6 class="mb-3"><i class="fas fa-money-bill-wave"></i> روش‌های پرداخت</h6>
                        
                        <!-- Payment Type Checkboxes -->
                        <div class="row mb-3">
                            <div class="col-12">
                                <label class="form-label">نوع پرداخت (می‌توانید چند مورد انتخاب کنید)</label>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="checkbox" id="payment_cash_check" ${parseInt(data.payment_cash.replace(/,/g, '')) > 0 ? 'checked' : ''}>
                                    <label class="form-check-label" for="payment_cash_check">نقدی</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="checkbox" id="payment_card_check" ${parseInt(data.payment_card.replace(/,/g, '')) > 0 ? 'checked' : ''}>
                                    <label class="form-check-label" for="payment_card_check">کارت به کارت</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="checkbox" id="payment_check_check" ${parseInt(data.payment_check.replace(/,/g, '')) > 0 ? 'checked' : ''}>
                                    <label class="form-check-label" for="payment_check_check">چک</label>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Cash Payment Section -->
                        <div id="cash_payment_section" class="payment-section mb-3" style="display: ${parseInt(data.payment_cash.replace(/,/g, '')) > 0 ? 'block' : 'none'};">
                            <div class="alert alert-info py-2 mb-2">
                                <strong>💰 پرداخت نقدی</strong>
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <label class="form-label">مبلغ نقدی (ریال)</label>
                                    <input type="text" class="form-control" name="payment_cash" value="${escapeHtml(data.payment_cash)}">
                                </div>
                            </div>
                        </div>
                        
                        <!-- Card Payment Section -->
                        <div id="card_payment_section" class="payment-section mb-3" style="display: ${parseInt(data.payment_card.replace(/,/g, '')) > 0 ? 'block' : 'none'};">
                            <div class="alert alert-info py-2 mb-2">
                                <strong>💳 پرداخت کارتی</strong>
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <label class="form-label">مبلغ کارتی (ریال)</label>
                                    <input type="text" class="form-control" name="payment_card" value="${escapeHtml(data.payment_card)}">
                                </div>
                            </div>
                        </div>
                        
                        <!-- Check Payment Section -->
                        <div id="check_payment_section" class="payment-section mb-3" style="display: ${parseInt(data.payment_check.replace(/,/g, '')) > 0 ? 'block' : 'none'};">
                            <div class="alert alert-info py-2 mb-2">
                                <strong>📝 پرداخت با چک</strong>
                            </div>
                            ${generateChecksHtml(data)}
                        </div>
                        
                        <!-- Notes -->
                        <div class="row mb-3">
                            <div class="col-md-12">
                                <label class="form-label">یادداشت‌ها</label>
                                <textarea class="form-control" name="notes" rows="3">${escapeHtml(data.notes || '')}</textarea>
                            </div>
                        </div>
                        
                        <div class="d-flex gap-2 justify-content-end mt-4">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> ذخیره تغییرات
                            </button>
                        </div>
                    </form>
                `;
                
                editModalBody.innerHTML = formHtml;
                
                // Add event listeners for payment method checkboxes
                setupPaymentMethodHandlers();
                
            } catch (error) {
                console.error('Error loading invoice data:', error);
                document.getElementById('editInvoiceContent').innerHTML = 
                    '<div class="alert alert-danger">خطا در بارگذاری اطلاعات: ' + error.message + '</div>';
            }
        }
        
        // Save Invoice Edit
        async function saveInvoiceEdit(event, customerId) {
            event.preventDefault();
            
            const form = event.target;
            const formData = new FormData(form);
            
            // Add payment_method based on checkboxes
            const paymentMethods = [];
            if (document.getElementById('payment_cash_check')?.checked) {
                paymentMethods.push('cash');
            }
            if (document.getElementById('payment_card_check')?.checked) {
                paymentMethods.push('card');
            }
            if (document.getElementById('payment_check_check')?.checked) {
                paymentMethods.push('check');
            }
            formData.append('payment_method', paymentMethods.join(','));
            
            const submitBtn = form.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            
            try {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> در حال ذخیره...';
                
                const response = await fetch('ajax/save_invoice_edit.php', {
                    method: 'POST',
                    body: formData
                });
                
                // Check if response is OK
                if (!response.ok) {
                    const errorText = await response.text();
                    console.error('HTTP Error:', response.status, errorText);
                    throw new Error(`HTTP ${response.status}: ${errorText.substring(0, 100)}`);
                }
                
                // Get response text first to check if it's valid JSON
                const responseText = await response.text();
                let result;
                
                try {
                    result = JSON.parse(responseText);
                } catch (parseError) {
                    console.error('JSON Parse Error:', parseError);
                    console.error('Response text:', responseText);
                    throw new Error('پاسخ نامعتبر از سرور: ' + responseText.substring(0, 200));
                }
                
                // Log result for debugging
                console.log('Save invoice response:', result);
                
                if (result.success) {
                    alert('فاکتور با موفقیت بروزرسانی شد');
                    // Reload page to show updated data
                    window.location.reload();
                } else {
                    let errorMsg = result.message || 'خطای نامشخص';
                    if (result.error_details) {
                        console.error('Error details:', result.error_details);
                        errorMsg += '\n\nجزئیات: ' + result.error_details.message;
                    }
                    alert('خطا در ذخیره: ' + errorMsg);
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                }
            } catch (error) {
                console.error('Error saving invoice:', error);
                console.error('Error details:', {
                    message: error.message,
                    stack: error.stack,
                    response: error.response
                });
                
                let errorMessage = 'خطا در ذخیره: ';
                if (error.message) {
                    errorMessage += error.message;
                } else {
                    errorMessage += 'خطای نامشخص - لطفا کنسول مرورگر را بررسی کنید';
                }
                
                alert(errorMessage);
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            }
        }
        
        // Helper function to escape HTML
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        // Generate HTML for all 5 checks - always show all 5 so users can add/edit any
        function generateChecksHtml(data) {
            let html = '';
            // Always show all 5 checks so users can add/edit any of them
            for (let i = 1; i <= 5; i++) {
                if (i > 1) {
                    html += '<hr class="my-3">';
                }
                html += `
                    <div class="mt-2">
                        <strong>چک شماره ${i}</strong>
                        <div class="row mt-2">
                            <div class="col-md-3">
                                <label class="form-label">مبلغ (ریال)</label>
                                <input type="text" class="form-control" name="check_${i}_amount" value="${escapeHtml(data['check_' + i + '_amount'] || '0')}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">نام بانک</label>
                                <input type="text" class="form-control" name="check_${i}_bank_name" value="${escapeHtml(data['check_' + i + '_bank_name'] || '')}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">شماره چک</label>
                                <input type="text" class="form-control" name="check_${i}_serial_number" value="${escapeHtml(data['check_' + i + '_serial_number'] || '')}">
                            </div>
                        </div>
                        <div class="row mt-2">
                            <div class="col-md-6">
                                <label class="form-label">تاریخ دریافت</label>
                                <input type="text" class="form-control" name="check_${i}_received_date" value="${escapeHtml(data['check_' + i + '_received_date'] || '')}" placeholder="مثال: 1403/01/15">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">تاریخ سررسید</label>
                                <input type="text" class="form-control" name="check_${i}_due_date" value="${escapeHtml(data['check_' + i + '_due_date'] || '')}" placeholder="مثال: 1403/01/15">
                            </div>
                        </div>
                    </div>
                `;
            }
            return html;
        }
        
        // Setup payment method checkbox handlers
        function setupPaymentMethodHandlers() {
            const cashCheck = document.getElementById('payment_cash_check');
            const cardCheck = document.getElementById('payment_card_check');
            const checkCheck = document.getElementById('payment_check_check');
            
            const cashSection = document.getElementById('cash_payment_section');
            const cardSection = document.getElementById('card_payment_section');
            const checkSection = document.getElementById('check_payment_section');
            
            if (cashCheck && cashSection) {
                cashCheck.addEventListener('change', function() {
                    cashSection.style.display = this.checked ? 'block' : 'none';
                });
            }
            
            if (cardCheck && cardSection) {
                cardCheck.addEventListener('change', function() {
                    cardSection.style.display = this.checked ? 'block' : 'none';
                });
            }
            
            if (checkCheck && checkSection) {
                checkCheck.addEventListener('change', function() {
                    checkSection.style.display = this.checked ? 'block' : 'none';
                });
            }
        }
    </script>
    
    <!-- Edit Invoice Modal -->
    <div class="modal fade" id="editInvoiceModal" tabindex="-1" aria-labelledby="editInvoiceModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background: #094251; color: #fff;">
                    <h5 class="modal-title" id="editInvoiceModalLabel">
                        <i class="fas fa-edit"></i> ویرایش فاکتور
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="بستن"></button>
                </div>
                <div class="modal-body" id="editInvoiceContent" style="max-height: 80vh; overflow-y: auto;">
                    <!-- Content will be populated by JavaScript -->
                </div>
            </div>
        </div>
    </div>
    
    <style>
        #editInvoiceModal .modal-body {
            padding: 20px;
        }
        
        #editInvoiceModal .payment-section {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            background: #f8f9fa;
        }
        
        #editInvoiceModal .form-label {
            font-weight: 500;
            margin-bottom: 5px;
        }
        
        #editInvoiceModal .form-control,
        #editInvoiceModal .form-select {
            margin-bottom: 10px;
        }
    </style>
</body>
</html>


<?php
/**
 * دریافت لیست همکاران
 */
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/includes/jalali_date.php';

// شروع session اگر شروع نشده
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'html' => ''];

try {
    $db = Database::getInstance();
    
    // دریافت آمار کلی همکاران
    $db->query("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN role = 'collaborator' THEN 1 ELSE 0 END) as collaborators,
            SUM(CASE WHEN role = 'partner' THEN 1 ELSE 0 END) as partners
        FROM users 
        WHERE role IN ('collaborator', 'partner')
    ");
    $stats = $db->getOne();
    
    // دریافت لیست همکاران
    $db->query("
        SELECT 
            id, name, email, role, created_at
        FROM users 
        WHERE role IN ('collaborator', 'partner')
        ORDER BY created_at DESC
    ");
    $coworkers = $db->getAll();
    
    // تولید HTML
    $html = '';
    
    // آمار کلی
    $html .= '<div class="stats-grid">';
    $html .= '<div class="stat-card">';
    $html .= '<div class="stat-icon"><i class="fas fa-users"></i></div>';
    $html .= '<div class="stat-content">';
    $html .= '<div class="stat-number">' . $stats['total'] . '</div>';
    $html .= '<div class="stat-label">کل همکاران</div>';
    $html .= '</div>';
    $html .= '</div>';
    
    $html .= '<div class="stat-card">';
    $html .= '<div class="stat-icon"><i class="fas fa-handshake"></i></div>';
    $html .= '<div class="stat-content">';
    $html .= '<div class="stat-number">' . $stats['collaborators'] . '</div>';
    $html .= '<div class="stat-label">همکاران</div>';
    $html .= '</div>';
    $html .= '</div>';
    
    $html .= '<div class="stat-card">';
    $html .= '<div class="stat-icon"><i class="fas fa-building"></i></div>';
    $html .= '<div class="stat-content">';
    $html .= '<div class="stat-number">' . $stats['partners'] . '</div>';
    $html .= '<div class="stat-label">شرکا</div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</div>';
    
    // جدول همکاران
    if (empty($coworkers)) {
        $html .= '<div class="empty-state">';
        $html .= '<i class="fas fa-user-friends"></i>';
        $html .= '<h3>هیچ همکاری یافت نشد</h3>';
        $html .= '<p>هنوز هیچ همکاری در سیستم ثبت نشده است</p>';
        $html .= '<button class="btn btn-primary" onclick="managerTabNav.showAddCoworkerModal()">';
        $html .= '<i class="fas fa-plus"></i> افزودن همکار جدید';
        $html .= '</button>';
        $html .= '</div>';
    } else {
        $html .= '<div class="table-container">';
        $html .= '<table class="manager-table">';
        $html .= '<thead>';
        $html .= '<tr>';
        $html .= '<th>نام کامل</th>';
        $html .= '<th>شماره تماس</th>';
        $html .= '<th>نقش</th>';
        $html .= '<th>تاریخ عضویت</th>';
        $html .= '<th style="text-align:center">عملیات</th>';
        $html .= '</tr>';
        $html .= '</thead>';
        $html .= '<tbody>';
        
        foreach ($coworkers as $coworker) {
            $roleText = ($coworker['role'] === 'collaborator') ? 'همکار' : 'شریک';
            $roleClass = ($coworker['role'] === 'collaborator') ? 'status-active' : 'status-partner';
            
            $html .= '<tr>';
            $html .= '<td>';
            $html .= '<div class="manager-name">' . htmlspecialchars($coworker['name']) . '</div>';
            $html .= '</td>';
            $html .= '<td>';
            $html .= '<div class="manager-phone">' . htmlspecialchars($coworker['email']) . '</div>';
            $html .= '</td>';
            $html .= '<td>';
            $html .= '<span class="status-badge ' . $roleClass . '">' . $roleText . '</span>';
            $html .= '</td>';
            $html .= '<td>';
            $html .= '<div class="manager-date">' . gregorianToJalaliDateOnly($coworker['created_at']) . '</div>';
            $html .= '</td>';
            $html .= '<td class="actions">';
            $html .= '<button class="btn-edit edit-coworker-btn" title="ویرایش همکار" data-coworker-id="' . $coworker['id'] . '">';
            $html .= '<i class="fas fa-edit"></i>';
            $html .= '</button>';
            $html .= '<button class="btn-delete delete-coworker-btn" title="حذف همکار" data-coworker-id="' . $coworker['id'] . '">';
            $html .= '<i class="fas fa-trash"></i>';
            $html .= '</button>';
            $html .= '</td>';
            $html .= '</tr>';
        }
        
        $html .= '</tbody>';
        $html .= '</table>';
        $html .= '</div>';
    }
    
    $response['success'] = true;
    $response['html'] = $html;
    
} catch (Exception $e) {
    $response['html'] = '<div class="alert alert-danger">خطا در بارگذاری همکاران: ' . $e->getMessage() . '</div>';
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>

<?php
/**
 * دریافت معرف‌های منیجرها
 */
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/includes/jalali_date.php';

// شروع session اگر شروع نشده
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'html' => ''];
$searchTerm = '';

try {
    $db = Database::getInstance();

    if (isset($_GET['search'])) {
        $searchTerm = trim($_GET['search']);
        if (function_exists('mb_substr')) {
            $searchTerm = mb_substr($searchTerm, 0, 80);
        } else {
            $searchTerm = substr($searchTerm, 0, 80);
        }
    }

    // دریافت معرف‌ها به‌همراه نام مدیر و تعداد فروش‌ها (از جدول customers)
    $conditions = ['1=1'];
    $params = [];

    if ($searchTerm !== '') {
        $params['search_name'] = '%' . $searchTerm . '%';
        $params['search_phone'] = '%' . $searchTerm . '%';
        $params['search_code'] = '%' . $searchTerm . '%';
        $conditions[] = "(r.name LIKE :search_name OR r.phone LIKE :search_phone OR r.referral_code LIKE :search_code)";
    }

    $whereSql = implode(' AND ', $conditions);

    $db->query("SELECT 
            r.id, r.name, r.phone, r.referral_code, r.created_at,
            COALESCE(u.name, 'ادمین') AS manager_name,
            COALESCE(COUNT(c.id), 0) AS total_sales
        FROM referrers r
        LEFT JOIN users u ON u.id = r.manager_id
        LEFT JOIN customers c ON c.referrer_id = r.id
        WHERE {$whereSql}
        GROUP BY r.id, r.name, r.phone, r.referral_code, r.created_at, u.name
        ORDER BY r.id DESC", $params);

    $referrers = $db->getAll();

    // تولید HTML
    $searchValue = htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8');
    $html = '<div class="referrers-list">';
    $html .= '<h2><i class="fas fa-user-tag"></i> معرف‌های اپراتورها</h2>';

    if (empty($referrers)) {
        $html .= '<div class="empty-state">';
        $html .= '<i class="fas fa-user-tag"></i>';
        if ($searchTerm !== '') {
            $html .= '<h3>نتیجه‌ای یافت نشد</h3>';
            $html .= '<p>عبارت "' . $searchValue . '" با هیچ معرفی مطابقت نداشت.</p>';
        } else {
            $html .= '<h3>هیچ معرفی ثبت نشده است</h3>';
            $html .= '<p>معرف‌ها توسط اپراتورها اضافه می‌شوند</p>';
        }
        $html .= '</div>';
    } else {
        // جدول فشرده معرف‌ها
        $html .= '<div class="table-container">';
        $html .= '<table class="manager-table">';
        $html .= '<thead>';
        $html .= '<tr>';
        $html .= '<th style="text-align:center">عملیات</th>';
        $html .= '<th>نام معرف</th>';
        $html .= '<th>مدیر</th>';
        $html .= '<th>شماره تماس</th>';
        $html .= '<th>کد معرف</th>';
        $html .= '<th>تعداد فروش‌ها</th>';
        $html .= '<th>وضعیت</th>';
        $html .= '</tr>';
        $html .= '</thead>';
        $html .= '<tbody>';

        foreach ($referrers as $referrer) {
            $html .= '<tr>';
            // عملیات
            $html .= '<td class="actions">';
            $html .= '<button class="btn-edit ref-edit-btn" data-referrer-id="' . $referrer['id'] . '" title="ویرایش معرف"><i class="fas fa-edit"></i></button>';
            $html .= '<button class="btn-delete ref-delete-btn" data-referrer-id="' . $referrer['id'] . '" title="حذف معرف"><i class="fas fa-trash"></i></button>';
            $html .= '<button class="btn-view ref-stats-btn" data-referrer-id="' . $referrer['id'] . '" title="مشاهده آمار"><i class="fas fa-eye"></i></button>';
            $html .= '</td>';
            // نام معرف
            $html .= '<td><div class="manager-name">' . htmlspecialchars($referrer['name']) . '</div></td>';
            // مدیر (طلایی برای خوانایی)
            $html .= '<td style="color:#FFD166;font-weight:600;">' . htmlspecialchars($referrer['manager_name']) . '</td>';
            // شماره تماس (روشن برای خوانایی روی تم تیره)
            $html .= '<td style="color:#F9FAFB;font-weight:500;"><div class="manager-phone">' . htmlspecialchars($referrer['phone']) . '</div></td>';
            // کد معرف
            $html .= '<td>';
            if (!empty($referrer['referral_code'])) {
                $html .= '<code style="background: #e3f2fd; padding: 4px 8px; border-radius: 4px; color: #1976d2; font-weight: 600;">';
                $html .= htmlspecialchars($referrer['referral_code']);
                $html .= '</code>';
            } else {
                $html .= '<span style="color: #999;">-</span>';
            }
            $html .= '</td>';
            // تعداد فروش‌ها
            $html .= '<td style="text-align:center;color:#094251;font-weight:600;">' . intval($referrer['total_sales']) . '</td>';
            // وضعیت (پیش‌فرض فعال)
            $statusBadge = '<span class="status-badge status-active">فعال</span>';
            $html .= '<td>' . $statusBadge . '</td>';
            $html .= '</tr>';
        }

        $html .= '</tbody>';
        $html .= '</table>';
        $html .= '</div>';
    }

    $html .= '</div>';

    $response['success'] = true;
    $response['html'] = $html;

} catch (Exception $e) {
    $response['html'] = '<div class="alert alert-danger">خطا در بارگذاری معرف‌ها: ' . $e->getMessage() . '</div>';
}

echo json_encode($response);
?>

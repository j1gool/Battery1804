<?php
/**
 * جستجوی ساده معرف‌ها برای اتوکامپلیت فاکتور
 * GET: q (query string)
 * Response: { success: bool, referrers: [ {id,name,phone,referral_code} ] }
 */
require_once dirname(__DIR__) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
	// شروع جلسه برای استفاده از توکن/دسترسی در صورت نیاز
	if (session_status() === PHP_SESSION_NONE) {
		session_start();
	}

	$q = isset($_GET['q']) ? trim($_GET['q']) : '';
	if ($q === '' || mb_strlen($q) < 2) {
		echo json_encode(['success' => true, 'referrers' => []], JSON_UNESCAPED_UNICODE);
		exit;
	}

	// نرمال‌سازی اعداد فارسی/عربی
	$faDigits = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
	$enDigits = ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'];
	$q_norm = str_replace($faDigits, $enDigits, $q);
	$like1 = '%' . $q . '%';
	$like2 = '%' . $q_norm . '%';

    $db = Database::getInstance();
    
    // جستجوی معرف‌ها (نام، شماره، یا کد معرف)
    $db->query(
        "SELECT 
            r.id, r.name, r.phone, r.referral_code,
            COALESCE(u.name, 'ادمین') AS manager_name,
            'referrer' AS type
         FROM referrers r
         LEFT JOIN users u ON u.id = r.manager_id
         WHERE r.name LIKE :q1 
            OR r.phone LIKE :q2
            OR r.referral_code LIKE :q3
         ORDER BY r.name ASC
         LIMIT 10",
        ['q1' => $like1, 'q2' => $like2, 'q3' => $like1]
    );
	$referrers = $db->getAll() ?: [];
    
    // جستجوی منیجرها (برای فروش مستقیم) - نام، شماره، یا کد منیجر
    $db->query(
        "SELECT 
            id, name, phone, referral_code,
            'manager' AS type
         FROM users
         WHERE role = 'manager' 
           AND (name LIKE :q1 OR phone LIKE :q2 OR referral_code LIKE :q3)
         ORDER BY name ASC
         LIMIT 5",
        ['q1' => $like1, 'q2' => $like2, 'q3' => $like1]
    );
    $managers = $db->getAll() ?: [];
    
    // ترکیب نتایج - ابتدا معرف‌ها سپس منیجرها
    $results = [];
    
    // اضافه کردن معرف‌ها
    foreach ($referrers as $r) {
        $results[] = [
            'id' => (int)$r['id'],
            'name' => (string)($r['name'] ?? ''),
            'phone' => (string)($r['phone'] ?? ''),
            'referral_code' => (string)($r['referral_code'] ?? ''),
            'manager_name' => 'مدیر: ' . (string)($r['manager_name'] ?? 'ادمین'),
            'type' => 'referrer',
            'is_direct_sale' => false
        ];
    }
    
    // اضافه کردن منیجرها (فروش مستقیم)
    foreach ($managers as $m) {
        $results[] = [
            'id' => 'M_' . (int)$m['id'], // پیشوند M_ برای تشخیص منیجر
            'name' => (string)($m['name'] ?? ''),
            'phone' => (string)($m['phone'] ?? ''),
            'referral_code' => '',
            'manager_name' => '⭐ فروش مستقیم',
            'type' => 'manager',
            'is_direct_sale' => true
        ];
    }

	echo json_encode([
		'success' => true,
        'referrers' => $results
	], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
	Utils::logSystem('search_referrers_simple error: ' . $e->getMessage(), 'error');
	echo json_encode(['success' => false, 'referrers' => [], 'message' => 'server_error'], JSON_UNESCAPED_UNICODE);
}

<?php
/**
 * افزودن سریع معرف (public) برای استفاده در invoice_new.php
 * POST: name, phone, [referral_code]
 * Response: { status: 'success'|'error', id?, name?, msg? }
 */
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/SMSHelper.php';

header('Content-Type: application/json; charset=utf-8');

try {
	if (session_status() === PHP_SESSION_NONE) {
		session_start();
	}
	$name  = trim($_POST['name'] ?? '');
	$phone = trim($_POST['phone'] ?? '');
	$code  = trim($_POST['referral_code'] ?? '');

	if ($name === '' || $phone === '') {
		echo json_encode(['status' => 'error', 'msg' => 'empty'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$db = Database::getInstance();
	
	// بررسی اینکه شماره تلفن متعلق به یک منیجر نباشد
	$db->query('SELECT id, name FROM users WHERE phone = :phone AND role = :role LIMIT 1', ['phone' => $phone, 'role' => 'manager']);
	if ($db->rowCount() > 0) {
		echo json_encode(['status' => 'error', 'msg' => 'manager_phone'], JSON_UNESCAPED_UNICODE);
		exit;
	}
	
	// duplicate check by phone
	$db->query('SELECT id FROM referrers WHERE phone = :phone LIMIT 1', ['phone' => $phone]);
	if ($db->rowCount() > 0) {
		echo json_encode(['status' => 'error', 'msg' => 'duplicate'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	// اگر کد معرف خالی باشد، از شماره تماس استفاده کن
	if ($code === '') {
		$code = $phone;
	}
	
	// بررسی تکراری نبودن کد معرف
	$db->query('SELECT id FROM referrers WHERE referral_code = :code LIMIT 1', ['code' => $code]);
	if ($db->rowCount() > 0) {
		echo json_encode(['status' => 'error', 'msg' => 'code_exists'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$db->query(
		"INSERT INTO referrers (name, phone, referral_code, manager_id, created_at) 
		 VALUES (:name, :phone, :code, NULL, NOW())",
		['name' => $name, 'phone' => $phone, 'code' => $code]
	);
	$id = $db->lastInsertId();
	
	// ارسال پیامک در پس‌زمینه (بدون منتظر ماندن)
	register_shutdown_function(function() use ($name, $code, $phone) {
		try {
			if (class_exists('SMSHelper')) {
				require_once dirname(__DIR__) . '/includes/SMSHelper.php';
				$smsHelper = new SMSHelper();
				$smsResult = $smsHelper->sendReferrerWelcome($name, $code, $phone);
				
				if (isset($smsResult['error'])) {
					Utils::logSystem("خطا در ارسال پیامک خوش‌آمدگویی معرف {$name} ({$phone}): " . $smsResult['error'], 'sms_warning');
				} else {
					Utils::logSystem("پیامک خوش‌آمدگویی برای معرف {$name} ({$phone}) ارسال شد", 'sms_success');
				}
			}
		} catch (Exception $e) {
			Utils::logSystem("خطا در ارسال پیامک: " . $e->getMessage(), 'sms_error');
		}
	});
	
	echo json_encode(['status' => 'success', 'id' => (int)$id, 'name' => $name], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
	Utils::logSystem('add_referrer_public error: ' . $e->getMessage(), 'error');
	echo json_encode(['status' => 'error', 'msg' => 'server_error'], JSON_UNESCAPED_UNICODE);
}

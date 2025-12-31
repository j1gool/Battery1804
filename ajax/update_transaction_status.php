<?php
// ajax/update_shipping_status.php
require_once dirname(__DIR__) . '/config.php';

// Start session to validate CSRF
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// --- Basic Security Checks ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
    echo json_encode(['success' => false, 'message' => 'خطای امنیتی. لطفا صفحه را رفرش کنید.']);
    exit;
}
// --- End Security Checks ---


$customerId = isset($_POST['customer_id']) ? (int)$_POST['customer_id'] : 0;
$newStatus = isset($_POST['status']) ? Utils::sanitize($_POST['status']) : '';

$allowedStatuses = ['در انتظار', 'در حال بسته‌بندی', 'ارسال شده', 'تحویل داده شد', 'لغو شده'];
if ($customerId <= 0 || !in_array($newStatus, $allowedStatuses)) {
    echo json_encode(['success' => false, 'message' => 'اطلاعات ارسالی نامعتبر است.']);
    exit;
}

try {
    $db = Database::getInstance();
    $db->query("UPDATE customers SET shipping_status = :status WHERE id = :id", [
        'status' => $newStatus,
        'id' => $customerId
    ]);

    // Determine badge color for the frontend
    $statusColorMap = [
        'در انتظار' => 'badge-secondary',
        'در حال بسته‌بندی' => 'badge-info',
        'ارسال شده' => 'badge-primary',
        'تحویل داده شد' => 'badge-success',
        'لغو شده' => 'badge-danger'
    ];
    $badgeClass = $statusColorMap[$newStatus] ?? 'badge-light';

    echo json_encode(['success' => true, 'badgeClass' => $badgeClass]);

} catch (PDOException $e) {
    // Log the error for debugging
    Utils::logSystem("Failed to update shipping status: " . $e->getMessage(), 'error');
    echo json_encode(['success' => false, 'message' => 'خطای پایگاه داده رخ داد.']);
}
?>

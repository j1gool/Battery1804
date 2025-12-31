<?php
/**
 * خروجی CSV از مشتریان برای ادغام با سیستم حسابداری پیشرو
 */
require_once 'config.php';

// بررسی دسترسی کاربر
checkAccess();

$db = Database::getInstance();

// بررسی فیلترهای جستجو
$search = isset($_GET['search']) ? trim(Utils::sanitize($_GET['search'])) : '';
$searchCondition = '';
$params = [];

if (!empty($search)) {
    $searchCondition = "WHERE TRIM(name) LIKE :search OR TRIM(phone) LIKE :search OR TRIM(national_id) LIKE :search OR TRIM(invoice_number) LIKE :search";
    $params['search'] = "%$search%";
}

// دریافت همه مشتریان با تمام ستون‌های مورد نیاز
$db->query("
    SELECT name, phone, email, address, national_id, birth_date, purchase_date, warranty_date, referrer_id, 
           organization_id, invoice_number, products_description, total_amount, discount_amount, payment_method, notes
    FROM customers 
    $searchCondition
    ORDER BY purchase_date DESC
", $params);
$customers = $db->getAll();

// تنظیم هدرهای HTTP برای خروجی CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="customers_' . date('Ymd_His') . '.csv"');

// اضافه کردن BOM برای پشتیبانی از UTF-8 در اکسل
echo "\xEF\xBB\xBF";

// ایجاد فایل خروجی
$output = fopen('php://output', 'w');

// هدرهای CSV سازگار با پیشرو (اینجا باید با مستندات پیشرو تطبیق داده شود)
fputcsv($output, [
    'CustomerName',          // نام و نام خانوادگی
    'Phone',                // شماره تماس
    'Email',                // ایمیل
    'Address',              // آدرس
    'NationalID',           // کد ملی
    'BirthDate',            // تاریخ تولد
    'InvoiceDate',          // تاریخ فاکتور (خرید)
    'WarrantyDate',         // تاریخ گارانتی
    'ReferralCode',         // کد معرف
    'OrganizationID',       // شناسه ارگان
    'InvoiceNumber',        // شماره فاکتور
    'Description',          // شرح کالا/خدمات
    'Total',                // مبلغ کل
    'Discount',             // مبلغ تخفیف
    'PaymentMethod',        // روش پرداخت
    'Notes'                 // یادداشت
]);

// نوشتن داده‌های مشتریان
foreach ($customers as $customer) {
    // دریافت کد معرف
    $referralCode = '';
    if ($customer['referrer_id']) {
        $db->query("SELECT referral_code FROM referrers WHERE id = :id", ['id' => $customer['referrer_id']]);
        $referrer = $db->getOne();
        $referralCode = $referrer['referral_code'] ?? '';
    }

    // تبدیل تاریخ‌ها به فرمت شمسی
    $birthDate = !empty($customer['birth_date']) ? JalaliDate::toJalali($customer['birth_date']) : '';
    $purchaseDate = !empty($customer['purchase_date']) ? JalaliDate::toJalali($customer['purchase_date']) : '';
    $warrantyDate = !empty($customer['warranty_date']) ? JalaliDate::toJalali($customer['warranty_date']) : '';

    // نوشتن ردیف داده
    fputcsv($output, [
        $customer['name'],
        $customer['phone'],
        $customer['email'] ?? '',
        $customer['address'] ?? '',
        $customer['national_id'] ?? '',
        $birthDate,
        $purchaseDate,
        $warrantyDate,
        $referralCode,
        $customer['organization_id'] ?? '',
        $customer['invoice_number'] ?? '',
        $customer['products_description'] ?? '',
        $customer['total_amount'] ?? 0,
        $customer['discount_amount'] ?? 0,
        $customer['payment_method'] ?? '',
        $customer['notes'] ?? ''
    ]);
}

// ثبت لاگ سیستم
Utils::logSystem("خروجی CSV از " . count($customers) . " مشتری برای پیشرو توسط کاربر دریافت شد.", 'info', $_SESSION['user_id'] ?? null);

// بستن فایل و پایان اسکریپت
fclose($output);
exit;
?>
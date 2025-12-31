<?php
/**
 * پنل مدیریت معرف‌های منیجر
 * نمایش لیست معرف‌ها و آمار آن‌ها
 */
require_once dirname(dirname(__DIR__)) . '/config.php';

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی منیجر
if (!isLoggedIn() || $_SESSION['role'] !== 'manager') {
    redirect('../../login.php');
}

$db = Database::getInstance();
$managerId = $_SESSION['user_id'];

// دریافت نرخ کمیسیون معرف از جدول تنظیمات
$db->query("
    SELECT setting_value 
    FROM commission_settings 
    WHERE setting_key = 'referrer_percentage' 
    LIMIT 1
");
$referrerRate = $db->getOne();
$referrerPercentage = !empty($referrerRate) ? floatval($referrerRate['setting_value']) : 0;

// محاسبه نرخ کمیسیون (تبدیل درصد به اعشار)
$commissionRate = $referrerPercentage / 100;

// دریافت لیست معرف‌های منیجر فعلی با آمار فروش
$searchTerm = '';
$searchSql = '';
$searchParams = [];

if (isset($_GET['search'])) {
    $searchTerm = trim($_GET['search']);
    if ($searchTerm !== '') {
        $searchSql = " AND (
            r.name LIKE :search_name OR 
            r.phone LIKE :search_phone OR 
            r.referral_code LIKE :search_code
        )";
        $searchLike = '%' . $searchTerm . '%';
        $searchParams = [
            'search_name' => $searchLike,
            'search_phone' => $searchLike,
            'search_code' => $searchLike,
        ];
    }
}

$queryParams = [
    'managerId' => $managerId,
    'rate1' => $commissionRate,
    'rate2' => $commissionRate,
    'rate3' => $commissionRate,
] + $searchParams;

$db->query("
    SELECT 
        r.*,
        COUNT(c.id) as total_sales,
        SUM(c.total_amount - COALESCE(c.discount_amount, 0)) as total_sales_amount,
        SUM((c.total_amount - COALESCE(c.discount_amount, 0)) * :rate1) as total_commission,
        SUM(CASE WHEN c.payment_credit > 0 THEN (c.total_amount - COALESCE(c.discount_amount, 0)) * :rate2 ELSE 0 END) as pending_commission,
        SUM(CASE WHEN c.payment_credit = 0 THEN (c.total_amount - COALESCE(c.discount_amount, 0)) * :rate3 ELSE 0 END) as settled_commission,
        MAX(c.created_at) as last_sale_date
    FROM referrers r
    LEFT JOIN customers c ON c.referrer_id = r.id
    WHERE r.manager_id = :managerId
    $searchSql
    GROUP BY r.id
    ORDER BY 
        CASE 
            WHEN r.referral_code REGEXP '^[0-9]+$' THEN CAST(r.referral_code AS UNSIGNED)
            ELSE 0
        END DESC,
        r.created_at DESC
", $queryParams);

$referrers = $db->getAll();

// دریافت آمار کلی منیجر فعلی
$db->query("
    SELECT 
        COUNT(DISTINCT r.id) as total_referrers,
        COUNT(c.id) as total_sales,
        SUM(c.total_amount - COALESCE(c.discount_amount, 0)) as total_sales_amount,
        SUM((c.total_amount - COALESCE(c.discount_amount, 0)) * :rate1) as total_commission,
        SUM(CASE WHEN c.payment_credit > 0 THEN (c.total_amount - COALESCE(c.discount_amount, 0)) * :rate2 ELSE 0 END) as pending_commission
    FROM referrers r
    LEFT JOIN customers c ON c.referrer_id = r.id
    WHERE r.manager_id = :managerId
", [
    'managerId' => $managerId,
    'rate1' => $commissionRate,
    'rate2' => $commissionRate
]);

$stats = $db->getOne();

$searchValue = htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8');

$formatNumber = function ($value, $decimals = 0) {
    if ($value === null || $value === '') {
        $value = 0;
    }
    return number_format((float)$value, $decimals);
};

$pageTitle = 'مدیریت معرف‌های من';
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> | <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="../../assets/fontawesome/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../css/style.css" rel="stylesheet">
    <link href="../../css/sidebar-styles.css" rel="stylesheet">
    <link href="../../css/space-optimization.css" rel="stylesheet">
    <!-- Mobile Menu CSS -->
    <link href="../assets/css/mobile_menu.css" rel="stylesheet">
    <style>
        /* Hide old menu toggle button and sidebar in mobile */
        @media (max-width: 768px) {
            .menu-toggle {
                display: none !important;
            }
            .sidebar {
                display: none !important;
            }
            .dashboard-layout .sidebar {
                display: none !important;
            }
        }
        .main-content {
            padding: 0.75rem 1rem !important;
        }
        .referrers-header {
            background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
            color: white;
            border-radius: 10px;
            padding: 1rem 1.25rem;
            margin-bottom: 1rem;
            text-align: center;
        }
        .referrers-header h1 {
            margin: 0 0 0.25rem 0;
            font-size: 1.5rem;
            font-weight: bold;
        }
        .referrers-header p {
            margin: 0;
            opacity: 0.9;
            font-size: 0.9rem;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 0.75rem;
            margin-bottom: 1rem;
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 1rem;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            border-top: 3px solid #007bff;
        }
        .stat-card.referrers {
            border-top-color: #17a2b8;
        }
        .stat-card.sales {
            border-top-color: #28a745;
        }
        .stat-card.commission {
            border-top-color: #ffc107;
        }
        .stat-card.pending {
            border-top-color: #dc3545;
        }
        .stat-number {
            font-size: 1.5rem;
            font-weight: bold;
            color: #333;
            margin-bottom: 0.25rem;
        }
        .stat-label {
            font-size: 0.8rem;
            color: #666;
        }
        .stat-icon {
            font-size: 1.25rem;
            margin-bottom: 0.5rem;
            opacity: 0.7;
        }
        .referrer-list {
            padding: 0;
        }
        .ref-list-toolbar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 0.75rem;
            align-items: center;
            margin-bottom: 0.75rem;
        }
        .ref-search-wrapper {
            width: 100%;
            background: #fff;
            border-radius: 10px;
            border: 1px solid #e5e7eb;
            padding: 0.75rem;
            box-shadow: 0 1px 4px rgba(0,0,0,0.05);
            margin-bottom: 0.75rem;
        }
        .ref-search-form {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .ref-search-form .form-control {
            flex: 1;
            min-width: 200px;
        }
        .ref-search-form button {
            display: flex;
            align-items: center;
            gap: 0.35rem;
        }
        .referrer-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 0.75rem;
        }
        .ref-card {
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.08);
            padding: 0.75rem 1rem;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            border-left: 3px solid #094251;
        }
        .ref-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.12);
        }
        .ref-header {
            display: flex;
            align-items: center;
            font-weight: 600;
            font-size: 0.95rem;
            color: #094251;
            border-bottom: 1px solid #eee;
            padding-bottom: 0.4rem;
            margin-bottom: 0.5rem;
        }
        .ref-icon {
            margin-left: 0.4rem;
            font-size: 1.1rem;
            color: #094251;
        }
        .ref-body p {
            font-size: 0.8rem;
            margin: 0.25rem 0;
            color: #333;
            display: flex;
            align-items: center;
        }
        .ref-body i {
            margin-left: 0.4rem;
            color: #094251;
            width: 14px;
            font-size: 0.75rem;
        }
        .ref-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            margin-top: 0.6rem;
            gap: 0.4rem;
            font-size: 0.75rem;
            color: #094251;
        }
        .ref-stats > div {
            background: #f8f9fa;
            padding: 0.35rem 0.5rem;
            border-radius: 5px;
            text-align: center;
        }
        .ref-stats small {
            display: block;
            color: #666;
            font-size: 0.7rem;
            margin-bottom: 0.1rem;
        }
        
        /* Responsive */
        @media (min-width: 1400px) {
            .referrer-grid {
                grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            }
            .ref-card {
                padding: 1rem 1.25rem;
            }
        }
        @media (min-width: 1920px) {
            .referrer-grid {
                grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            }
        }
        @media (max-width: 767px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 0.5rem;
            }
            .stat-card {
                padding: 0.75rem;
            }
            .stat-number {
                font-size: 1.25rem;
            }
            .stat-label {
                font-size: 0.7rem;
            }
            .referrer-grid {
                grid-template-columns: 1fr;
                gap: 0.5rem;
            }
            .ref-stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        /* عرض و چینش پنل افزودن معرف سمت چپ */
        #addReferrerModal.offcanvas-start { width: 420px; max-width: 90vw; }
    </style>
</head>
<body>
    <!-- Include Mobile Menu -->
    <?php include realpath(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'mobile_menu.php'; ?>

    <div class="dashboard-layout">
        <!-- سایدبار -->
        <?php 
        require_once(dirname(__DIR__) . '/includes/sidebar.php');
        renderSidebar('referrers');
        ?>

        <main class="main-content">
            <div class="referrers-header">
                <h1><i class="fa-solid fa-handshake"></i> مدیریت معرف‌های من</h1>
                <p>لیست معرف‌ها و آمار فروش آن‌ها - <?php echo htmlspecialchars($_SESSION['name']); ?></p>
            </div>

            <!-- آمار کلی -->
            <div class="stats-grid">
                <div class="stat-card referrers">
                    <i class="fa-solid fa-users stat-icon"></i>
                    <div class="stat-number"><?php echo $formatNumber($stats['total_referrers'] ?? 0); ?></div>
                    <div class="stat-label">تعداد معرف‌ها</div>
                </div>
                <div class="stat-card sales">
                    <i class="fa-solid fa-chart-line stat-icon"></i>
                    <div class="stat-number"><?php echo $formatNumber($stats['total_sales'] ?? 0); ?></div>
                    <div class="stat-label">تعداد فروش</div>
                </div>
                <div class="stat-card commission">
                    <i class="fa-solid fa-money-bill-wave stat-icon"></i>
                    <div class="stat-number"><?php echo $formatNumber($stats['total_commission'] ?? 0); ?></div>
                    <div class="stat-label">کل کمیسیون (ریال)</div>
                </div>
                <div class="stat-card pending">
                    <i class="fa-solid fa-clock stat-icon"></i>
                    <div class="stat-number"><?php echo $formatNumber($stats['pending_commission'] ?? 0); ?></div>
                    <div class="stat-label">کمیسیون در انتظار (ریال)</div>
                </div>
            </div>

            <!-- لیست معرف‌ها -->
            <div class="referrer-list">
                <div class="ref-list-toolbar">
                    <h3 style="margin: 0; font-size: 1.1rem;"><i class="fa-solid fa-list"></i> لیست معرف‌ها</h3>
                    <button class="btn btn-primary btn-sm" onclick="showAddReferrerModal()">
                        <i class="fa-solid fa-plus"></i> افزودن
                    </button>
                </div>
                
                <div class="ref-search-wrapper">
                    <form class="ref-search-form" method="GET">
                        <input type="text" name="search" class="form-control" placeholder="جستجو بر اساس نام، شماره یا کد معرف" value="<?php echo $searchValue; ?>">
                        <button type="submit" class="btn btn-success btn-sm"><i class="fa-solid fa-search"></i> جستجو</button>
                        <?php if ($searchTerm !== ''): ?>
                            <a href="referrers_manager.php" class="btn btn-outline-secondary btn-sm">
                                <i class="fa-solid fa-times"></i> حذف فیلتر
                            </a>
                        <?php endif; ?>
                    </form>
                    <?php if ($searchTerm !== ''): ?>
                        <small class="text-muted d-block mt-2">نتایج برای "<strong><?php echo $searchValue; ?></strong>"</small>
                    <?php endif; ?>
                </div>
                
                <?php if (empty($referrers)): ?>
                    <div class="text-center py-4">
                        <i class="fa-solid fa-handshake fa-2x text-muted mb-3"></i>
                        <?php if ($searchTerm !== ''): ?>
                            <p class="text-muted">نتیجه‌ای مطابق با جستجوی شما پیدا نشد.</p>
                        <?php else: ?>
                            <p class="text-muted">هنوز هیچ معرفی ثبت نشده است</p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="referrer-grid">
                        <?php foreach ($referrers as $referrer): ?>
                            <div class="ref-card">
                                <div class="ref-header">
                                    <span class="ref-icon">👤</span>
                                    <span class="ref-name"><?php echo htmlspecialchars($referrer['name']); ?></span>
                                </div>

                                <div class="ref-body">
                                    <p><i class="fa-solid fa-phone"></i> <strong>شماره:</strong> <?php echo htmlspecialchars($referrer['phone']); ?></p>
                                    <p><i class="fa-solid fa-id-card"></i> <strong>کد معرف:</strong> <?php echo htmlspecialchars($referrer['referral_code']); ?></p>
                                    <?php if ($referrer['last_sale_date']): ?>
                                        <p><i class="fa-solid fa-calendar"></i> <strong>آخرین فعالیت:</strong> <?php echo JalaliDate::toJalali($referrer['last_sale_date'], 'Y/m/d'); ?></p>
                                    <?php else: ?>
                                        <p><i class="fa-solid fa-calendar"></i> <strong>آخرین فعالیت:</strong> هنوز فروشی نداشته</p>
                                    <?php endif; ?>
                                </div>

                                <div class="ref-stats">
                                    <div><small>👥 مشتری‌ها:</small> <?php echo $formatNumber($referrer['total_sales']); ?></div>
                                    <div><small>🎯 مبلغ کل:</small> <?php echo $formatNumber($referrer['total_sales_amount']); ?></div>
                                    <div><small>💵 کمیسیون:</small> <?php echo $formatNumber($referrer['total_commission']); ?></div>
                                    <div><small>🕒 در انتظار:</small> <?php echo $formatNumber($referrer['pending_commission']); ?></div>
                                </div>
                                
                                <div class="ref-actions" style="margin-top: 0.5rem; padding-top: 0.5rem; border-top: 1px solid #eee; display: flex; justify-content: flex-end; gap: 0.35rem;">
                                    <button class="btn btn-sm btn-danger" onclick="confirmDeleteReferrer(<?php echo $referrer['id']; ?>, '<?php echo htmlspecialchars($referrer['name'], ENT_QUOTES); ?>')" title="حذف معرف" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;">
                                        <i class="fa-solid fa-trash"></i> حذف
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- پنل سمت چپ افزودن معرف (Offcanvas) -->
    <div class="offcanvas offcanvas-start" tabindex="-1" id="addReferrerModal" aria-labelledby="addReferrerModalLabel">
        <div class="offcanvas-header">
            <h5 class="offcanvas-title" id="addReferrerModalLabel">اضافه کردن معرف جدید</h5>
            <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body">
            <form id="addReferrerForm">
                <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                <div class="mb-3">
                    <label for="referrerName" class="form-label">نام معرف</label>
                    <input type="text" class="form-control" id="referrerName" name="name" required>
                </div>
                <div class="mb-3">
                    <label for="referrerPhone" class="form-label">شماره تلفن</label>
                    <input type="tel" class="form-control" id="referrerPhone" name="phone" required>
                </div>
                <div class="mb-3">
                    <label for="referrerCode" class="form-label">کد معرف</label>
                    <input type="text" class="form-control" id="referrerCode" name="referral_code" placeholder="در حال تولید خودکار...">
                    <small class="text-muted" id="referrerCodeHelp">
                        <i class="fas fa-info-circle"></i> 
                        در حال دریافت کد خودکار...
                    </small>
                </div>
                <div class="d-flex justify-content-between">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="offcanvas">انصراف</button>
                    <button type="submit" class="btn btn-primary">اضافه کردن</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        async function showAddReferrerModal() {
            const oc = new bootstrap.Offcanvas(document.getElementById('addReferrerModal'));
            oc.show();
            
            // دریافت کد معرف پیشنهادی خودکار
            try {
                const response = await fetch('ajax/get_next_referral_code.php');
                const data = await response.json();
                
                if (data.success && data.suggested_code) {
                    // تنظیم کد پیشنهادی در فیلد
                    const codeInput = document.getElementById('referrerCode');
                    codeInput.value = data.suggested_code;
                    codeInput.placeholder = 'کد پیشنهادی: ' + data.suggested_code;
                    
                    // تابع تبدیل اعداد فارسی به انگلیسی
                    const convertPersianToEnglish = (str) => {
                        const persianNumbers = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
                        const arabicNumbers = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
                        let result = String(str);
                        for (let i = 0; i < 10; i++) {
                            result = result.replace(new RegExp(persianNumbers[i], 'g'), i);
                            result = result.replace(new RegExp(arabicNumbers[i], 'g'), i);
                        }
                        return result;
                    };
                    
                    // محاسبه محدوده کد بر اساس کد منیجر
                    const managerCodeEnglish = convertPersianToEnglish(data.manager_code);
                    const baseCode = parseInt(managerCodeEnglish) || 8000;
                    const rangeStart = baseCode + 1;
                    const rangeEnd = baseCode + 999;
                    
                    // به روز رسانی متن راهنما
                    const helpText = document.getElementById('referrerCodeHelp');
                    if (helpText) {
                        helpText.innerHTML = `<i class="fas fa-info-circle"></i> کد خودکار تولید می‌شود (فرمت: ${rangeStart}، ${rangeStart + 1}، ${rangeStart + 2}، ... تا ${rangeEnd})`;
                    }
                    
                    // نمایش پیام راهنما
                    console.log('کد معرف پیشنهادی:', data.suggested_code);
                }
            } catch (error) {
                console.log('خطا در دریافت کد پیشنهادی:', error);
                const helpText = document.getElementById('referrerCodeHelp');
                if (helpText) {
                    helpText.innerHTML = '<i class="fas fa-info-circle"></i> خطا در دریافت کد خودکار';
                }
            }
            
            setTimeout(() => { document.getElementById('referrerName')?.focus(); }, 250);
        }

        // مدیریت فرم اضافه کردن معرف
        document.getElementById('addReferrerForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            
            fetch('ajax/add_referrer.php', {
                method: 'POST',
                credentials: 'include',
                body: formData
            })
            .then(response => {
                console.log('Response status:', response.status);
                console.log('Content-Type:', response.headers.get('content-type'));
                
                // بررسی اینکه پاسخ JSON است
                const contentType = response.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) {
                    return response.text().then(text => {
                        console.error('Non-JSON response:', text);
                        throw new Error('پاسخ غیرمعتبر از سرور: ' + text.substring(0, 200));
                    });
                }
                
                return response.json();
            })
            .then(data => {
                console.log('Response data:', data);
                if (data.success) {
                    alert('✅ معرف با موفقیت اضافه شد\n' + 
                          'نام: ' + data.data.name + '\n' +
                          'شماره: ' + data.data.phone + '\n' +
                          'کد معرف: ' + data.data.referral_code);
                    
                    // پاک کردن فرم
                    document.getElementById('referrerName').value = '';
                    document.getElementById('referrerPhone').value = '';
                    document.getElementById('referrerCode').value = '';
                    
                    // رفرش صفحه برای نمایش معرف جدید
                    location.reload();
                } else {
                    alert('خطا: ' + (data.message || 'خطای نامشخص'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('خطا در ارتباط با سرور: ' + error.message);
            });
        });
        
        // تابع حذف معرف با رمز تأیید
        function confirmDeleteReferrer(referrerId, referrerName) {
            const password = prompt('برای حذف معرف "' + referrerName + '"، رمز تأیید را وارد کنید:');
            
            if (password === null) {
                return; // کاربر انصراف داده
            }
            
            if (password !== '0085') {
                alert('رمز تأیید اشتباه است');
                return;
            }
            
            // دریافت CSRF token
            const csrfToken = document.querySelector('input[name="csrf_token"]')?.value || '';
            
            // درخواست حذف
            fetch('ajax/delete_referrer.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                credentials: 'include',
                body: JSON.stringify({
                    referrer_id: referrerId,
                    csrf_token: csrfToken
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('معرف با موفقیت حذف شد');
                    location.reload();
                } else {
                    alert('خطا: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('خطا در ارتباط با سرور');
            });
        }
    </script>
    
    <!-- Mobile Menu JS -->
    <script src="../assets/js/mobile_menu.js"></script>
</body>
</html>

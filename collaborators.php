<?php
/**
 * صفحه مدیریت همکاران
 */
require_once 'config.php';
require_once 'Manager/includes/sidebar.php';

// بررسی دسترسی کاربر
checkAccess();

// تابع تولید کد همکار تصادفی
function generateCollaboratorCode() {
    $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $code = '';
    
    for ($i = 0; $i < 6; $i++) {
        $code .= $characters[rand(0, strlen($characters) - 1)];
    }
    
    return $code;
}

$db = Database::getInstance();
$alert = '';

// دریافت معیارهای مدال‌ها از تنظیمات
$bronzeMedalThreshold = Settings::get('bronze_medal_threshold', 5);
$silverMedalThreshold = Settings::get('silver_medal_threshold', 10);
$goldMedalThreshold = Settings::get('gold_medal_threshold', 20);

// مقدار آستانه برای جایزه و ارسال پیامک
$rewardThreshold = 5;
$rewardAmount = 700000; // 700,000 تومان

// اضافه کردن فیلد rewarded_purchases به جدول collaborators اگر وجود ندارد
try {
    $db->query("SHOW COLUMNS FROM collaborators LIKE 'rewarded_purchases'");
    if ($db->rowCount() === 0) {
        $db->query("ALTER TABLE collaborators ADD COLUMN rewarded_purchases INT DEFAULT 0");
    }
} catch (PDOException $e) {
    Utils::logSystem('خطا در اضافه کردن فیلد rewarded_purchases: ' . $e->getMessage(), 'error');
}


// تسویه جایزه
if (isset($_POST['reward_collaborator']) && isset($_POST['collaborator_id'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('خطای امنیتی! لطفاً دوباره تلاش کنید.', 'danger');
    } else {
        $collaboratorId = (int)$_POST['collaborator_id'];
        
        try {
            $db->query("SELECT purchase_count, rewarded_purchases FROM (SELECT c.id, (SELECT COUNT(*) FROM purchases p WHERE p.collaborator_id = c.id) as purchase_count, c.rewarded_purchases FROM collaborators c WHERE c.id = :id) as sub", ['id' => $collaboratorId]);
            $collaborator = $db->getOne();
            
            if ($collaborator && ($collaborator['purchase_count'] - $collaborator['rewarded_purchases']) >= $rewardThreshold) {
                $newRewarded = $collaborator['rewarded_purchases'] + (($collaborator['purchase_count'] - $collaborator['rewarded_purchases']) - (($collaborator['purchase_count'] - $collaborator['rewarded_purchases']) % $rewardThreshold));
                $db->query("UPDATE collaborators SET rewarded_purchases = :newRewarded WHERE id = :id", ['newRewarded' => $newRewarded, 'id' => $collaboratorId]);
                
                $alert = Utils::createAlert('جایزه همکار با موفقیت تسویه شد.', 'success');
                redirect('collaborators.php');
            } else {
                $alert = Utils::createAlert('شرایط تسویه جایزه برقرار نیست.', 'warning');
            }
        } catch (PDOException $e) {
            $alert = Utils::createAlert('خطا در تسویه جایزه: ' . $e->getMessage(), 'danger');
        }
    }
}

// افزودن همکار جدید
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_collaborator'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('خطای امنیتی! لطفاً دوباره تلاش کنید.', 'danger');
    } else {
        $name = Utils::sanitize($_POST['name'] ?? '');
        $phone = Utils::sanitize($_POST['phone'] ?? '');
        $nationalId = Utils::sanitize($_POST['national_id'] ?? '');
        
        // اعتبارسنجی
        $errors = [];
        
        if (empty($name)) {
            $errors[] = 'نام و نام خانوادگی الزامی است.';
        }
        
        if (empty($phone)) {
            $errors[] = 'شماره تلفن الزامی است.';
        } elseif (!preg_match('/^(09)[0-9]{9}$/', $phone)) {
            $errors[] = 'فرمت شماره تلفن صحیح نیست.';
        }
        
        if (empty($nationalId)) {
            $errors[] = 'کد ملی الزامی است.';
        } elseif (!preg_match('/^[0-9]{10}$/', $nationalId)) {
            $errors[] = 'فرمت کد ملی صحیح نیست.';
        }
        
        if (count($errors) === 0) {
            try {
                // بررسی تکراری بودن کد ملی
                $db->query("SELECT id FROM collaborators WHERE national_id = :nationalId", ['nationalId' => $nationalId]);
                
                if ($db->rowCount() > 0) {
                    $alert = Utils::createAlert('همکار با این کد ملی قبلاً در سیستم ثبت شده است.', 'warning');
                } else {
                    // تولید کد همکار تصادفی
                    $collaboratorCode = generateCollaboratorCode();
                    $isUnique = false;
                    
                    while (!$isUnique) {
                        $db->query("SELECT id FROM collaborators WHERE collaborator_code = :code", ['code' => $collaboratorCode]);
                        if ($db->rowCount() === 0) {
                            $isUnique = true;
                        } else {
                            $collaboratorCode = generateCollaboratorCode();
                        }
                    }
                    
                    // درج در پایگاه داده
                    $db->query("
                        INSERT INTO collaborators (name, phone, national_id, collaborator_code, rewarded_purchases)
                        VALUES (:name, :phone, :nationalId, :collaboratorCode, 0)
                    ", [
                        'name' => $name,
                        'phone' => $phone,
                        'nationalId' => $nationalId,
                        'collaboratorCode' => $collaboratorCode
                    ]);
                    
                    if ($db->rowCount() > 0) {
                        $alert = Utils::createAlert('همکار جدید با موفقیت ثبت شد.', 'success');
                        redirect('collaborators.php');
                    } else {
                        $alert = Utils::createAlert('خطا در ثبت همکار جدید.', 'danger');
                    }
                }
            } catch (PDOException $e) {
                $alert = Utils::createAlert('خطا در ثبت همکار: ' . $e->getMessage(), 'danger');
            }
        } else {
            $errorMessage = implode('<br>', $errors);
            $alert = Utils::createAlert($errorMessage, 'danger');
        }
    }
}

// حذف همکار
if (isset($_POST['delete_collaborator']) && isset($_POST['collaborator_id'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('خطای امنیتی! لطفاً دوباره تلاش کنید.', 'danger');
    } else {
        $collaboratorId = (int)$_POST['collaborator_id'];
        
        try {
            $db->query("SELECT COUNT(*) as count FROM purchases WHERE collaborator_id = :id", ['id' => $collaboratorId]);
            $purchaseCount = $db->getOne()['count'];
            
            if ($purchaseCount > 0) {
                $alert = Utils::createAlert("این همکار نمی‌تواند حذف شود زیرا $purchaseCount خرید توسط او انجام شده است.", 'warning');
            } else {
                $db->query("DELETE FROM collaborators WHERE id = :id", ['id' => $collaboratorId]);
                
                if ($db->rowCount() > 0) {
                    $alert = Utils::createAlert('همکار با موفقیت حذف شد.', 'success');
                    redirect('collaborators.php');
                } else {
                    $alert = Utils::createAlert('همکار مورد نظر یافت نشد.', 'warning');
                }
            }
        } catch (PDOException $e) {
            $alert = Utils::createAlert('خطا در حذف همکار: ' . $e->getMessage(), 'danger');
        }
    }
}

// افزودن خرید برای همکار
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_purchase'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('خطای امنیتی! لطفاً دوباره تلاش کنید.', 'danger');
    } else {
        $collaboratorId = (int)$_POST['collaborator_id'];
        $productName = Utils::sanitize($_POST['product_name'] ?? '');
        $price = (int)str_replace(',', '', $_POST['price']);
        $purchaseDate = Utils::sanitize($_POST['purchase_date'] ?? '');
        
        // اعتبارسنجی
        $errors = [];
        
        if (empty($productName)) {
            $errors[] = 'نام کالا الزامی است.';
        }
        
        if ($price <= 0) {
            $errors[] = 'قیمت باید بزرگتر از صفر باشد.';
        }
        
        if (empty($purchaseDate)) {
            $errors[] = 'تاریخ خرید الزامی است.';
        }
        
        if (count($errors) === 0) {
            try {
                $db->query("SELECT id, name, phone, rewarded_purchases FROM collaborators WHERE id = :id", ['id' => $collaboratorId]);
                $collaborator = $db->getOne();
                
                if (!$collaborator) {
                    $alert = Utils::createAlert('همکار مورد نظر یافت نشد.', 'warning');
                } else {
                    // درج خرید در پایگاه داده
                    $db->query("
                        INSERT INTO purchases (collaborator_id, product_name, price, purchase_date)
                        VALUES (:collaboratorId, :productName, :price, :purchaseDate)
                    ", [
                        'collaboratorId' => $collaboratorId,
                        'productName' => $productName,
                        'price' => $price,
                        'purchaseDate' => $purchaseDate
                    ]);
                    
                    if ($db->rowCount() > 0) {
                        // محاسبه تعداد خریدهای باقی‌مانده برای جایزه
                        $db->query("SELECT COUNT(*) as purchase_count FROM purchases WHERE collaborator_id = :id", ['id' => $collaboratorId]);
                        $purchaseCount = $db->getOne()['purchase_count'];
                        $remaining = $rewardThreshold - (($purchaseCount - $collaborator['rewarded_purchases']) % $rewardThreshold);
                        if ($remaining == $rewardThreshold) $remaining = 0;
                        
                        
                        $alert = Utils::createAlert('خرید جدید با موفقیت ثبت شد.', 'success');
                        redirect('collaborators.php?tab=purchases');
                    } else {
                        $alert = Utils::createAlert('خطا در ثبت خرید جدید.', 'danger');
                    }
                }
            } catch (PDOException $e) {
                $alert = Utils::createAlert('خطا در ثبت خرید: ' . $e->getMessage(), 'danger');
            }
        } else {
            $errorMessage = implode('<br>', $errors);
            $alert = Utils::createAlert($errorMessage, 'danger');
        }
    }
}

// دریافت لیست همکاران با صفحه‌بندی
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$perPage = 10;
$offset = ($page - 1) * $perPage;

// جستجوی همکاران
$collaboratorSearchQuery = '';
$collaboratorSearchParams = [];
if (isset($_GET['collaborator_search']) && !empty($_GET['collaborator_search'])) {
    $searchTerm = '%' . Utils::sanitize($_GET['collaborator_search']) . '%';
    $collaboratorSearchQuery = " WHERE c.name LIKE :name_search OR c.phone LIKE :phone_search OR c.collaborator_code LIKE :code_search";
    $collaboratorSearchParams = [
        'name_search' => $searchTerm,
        'phone_search' => $searchTerm,
        'code_search' => $searchTerm
    ];
}

// محاسبه تعداد کل همکاران برای صفحه‌بندی
$db->query("SELECT COUNT(*) as total FROM collaborators c" . $collaboratorSearchQuery, $collaboratorSearchParams);
$totalRecords = $db->getOne()['total'] ?? 0;
$totalPages = ceil($totalRecords / $perPage);

// دریافت لیست همکاران با تعداد خریدهای انجام شده
$db->query("
    SELECT 
        c.id, 
        c.name, 
        c.phone,
        c.national_id, 
        c.collaborator_code, 
        c.created_at,
        c.rewarded_purchases,
        (SELECT COUNT(*) FROM purchases p WHERE p.collaborator_id = c.id) as purchase_count,
        (SELECT SUM(p.price) FROM purchases p WHERE p.collaborator_id = c.id) as total_amount
    FROM collaborators c
    $collaboratorSearchQuery
    ORDER BY c.created_at DESC
    LIMIT $offset, $perPage
", $collaboratorSearchParams);

$collaborators = $db->getAll();

// دریافت لیست خریدها با صفحه‌بندی
$purchasePage = isset($_GET['purchase_page']) ? (int)$_GET['purchase_page'] : 1;
$purchasePerPage = 10;
$purchaseOffset = ($purchasePage - 1) * $purchasePerPage;

// جستجوی خریدها
$purchaseSearchQuery = '';
$purchaseSearchParams = [];
if (isset($_GET['purchase_search']) && !empty($_GET['purchase_search'])) {
    $searchTerm = '%' . Utils::sanitize($_GET['purchase_search']) . '%';
    $purchaseSearchQuery = " WHERE p.product_name LIKE :product_search OR c.name LIKE :collaborator_search OR c.phone LIKE :phone_search OR c.collaborator_code LIKE :code_search";
    $purchaseSearchParams = [
        'product_search' => $searchTerm,
        'collaborator_search' => $searchTerm,
        'phone_search' => $searchTerm,
        'code_search' => $searchTerm
    ];
}

// محاسبه تعداد کل خریدها برای صفحه‌بندی
$db->query("SELECT COUNT(*) as total FROM purchases p LEFT JOIN collaborators c ON p.collaborator_id = c.id" . $purchaseSearchQuery, $purchaseSearchParams);
$totalPurchaseRecords = $db->getOne()['total'] ?? 0;
$totalPurchasePages = ceil($totalPurchaseRecords / $purchasePerPage);

// دریافت لیست خریدها
$db->query("
    SELECT 
        p.id,
        p.product_name,
        p.price,
        p.purchase_date,
        p.created_at,
        c.name as collaborator_name,
        c.phone as collaborator_phone,
        c.collaborator_code
    FROM purchases p
    LEFT JOIN collaborators c ON p.collaborator_id = c.id
    $purchaseSearchQuery
    ORDER BY p.created_at DESC
    LIMIT $purchaseOffset, $purchasePerPage
", $purchaseSearchParams);

$purchases = $db->getAll();

// تعیین تب فعال
$activeTab = isset($_GET['tab']) && $_GET['tab'] === 'purchases' ? 'purchases' : 'collaborators';

// عنوان صفحه
$pageTitle = 'مدیریت همکاران';
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> | <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/space-optimization.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/persian-datepicker/dist/css/persian-datepicker.min.css">
    <style>
        .medal {
            margin-right: 5px;
            font-size: 1.2em;
        }
        .gold-medal {
            color: gold;
        }
        .silver-medal {
            color: silver;
        }
        .bronze-medal {
            color: #cd7f32;
        }
        .tab-nav {
            display: flex;
            border-bottom: 1px solid #dee2e6;
            margin-bottom: 1rem;
        }
        .tab-nav .tab-item {
            padding: 0.5rem 1rem;
            cursor: pointer;
            border: 1px solid transparent;
            border-top-left-radius: 0.25rem;
            border-top-right-radius: 0.25rem;
            margin-bottom: -1px;
        }
        .tab-nav .tab-item.active {
            color: #495057;
            background-color: #fff;
            border-color: #dee2e6 #dee2e6 #fff;
        }
        .tab-content {
            margin-top: 1rem;
        }
        .tab-pane {
            display: none;
        }
        .tab-pane.active {
            display: block;
        }
        .search-box {
            position: relative;
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>
    <div class="layout-wrapper">
        <?php renderSidebar('collaborators'); ?>
        
        <main class="main-content">
            <header class="topbar">
                <h1 class="page-title"><?php echo $pageTitle; ?></h1>
                
                <div class="user-profile">
                    <div class="user-welcome">
                        <div class="user-name"><?php echo $_SESSION['name']; ?></div>
                        <small class="text-secondary">خوش آمدید</small>
                    </div>
                    <i class="fa-solid fa-user-circle fa-2x"></i>
                </div>
            </header>
            
            <div class="content-wrapper">
                <div id="notification-area">
                    <?php echo $alert; ?>
                </div>
                
                <div class="tab-nav">
                    <div class="tab-item <?php echo $activeTab === 'collaborators' ? 'active' : ''; ?>" onclick="changeTab('collaborators')">
                        <i class="fa-solid fa-handshake mr-1"></i>
                        لیست همکاران
                    </div>
                    <div class="tab-item <?php echo $activeTab === 'purchases' ? 'active' : ''; ?>" onclick="changeTab('purchases')">
                        <i class="fa-solid fa-shopping-cart mr-1"></i>
                        لیست خریدها
                    </div>
                </div>
                
                <div class="tab-content">
                    <div id="collaborators-tab" class="tab-pane <?php echo $activeTab === 'collaborators' ? 'active' : ''; ?>">
                        <div class="row">
                            <div class="col-12 col-lg-8">
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h3 class="card-title">
                                            <i class="fa-solid fa-handshake ml-2"></i>
                                            لیست همکاران
                                        </h3>
                                        
                                        <div>
                                            <button class="btn btn-primary btn-sm" onclick="showModal('add-collaborator-modal')">
                                                <i class="fa-solid fa-plus ml-1"></i>
                                                افزودن همکار جدید
                                            </button>
                                        </div>
                                    </div>
                                    
                                    <div class="card-body">
                                        <form id="collaborator-search-form" action="collaborators.php" method="GET" class="mb-4">
                                            <div class="input-group">
                                                <input type="text" name="collaborator_search" class="form-control" placeholder="جستجو در همکاران (نام، شماره تماس، کد همکار)" value="<?php echo isset($_GET['collaborator_search']) ? htmlspecialchars($_GET['collaborator_search']) : ''; ?>">
                                                <input type="hidden" name="tab" value="collaborators">
                                                <div class="input-group-append">
                                                    <button type="submit" class="btn btn-primary">
                                                        <i class="fa-solid fa-search"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </form>
                                        
                                        <div class="table-container">
                                            <table class="table table-striped table-hover" id="collaborators-table">
                                                <thead>
                                                    <tr>
                                                        <th>#</th>
                                                        <th>نام و نام خانوادگی</th>
                                                        <th>شماره تماس</th>
                                                        <th>کد همکار</th>
                                                        <th>تعداد خرید</th>
                                                        <th>تعداد تسویه شده</th>
                                                        <th>مبلغ کل</th>
                                                        <th>تاریخ ثبت</th>
                                                        <th>عملیات</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php if (count($collaborators) > 0): ?>
                                                        <?php foreach ($collaborators as $index => $collaborator): 
                                                            $medal = '';
                                                            $purchaseCount = (int)$collaborator['purchase_count'];
                                                            if ($purchaseCount >= $goldMedalThreshold) {
                                                                $medal = '<i class="fa-solid fa-medal medal gold-medal" title="مدال طلا"></i>';
                                                            } elseif ($purchaseCount >= $silverMedalThreshold) {
                                                                $medal = '<i class="fa-solid fa-medal medal silver-medal" title="مدال نقره"></i>';
                                                            } elseif ($purchaseCount >= $bronzeMedalThreshold) {
                                                                $medal = '<i class="fa-solid fa-medal medal bronze-medal" title="مدال برنز"></i>';
                                                            }
                                                            $pendingRewards = $purchaseCount - $collaborator['rewarded_purchases'];
                                                            $canReward = $pendingRewards >= $rewardThreshold;
                                                        ?>
                                                            <tr data-id="<?php echo $collaborator['id']; ?>">
                                                                <td><?php echo $offset + $index + 1; ?></td>
                                                                <td><?php echo htmlspecialchars($collaborator['name']); ?> <?php echo $medal; ?></td>
                                                                <td><?php echo htmlspecialchars($collaborator['phone']); ?></td>
                                                                <td>
                                                                    <span class="badge badge-primary"><?php echo htmlspecialchars($collaborator['collaborator_code']); ?></span>
                                                                </td>
                                                                <td>
                                                                    <?php if ($collaborator['purchase_count'] > 0): ?>
                                                                        <span class="badge badge-success"><?php echo $collaborator['purchase_count']; ?></span>
                                                                    <?php else: ?>
                                                                        <span class="badge badge-secondary">0</span>
                                                                    <?php endif; ?>
                                                                </td>
                                                                <td>
                                                                    <span class="badge badge-info"><?php echo $collaborator['rewarded_purchases']; ?></span>
                                                                </td>
                                                                <td>
                                                                    <?php if ($collaborator['total_amount'] > 0): ?>
                                                                        <?php echo number_format($collaborator['total_amount']); ?> تومان
                                                                    <?php else: ?>
                                                                        0 تومان
                                                                    <?php endif; ?>
                                                                </td>
                                                                <td>
                                                                    <?php 
                                                                        $date = new DateTime($collaborator['created_at']);
                                                                        echo JalaliDate::toJalali($date->format('Y-m-d'));
                                                                    ?>
                                                                </td>
                                                                <td>
                                                                    <div class="btn-group">
                                                                        <button type="button" class="btn btn-sm btn-outline-success" onclick="showAddPurchaseModal(<?php echo $collaborator['id']; ?>, '<?php echo addslashes($collaborator['name']); ?>')">
                                                                            <i class="fa-solid fa-shopping-cart"></i>
                                                                        </button>
                                                                        <?php if ($collaborator['purchase_count'] > 0): ?>
                                                                            <button type="button" class="btn btn-sm btn-outline-info" onclick="viewCollaboratorPurchases(<?php echo $collaborator['id']; ?>, '<?php echo addslashes($collaborator['name']); ?>')">
                                                                                <i class="fa-solid fa-list"></i>
                                                                            </button>
                                                                        <?php endif; ?>
                                                                        <?php if ($canReward): ?>
                                                                            <form method="POST" style="display:inline;">
                                                                                <input type="hidden" name="collaborator_id" value="<?php echo $collaborator['id']; ?>">
                                                                                <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                                                                                <button type="submit" name="reward_collaborator" class="btn btn-sm btn-outline-success" onclick="return confirm('آیا از تسویه جایزه این همکار اطمینان دارید؟');">
                                                                                    <i class="fa-solid fa-gift"></i> تسویه
                                                                                </button>
                                                                            </form>
                                                                        <?php endif; ?>
                                                                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="confirmDeleteCollaborator(<?php echo $collaborator['id']; ?>, '<?php echo addslashes($collaborator['name']); ?>')">
                                                                            <i class="fa-solid fa-trash"></i>
                                                                        </button>
                                                                    </div>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <tr>
                                                            <td colspan="9" class="text-center">هیچ همکاری یافت نشد.</td>
                                                        </tr>
                                                    <?php endif; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        
                                        <?php if ($totalPages > 1): ?>
                                            <nav aria-label="pagination" class="mt-4">
                                                <ul class="pagination justify-content-center">
                                                    <?php if ($page > 1): ?>
                                                        <li class="page-item">
                                                            <a class="page-link" href="?tab=collaborators&page=<?php echo $page - 1; ?>&collaborator_search=<?php echo urlencode($_GET['collaborator_search'] ?? ''); ?>" aria-label="قبلی">
                                                                <span aria-hidden="true">&laquo;</span>
                                                            </a>
                                                        </li>
                                                    <?php else: ?>
                                                        <li class="page-item disabled">
                                                            <a class="page-link" href="#" aria-label="قبلی">
                                                                <span aria-hidden="true">&laquo;</span>
                                                            </a>
                                                        </li>
                                                    <?php endif; ?>
                                                    <?php
                                                    $startPage = max(1, $page - 2);
                                                    $endPage = min($totalPages, $page + 2);
                                                    for ($i = $startPage; $i <= $endPage; $i++): ?>
                                                        <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                                            <a class="page-link" href="?tab=collaborators&page=<?php echo $i; ?>&collaborator_search=<?php echo urlencode($_GET['collaborator_search'] ?? ''); ?>">
                                                                <?php echo $i; ?>
                                                            </a>
                                                        </li>
                                                    <?php endfor; ?>
                                                    <?php if ($page < $totalPages): ?>
                                                        <li class="page-item">
                                                            <a class="page-link" href="?tab=collaborators&page=<?php echo $page + 1; ?>&collaborator_search=<?php echo urlencode($_GET['collaborator_search'] ?? ''); ?>" aria-label="بعدی">
                                                                <span aria-hidden="true">&raquo;</span>
                                                            </a>
                                                        </li>
                                                    <?php else: ?>
                                                        <li class="page-item disabled">
                                                            <a class="page-link" href="#" aria-label="بعدی">
                                                                <span aria-hidden="true">&raquo;</span>
                                                            </a>
                                                        </li>
                                                    <?php endif; ?>
                                                </ul>
                                            </nav>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-12 col-lg-4">
                                <div class="card mb-4">
                                    <div class="card-header bg-primary text-white">
                                        <h3 class="card-title">
                                            <i class="fa-solid fa-chart-pie ml-2"></i>
                                            آمار همکاران
                                        </h3>
                                    </div>
                                    
                                    <div class="card-body">
                                        <div class="stats-item mb-3 d-flex justify-content-between align-items-center">
                                            <div>
                                                <i class="fa-solid fa-users text-primary ml-2"></i>
                                                تعداد کل همکاران
                                            </div>
                                            <div class="font-weight-bold badge badge-light"><?php echo $totalRecords; ?></div>
                                        </div>
                                        <div class="stats-item mb-3 d-flex justify-content-between align-items-center">
                                            <div>
                                                <i class="fa-solid fa-shopping-cart text-success ml-2"></i>
                                                تعداد کل خریدها
                                            </div>
                                            <div class="font-weight-bold badge badge-light"><?php echo $totalPurchaseRecords; ?></div>
                                        </div>
                                        <div class="stats-item mb-3 d-flex justify-content-between align-items-center">
                                            <div>
                                                <i class="fa-solid fa-money-bill-wave text-info ml-2"></i>
                                                مجموع مبلغ خریدها
                                            </div>
                                            <?php
                                                $db->query("SELECT SUM(price) as sum FROM purchases");
                                                $totalAmount = $db->getOne()['sum'] ?? 0;
                                            ?>
                                            <div class="font-weight-bold badge badge-light"><?php echo number_format($totalAmount); ?> تومان</div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="card mb-4">
                                    <div class="card-header bg-info text-white">
                                        <h3 class="card-title">
                                            <i class="fa-solid fa-medal ml-2"></i>
                                            راهنمای مدال‌ها
                                        </h3>
                                    </div>
                                    
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-12 col-md-4">
                                                <div class="d-flex align-items-center mb-3">
                                                    <i class="fa-solid fa-medal medal bronze-medal"></i>
                                                    <div class="mr-2">
                                                        <strong>مدال برنز</strong>
                                                        <div class="text-muted"><?php echo $bronzeMedalThreshold; ?> خرید و بیشتر</div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-12 col-md-4">
                                                <div class="d-flex align-items-center mb-3">
                                                    <i class="fa-solid fa-medal medal silver-medal"></i>
                                                    <div class="mr-2">
                                                        <strong>مدال نقره</strong>
                                                        <div class="text-muted"><?php echo $silverMedalThreshold; ?> خرید و بیشتر</div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-12 col-md-4">
                                                <div class="d-flex align-items-center mb-3">
                                                    <i class="fa-solid fa-medal medal gold-medal"></i>
                                                    <div class="mr-2">
                                                        <strong>مدال طلا</strong>
                                                        <div class="text-muted"><?php echo $goldMedalThreshold; ?> خرید و بیشتر</div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <p class="text-muted mt-2">
                                            مدال‌ها بر اساس تعداد خرید همکاران تعیین می‌شوند. این آستانه‌ها در بخش تنظیمات قابل تغییر هستند.
                                        </p>
                                        <p class="text-muted">
                                            برای هر <?php echo $rewardThreshold; ?> خرید، جایزه <?php echo number_format($rewardAmount); ?> تومان پرداخت می‌شود.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div id="purchases-tab" class="tab-pane <?php echo $activeTab === 'purchases' ? 'active' : ''; ?>">
                        <div class="row">
                            <div class="col-12">
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h3 class="card-title">
                                            <i class="fa-solid fa-shopping-cart ml-2"></i>
                                            لیست خریدها
                                        </h3>
                                    </div>
                                    
                                    <div class="card-body">
                                        <form id="purchase-search-form" action="collaborators.php" method="GET" class="mb-4">
                                            <div class="input-group">
                                                <input type="text" name="purchase_search" class="form-control" placeholder="جستجو در خریدها (نام کالا، نام همکار، شماره تماس، کد همکار)" value="<?php echo isset($_GET['purchase_search']) ? htmlspecialchars($_GET['purchase_search']) : ''; ?>">
                                                <input type="hidden" name="tab" value="purchases">
                                                <div class="input-group-append">
                                                    <button type="submit" class="btn btn-primary">
                                                        <i class="fa-solid fa-search"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </form>
                                        
                                        <div class="table-container">
                                            <table class="table table-striped table-hover" id="purchases-table">
                                                <thead>
                                                    <tr>
                                                        <th>#</th>
                                                        <th>نام کالا</th>
                                                        <th>قیمت</th>
                                                        <th>تاریخ خرید</th>
                                                        <th>نام همکار</th>
                                                        <th>شماره تماس</th>
                                                        <th>کد همکار</th>
                                                        <th>تاریخ ثبت</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php if (count($purchases) > 0): ?>
                                                        <?php foreach ($purchases as $index => $purchase): ?>
                                                            <tr data-id="<?php echo $purchase['id']; ?>">
                                                                <td><?php echo $purchaseOffset + $index + 1; ?></td>
                                                                <td><?php echo htmlspecialchars($purchase['product_name']); ?></td>
                                                                <td><?php echo number_format($purchase['price']); ?> تومان</td>
                                                                <td><?php echo htmlspecialchars($purchase['purchase_date']); ?></td>
                                                                <td><?php echo htmlspecialchars($purchase['collaborator_name'] ?? ''); ?></td>
                                                                <td><?php echo htmlspecialchars($purchase['collaborator_phone'] ?? ''); ?></td>
                                                                <td>
                                                                    <span class="badge badge-primary"><?php echo htmlspecialchars($purchase['collaborator_code'] ?? ''); ?></span>
                                                                </td>
                                                                <td>
                                                                    <?php 
                                                                        $date = new DateTime($purchase['created_at']);
                                                                        echo JalaliDate::toJalali($date->format('Y-m-d'));
                                                                    ?>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <tr>
                                                            <td colspan="8" class="text-center">هیچ خریدی یافت نشد.</td>
                                                        </tr>
                                                    <?php endif; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        
                                        <?php if ($totalPurchasePages > 1): ?>
                                            <nav aria-label="pagination" class="mt-4">
                                                <ul class="pagination justify-content-center">
                                                    <?php if ($purchasePage > 1): ?>
                                                        <li class="page-item">
                                                            <a class="page-link" href="?tab=purchases&purchase_page=<?php echo $purchasePage - 1; ?>&purchase_search=<?php echo urlencode($_GET['purchase_search'] ?? ''); ?>" aria-label="قبلی">
                                                                <span aria-hidden="true">&laquo;</span>
                                                            </a>
                                                        </li>
                                                    <?php else: ?>
                                                        <li class="page-item disabled">
                                                            <a class="page-link" href="#" aria-label="قبلی">
                                                                <span aria-hidden="true">&laquo;</span>
                                                            </a>
                                                        </li>
                                                    <?php endif; ?>
                                                    <?php
                                                    $startPage = max(1, $purchasePage - 2);
                                                    $endPage = min($totalPurchasePages, $purchasePage + 2);
                                                    for ($i = $startPage; $i <= $endPage; $i++): ?>
                                                        <li class="page-item <?php echo $i === $purchasePage ? 'active' : ''; ?>">
                                                            <a class="page-link" href="?tab=purchases&purchase_page=<?php echo $i; ?>&purchase_search=<?php echo urlencode($_GET['purchase_search'] ?? ''); ?>">
                                                                <?php echo $i; ?>
                                                            </a>
                                                        </li>
                                                    <?php endfor; ?>
                                                    <?php if ($purchasePage < $totalPurchasePages): ?>
                                                        <li class="page-item">
                                                            <a class="page-link" href="?tab=purchases&purchase_page=<?php echo $purchasePage + 1; ?>&purchase_search=<?php echo urlencode($_GET['purchase_search'] ?? ''); ?>" aria-label="بعدی">
                                                                <span aria-hidden="true">&raquo;</span>
                                                            </a>
                                                        </li>
                                                    <?php else: ?>
                                                        <li class="page-item disabled">
                                                            <a class="page-link" href="#" aria-label="بعدی">
                                                                <span aria-hidden="true">&raquo;</span>
                                                            </a>
                                                        </li>
                                                    <?php endif; ?>
                                                </ul>
                                            </nav>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <div id="add-collaborator-modal" class="modal-backdrop">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fa-solid fa-user-plus ml-2"></i>
                    افزودن همکار جدید
                </h3>
                <button type="button" class="modal-close" onclick="hideModal('add-collaborator-modal')">&times;</button>
            </div>
            
            <div class="modal-body">
                <form method="POST" action="collaborators.php" data-validate>
                    <div class="form-group">
                        <label for="name" class="form-label">نام و نام خانوادگی <span class="text-danger">*</span></label>
                        <input type="text" id="name" name="name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="phone" class="form-label">شماره تماس <span class="text-danger">*</span></label>
                        <input type="text" id="phone" name="phone" class="form-control" placeholder="09123456789" required>
                    </div>
                    <div class="form-group">
                        <label for="national_id" class="form-label">کد ملی <span class="text-danger">*</span></label>
                        <input type="text" id="national_id" name="national_id" class="form-control" placeholder="10 رقم" required>
                    </div>
                    <input type="hidden" name="add_collaborator" value="1">
                    <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-save ml-1"></i>
                            ثبت همکار
                        </button>
                        <button type="button" class="btn btn-secondary mr-2" onclick="hideModal('add-collaborator-modal')">انصراف</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <div id="add-purchase-modal" class="modal-backdrop">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fa-solid fa-shopping-cart ml-2"></i>
                    ثبت خرید
                </h3>
                <button type="button" class="modal-close" onclick="hideModal('add-purchase-modal')">&times;</button>
            </div>
            
            <div class="modal-body">
                <div class="collaborator-info mb-4">
                    <div class="d-flex align-items-center">
                        <i class="fa-solid fa-user fa-2x text-primary ml-3"></i>
                        <div>
                            <div class="font-weight-bold" id="purchase-modal-name"></div>
                        </div>
                    </div>
                </div>
                
                <form method="POST" action="collaborators.php" data-validate>
                    <div class="form-group">
                        <label for="product_name" class="form-label">نام کالا <span class="text-danger">*</span></label>
                        <input type="text" id="product_name" name="product_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="price" class="form-label">قیمت (تومان) <span class="text-danger">*</span></label>
                        <input type="text" id="price" name="price" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="purchase_date" class="form-label">تاریخ خرید <span class="text-danger">*</span></label>
                        <div style="display: flex; gap: 10px;">
                            <input type="text" id="purchase_date" name="purchase_date" class="form-control" placeholder="مثال: 1402/01/01" required>
                            <button type="button" class="btn btn-sm btn-light" onclick="setTodayDate()">امروز</button>
                        </div>
                    </div>
                    <input type="hidden" name="add_purchase" value="1">
                    <input type="hidden" name="collaborator_id" id="purchase-collaborator-id">
                    <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-save ml-1"></i>
                            ثبت خرید
                        </button>
                        <button type="button" class="btn btn-secondary mr-2" onclick="hideModal('add-purchase-modal')">انصراف</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <div id="collaborator-purchases-modal" class="modal-backdrop">
        <div class="modal modal-lg">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fa-solid fa-shopping-cart ml-2"></i>
                    خریدهای همکار
                </h3>
                <button type="button" class="modal-close" onclick="hideModal('collaborator-purchases-modal')">&times;</button>
            </div>
            
            <div class="modal-body">
                <div class="collaborator-info mb-4">
                    <div class="d-flex align-items-center">
                        <i class="fa-solid fa-user fa-2x text-primary ml-3"></i>
                        <div>
                            <div class="font-weight-bold" id="purchases-modal-name"></div>
                            <div class="text-secondary" id="purchases-modal-count"></div>
                        </div>
                    </div>
                </div>
                
                <div id="collaborator-purchases-container">
                    <div class="text-center">
                        <div class="spinner"></div>
                        <p>در حال بارگیری...</p>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="hideModal('collaborator-purchases-modal')">بستن</button>
            </div>
        </div>
    </div>
    
    <form id="delete-collaborator-form" method="POST" action="collaborators.php" style="display: none;">
        <input type="hidden" name="collaborator_id" id="delete-collaborator-id">
        <input type="hidden" name="delete_collaborator" value="1">
        <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
    </form>
    
    <div class="loading-overlay">
        <div class="spinner"></div>
        <div class="loading-text">در حال بارگذاری...</div>
    </div>
    
    <script src="js/script.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/persian-date@1.1.0/dist/persian-date.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/persian-datepicker@1.2.0/dist/js/persian-datepicker.min.js"></script>
    <script>
        // تغییر تب
        function changeTab(tabId) {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tabId);
            if (tabId === 'collaborators') {
                url.searchParams.delete('purchase_search');
                url.searchParams.delete('purchase_page');
            } else {
                url.searchParams.delete('collaborator_search');
                url.searchParams.delete('page');
            }
            window.history.pushState({}, '', url);
            
            document.querySelectorAll('.tab-item').forEach(item => {
                item.classList.remove('active');
            });
            
            document.querySelectorAll('.tab-pane').forEach(pane => {
                pane.classList.remove('active');
            });
            
            document.querySelector(`.tab-item[onclick="changeTab('${tabId}')"]`).classList.add('active');
            document.getElementById(`${tabId}-tab`).classList.add('active');
        }
        
        // نمایش مودال افزودن خرید
        function showAddPurchaseModal(collaboratorId, collaboratorName) {
            document.getElementById('purchase-modal-name').textContent = collaboratorName;
            document.getElementById('purchase-collaborator-id').value = collaboratorId;
            showModal('add-purchase-modal');
        }
        
        // تابع نمایش خریدهای همکار
        function viewCollaboratorPurchases(collaboratorId, collaboratorName) {
            document.querySelector('.loading-overlay').classList.add('show');
            
            fetch('ajax/get_collaborator_purchases.php?id=' + collaboratorId)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('purchases-modal-name').textContent = collaboratorName;
                        document.getElementById('purchases-modal-count').textContent = data.purchases.length + ' خرید انجام شده';
                        
                        const container = document.getElementById('collaborator-purchases-container');
                        if (data.purchases.length === 0) {
                            container.innerHTML = `
                                <div class="alert alert-info text-center">
                                    <i class="fa-solid fa-info-circle ml-2"></i>
                                    هیچ خریدی برای این همکار ثبت نشده است.
                                </div>
                            `;
                        } else {
                            let tableHtml = `
                                <div class="table-container">
                                    <table class="table table-striped table-hover">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>نام کالا</th>
                                                <th>قیمت</th>
                                                <th>تاریخ خرید</th>
                                                <th>تاریخ ثبت</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                            `;
                            data.purchases.forEach((purchase, index) => {
                                tableHtml += `
                                    <tr>
                                        <td>${index + 1}</td>
                                        <td>${purchase.product_name}</td>
                                        <td>${new Intl.NumberFormat('fa-IR').format(purchase.price)} تومان</td>
                                        <td>${purchase.purchase_date}</td>
                                        <td>${new Intl.DateTimeFormat('fa-IR').format(new Date(purchase.created_at))}</td>
                                    </tr>
                                `;
                            });
                            tableHtml += `
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <th colspan="2">جمع کل:</th>
                                                <th colspan="3">${new Intl.NumberFormat('fa-IR').format(data.total_amount)} تومان</th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            `;
                            container.innerHTML = tableHtml;
                        }
                        showModal('collaborator-purchases-modal');
                    } else {
                        alert('خطا در دریافت اطلاعات: ' + data.message);
                    }
                    document.querySelector('.loading-overlay').classList.remove('show');
                })
                .catch(error => {
                    alert('خطا در ارتباط با سرور: ' + error.message);
                    document.querySelector('.loading-overlay').classList.remove('show');
                });
        }
        
        // تابع تأیید حذف همکار
        function confirmDeleteCollaborator(collaboratorId, collaboratorName) {
            if (confirm(`آیا از حذف همکار "${collaboratorName}" اطمینان دارید؟`)) {
                document.getElementById('delete-collaborator-id').value = collaboratorId;
                document.getElementById('delete-collaborator-form').submit();
            }
        }
        
        // تنظیم تاریخ‌پیکر
        document.addEventListener('DOMContentLoaded', function() {
            const purchaseDateInput = document.getElementById('purchase_date');
            if (purchaseDateInput) {
                new persianDatepicker({
                    input: purchaseDateInput,
                    format: 'YYYY/MM/DD',
                    altField: '#purchase_date',
                    altFormat: 'YYYY/MM/DD',
                    observer: true,
                    autoClose: true,
                    calendar: {
                        persian: {
                            locale: 'fa'
                        }
                    }
                });
            }
            
            // فرمت کردن قیمت
            const priceInput = document.getElementById('price');
            if (priceInput) {
                priceInput.addEventListener('input', function(e) {
                    let value = this.value.replace(/,/g, '').replace(/\D/g, '');
                    if (value) {
                        this.value = Number(value).toLocaleString('fa-IR');
                    } else {
                        this.value = '';
                    }
                });
                document.querySelector('#add-purchase-modal form').addEventListener('submit', function() {
                    priceInput.value = priceInput.value.replace(/,/g, '');
                });
            }
        });
        
        // تنظیم تاریخ امروز
        function setTodayDate() {
            const today = new persianDate().format('YYYY/MM/DD');
            document.getElementById('purchase_date').value = today;
        }
    </script>
</body>
</html>

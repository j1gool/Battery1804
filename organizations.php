<?php
/**
 * صفحه مدیریت ارگان‌ها
 */
require_once 'config.php';
require_once 'Manager/includes/sidebar.php';

// بررسی دسترسی کاربر
if (!isLoggedIn()) {
    redirect('login.php');
}

// بررسی رول کاربر - منیجرها نباید به این صفحه دسترسی داشته باشند
if ($_SESSION['role'] === 'manager') {
    redirect('Manager/manager/commission.php');
}

$db = Database::getInstance();
$alert = '';

// ==================== افزودن فیلدهای لازم اگر وجود ندارند (یک‌بار اجرا) ====================
try {
    // اضافه کردن جدول organizations اگر وجود ندارد
    $db->query("
        CREATE TABLE IF NOT EXISTS organizations (
            id INT(11) NOT NULL AUTO_INCREMENT,
            name VARCHAR(100) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci;
    ");

    // اضافه کردن فیلد organization_id به جدول customers اگر وجود ندارد
    $db->query("SHOW COLUMNS FROM customers LIKE 'organization_id'");
    if ($db->rowCount() === 0) {
        $db->query("ALTER TABLE customers ADD COLUMN organization_id INT(11) DEFAULT NULL");
        $db->query("ALTER TABLE customers ADD KEY organization_id (organization_id)");
        $db->query("ALTER TABLE customers ADD CONSTRAINT fk_organization FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE SET NULL");
    }

    // اضافه کردن فیلد invoice_number به جدول customers اگر وجود ندارد
    $db->query("SHOW COLUMNS FROM customers LIKE 'invoice_number'");
    if ($db->rowCount() === 0) {
        $db->query("ALTER TABLE customers ADD COLUMN invoice_number VARCHAR(50) DEFAULT NULL");
        $db->query("ALTER TABLE customers ADD KEY invoice_number (invoice_number)");
    }
} catch (PDOException $e) {
    Utils::logSystem('خطا در ایجاد جدول/فیلدهای ارگان‌ها: ' . $e->getMessage(), 'error');
}

// ==================== افزودن ارگان جدید ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_organization'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('خطای امنیتی!', 'danger');
    } else {
        $name = Utils::sanitize($_POST['name'] ?? '');
        if (empty($name)) {
            $alert = Utils::createAlert('نام ارگان الزامی است.', 'danger');
        } else {
            try {
                $db->query("INSERT INTO organizations (name) VALUES (:name)", ['name' => $name]);
                if ($db->rowCount() > 0) {
                    $alert = Utils::createAlert('ارگان جدید با موفقیت ثبت شد.', 'success');
                    header("Location: organizations.php?added=1");
                    exit;
                }
            } catch (PDOException $e) {
                $alert = Utils::createAlert('خطا در ثبت ارگان: ' . $e->getMessage(), 'danger');
            }
        }
    }
}

// ==================== ویرایش ارگان ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_organization'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('خطای امنیتی!', 'danger');
    } else {
        $id = (int)$_POST['organization_id'];
        $name = Utils::sanitize($_POST['name'] ?? '');
        if (empty($name)) {
            $alert = Utils::createAlert('نام ارگان الزامی است.', 'danger');
        } else {
            try {
                $db->query("UPDATE organizations SET name = :name WHERE id = :id", ['name' => $name, 'id' => $id]);
                $alert = Utils::createAlert('ارگان با موفقیت ویرایش شد.', 'success');
                header("Location: organizations.php?updated=1");
                exit;
            } catch (PDOException $e) {
                $alert = Utils::createAlert('خطا در ویرایش ارگان: ' . $e->getMessage(), 'danger');
            }
        }
    }
}

// ==================== حذف ارگان ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_organization'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('خطای امنیتی!', 'danger');
    } else {
        $id = (int)$_POST['organization_id'];
        try {
            $db->query("SELECT COUNT(*) as count FROM customers WHERE organization_id = :id", ['id' => $id]);
            $customerCount = $db->getOne()['count'];

            if ($customerCount > 0) {
                $alert = Utils::createAlert("این ارگان قابل حذف نیست زیرا $customerCount مشتری به آن متصل هستند.", 'warning');
            } else {
                $db->query("DELETE FROM organizations WHERE id = :id", ['id' => $id]);
                $alert = Utils::createAlert('ارگان با موفقیت حذف شد.', 'success');
                header("Location: organizations.php?deleted=1");
                exit;
            }
        } catch (PDOException $e) {
            $alert = Utils::createAlert('خطا در حذف ارگان: ' . $e->getMessage(), 'danger');
        }
    }
}

// دریافت لیست ارگان‌ها به همراه تعداد مشتریان هرکدام
$db->query("
    SELECT 
        o.id, 
        o.name, 
        o.created_at,
        (SELECT COUNT(*) FROM customers c WHERE c.organization_id = o.id) as customer_count
    FROM organizations o
    ORDER BY o.name ASC
");
$organizations = $db->getAll();

$pageTitle = 'مدیریت ارگان‌ها';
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
    <style>
        .modal-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 1040;
            display: none;
            align-items: center;
            justify-content: center;
        }
        
        .modal-backdrop.show {
            display: flex;
        }
        
        .modal {
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-lg {
            max-width: 800px;
        }
        
        .modal-header {
            padding: 1rem;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-title {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 500;
        }
        
        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            padding: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .modal-body {
            padding: 1rem;
        }
        
        .modal-footer {
            padding: 1rem;
            border-top: 1px solid #dee2e6;
            display: flex;
            justify-content: flex-end;
            gap: 0.5rem;
        }
        
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(255, 255, 255, 0.8);
            z-index: 9999;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        
        .spinner {
            width: 40px;
            height: 40px;
            border: 4px solid #f3f3f3;
            border-top: 4px solid #007bff;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .badge-lg {
            font-size: 1.2rem;
            padding: 0.5rem 1rem;
        }
    </style>
</head>
<body>
    <div class="layout-wrapper">
        <?php renderSidebar('organizations'); ?>
        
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
                <div id="notification-area"><?php echo $alert; ?></div>
                
                <div class="row">
                    <div class="col-12 col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <h3 class="card-title">لیست ارگان‌ها</h3>
                            </div>
                            <div class="card-body">
                                <div class="table-container">
                                    <table class="table table-striped table-hover">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>نام ارگان</th>
                                                <th>تعداد مشتریان</th>
                                                <th>تاریخ ثبت</th>
                                                <th>عملیات</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (count($organizations) > 0): ?>
                                                <?php foreach ($organizations as $index => $org): ?>
                                                    <tr>
                                                        <td><?php echo $index + 1; ?></td>
                                                        <td><?php echo htmlspecialchars($org['name']); ?></td>
                                                        <td>
                                                            <span class="badge badge-primary"><?php echo $org['customer_count']; ?></span>
                                                        </td>
                                                        <td><?php echo JalaliDate::toJalali(date('Y-m-d', strtotime($org['created_at']))); ?></td>
                                                        <td>
                                                            <button class="btn btn-sm btn-outline-info" onclick="viewOrganizationCustomers(<?php echo $org['id']; ?>, '<?php echo htmlspecialchars($org['name'], ENT_QUOTES); ?>')"><i class="fa-solid fa-users"></i></button>
                                                            <button class="btn btn-sm btn-outline-primary" onclick="showEditModal(<?php echo $org['id']; ?>, '<?php echo htmlspecialchars($org['name'], ENT_QUOTES); ?>', <?php echo $org['customer_count']; ?>)"><i class="fa-solid fa-edit"></i></button>
                                                            <form method="POST" style="display:inline;" onsubmit="return confirm('آیا از حذف این ارگان اطمینان دارید؟');">
                                                                <input type="hidden" name="organization_id" value="<?php echo $org['id']; ?>">
                                                                <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                                                                <button type="submit" name="delete_organization" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr><td colspan="5" class="text-center">هیچ ارگانی ثبت نشده است.</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h3 class="card-title">مدیریت ارگان‌ها</h3>
                            </div>
                            <div class="card-body text-center">
                                <div class="mb-3">
                                    <i class="fa-solid fa-building fa-3x text-muted mb-3"></i>
                                    <h5>تعداد ارگان‌ها</h5>
                                    <span class="badge badge-primary badge-lg"><?php echo count($organizations); ?></span>
                                </div>
                                <button type="button" class="btn btn-primary btn-lg" onclick="showModal('add-organization-modal')">
                                    <i class="fa-solid fa-plus ml-2"></i>افزودن ارگان جدید
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Modal ویرایش ارگان -->
    <div id="edit-organization-modal" class="modal-backdrop" style="display: none;">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title">ویرایش ارگان</h3>
                <button type="button" class="modal-close" onclick="hideModal('edit-organization-modal')">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="organizations.php">
                    <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                    <input type="hidden" id="edit_organization_id" name="organization_id" value="">
                    <div class="form-group">
                        <label for="edit_name" class="form-label">نام ارگان</label>
                        <input type="text" id="edit_name" name="name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">تعداد مشتریان</label>
                        <p class="form-control-plaintext"><span id="edit_customer_count" class="badge badge-primary"></span></p>
                    </div>
                    <button type="submit" name="update_organization" class="btn btn-primary">ذخیره تغییرات</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal افزودن ارگان جدید -->
    <div id="add-organization-modal" class="modal-backdrop" style="display: none;">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title">افزودن ارگان جدید</h3>
                <button type="button" class="modal-close" onclick="hideModal('add-organization-modal')">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="organizations.php">
                    <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                    <div class="form-group">
                        <label for="add_name" class="form-label">نام ارگان</label>
                        <input type="text" id="add_name" name="name" class="form-control" required>
                    </div>
                    <button type="submit" name="add_organization" class="btn btn-primary">افزودن</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal نمایش مشتریان ارگان -->
    <div id="organization-customers-modal" class="modal-backdrop" style="display: none;">
        <div class="modal modal-lg">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fa-solid fa-users ml-2"></i> مشتریان ارگان <span id="org-modal-name"></span></h3>
                <button type="button" class="modal-close" onclick="hideModalCustom('organization-customers-modal')">&times;</button>
            </div>
            <div class="modal-body">
                <div id="org-customers-container"><div class="text-center"><div class="spinner"></div><p>در حال بارگیری...</p></div></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" onclick="hideModalCustom('organization-customers-modal')">بستن</button></div>
        </div>
    </div>

    <div class="loading-overlay" style="display: none;"><div class="spinner"></div><div class="loading-text">در حال بارگذاری...</div></div>

    <script src="js/script.js"></script>
    <script>
        // پاک کردن loading overlay
        function hideLoadingOverlay() {
            const overlay = document.querySelector('.loading-overlay');
            if (overlay) {
                overlay.style.display = 'none';
            }
        }

        // پاک کردن loading overlay در شروع صفحه
        document.addEventListener('DOMContentLoaded', function() {
            hideLoadingOverlay();
        });

        // تابع نمایش مودال
        function showModal(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.style.display = 'flex';
                modal.classList.add('show');
                
                // اضافه کردن backdrop
                const backdrop = document.createElement('div');
                backdrop.className = 'modal-backdrop';
                backdrop.style.cssText = `
                    position: fixed;
                    top: 0;
                    left: 0;
                    width: 100%;
                    height: 100%;
                    background-color: rgba(0, 0, 0, 0.5);
                    z-index: 1040;
                `;
                document.body.appendChild(backdrop);
            }
        }

        // تابع بستن مودال
        function hideModal(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.style.display = 'none';
                modal.classList.remove('show');
                
                // حذف backdrop
                const backdrop = document.querySelector('.modal-backdrop');
                if (backdrop) {
                    backdrop.remove();
                }
            }
        }

        function showEditModal(id, name, customerCount) {
            document.getElementById('edit_organization_id').value = id;
            document.getElementById('edit_name').value = name;
            document.getElementById('edit_customer_count').textContent = customerCount;
            showModal('edit-organization-modal');
        }

        function viewOrganizationCustomers(id, name) {
            // ابتدا loading overlay قبلی را پاک کن
            hideLoadingOverlay();
            
            // سپس loading جدید را نشان بده
            const loadingOverlay = document.querySelector('.loading-overlay');
            if (loadingOverlay) {
                loadingOverlay.style.display = 'flex';
            }
            document.getElementById('org-modal-name').textContent = name;
            
            fetch('ajax/get_organization_customers.php?organization_id=' + id)
                .then(response => response.json())
                .then(data => {
                    const container = document.getElementById('org-customers-container');
                    if (data.success && data.customers.length > 0) {
                        let tableHtml = `<div class="table-container"><table class="table table-striped table-hover"><thead><tr><th>#</th><th>نام</th><th>شماره تماس</th><th>کد ملی</th><th>شماره فاکتور</th><th>تاریخ خرید</th><th>عملیات</th></tr></thead><tbody>`;
                        data.customers.forEach((customer, index) => {
                            tableHtml += `<tr>
                                <td>${index + 1}</td>
                                <td>${customer.name}</td>
                                <td>${customer.phone}</td>
                                <td>${customer.national_id}</td>
                                <td>${customer.invoice_number || '-'}</td>
                                <td>${new Date(customer.purchase_date).toLocaleDateString('fa-IR')}</td>
                                <td><a href="admin/invoice_edit.php?customer_id=${customer.id}" class="btn btn-sm btn-outline-primary" title="ویرایش"><i class="fa-solid fa-edit"></i></a></td>
                            </tr>`;
                        });
                        tableHtml += `</tbody></table></div>`;
                        container.innerHTML = tableHtml;
                    } else {
                        container.innerHTML = `<div class="alert alert-info text-center"><i class="fa-solid fa-info-circle ml-2"></i>هیچ مشتری‌ای برای این ارگان یافت نشد.</div>`;
                    }
                    showModal('organization-customers-modal');
                })
                .catch(error => {
                    console.error('خطا:', error);
                    alert('خطای شبکه در بارگیری مشتریان.');
                })
                .finally(() => {
                    hideLoadingOverlay();
                });
        }

        // Override hideModal برای این صفحه
        function hideModalCustom(modalId) {
            hideModal(modalId);
            hideLoadingOverlay(); // همیشه loading overlay را پاک کن
        }
    </script>
</body>
</html>

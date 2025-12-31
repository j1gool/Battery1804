<?php
/**
 * صفحه مدیریت اپراتورها - نسخه مستقیم
 */
require_once(dirname(dirname(__DIR__)) . '/config.php');
require_once(dirname(__DIR__) . '/includes/sidebar.php');

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی ادمین
if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    redirect('../../login.php');
}

$pageTitle = 'مدیریت اپراتورها';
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
    
    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- CSS -->
    <link href="/css/style.css" rel="stylesheet">
    <link href="/css/modal.css" rel="stylesheet">
    <link href="/css/manager-admin.css" rel="stylesheet">
    <link href="/css/settlement.css" rel="stylesheet">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- JavaScript -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="/js/modal.js"></script>
    
    <?php $csrfToken = Utils::generateCSRFToken(); ?>
    <meta name="csrf-token" content="<?php echo $csrfToken; ?>">
    <script>window.csrf_token = '<?php echo $csrfToken; ?>';</script>
</head>
<body>
    <div class="layout-wrapper">
        <?php renderSidebar('managers_admin'); ?>
        
        <!-- محتوای اصلی -->
        <main class="content">
            <div class="page-header">
                <h1><i class="fas fa-user-tie"></i> مدیریت اپراتورها</h1>
                <div class="manager-tabs">
                    <button class="tab active" data-section="list">
                        <i class="fas fa-list"></i> لیست اپراتورها
                    </button>
                    <button class="tab" data-section="refers">
                        <i class="fas fa-user-tag"></i> معرف‌های اپراتورها
                    </button>
                    <button class="tab" data-section="commission">
                        <i class="fas fa-percentage"></i> تنظیمات کمیسیون
                    </button>
                    <button class="tab" data-section="coworkers">
                        <i class="fas fa-user-friends"></i> همکاران
                    </button>
                    <button class="tab" data-section="settlement">
                        <i class="fas fa-money-bill-wave"></i> تسویه حساب
                    </button>
                </div>
            </div>
            
            <!-- محتوای اصلی -->
            <div id="manager-content"></div>

            <!-- اقدامات پایین صفحه (داخل محتوای صفحه) -->
            <div class="content-actions" id="content-actions">
                <!-- دکمه افزودن اپراتور - فقط در تب لیست اپراتورها -->
                <button class="btn-add" id="btnAddOperator" onclick="managerTabNav.showAddManagerModal()" style="display: none;">
                    ➕ افزودن اپراتور
                </button>
                
                <!-- دکمه اضافه کردن معرف - فقط در تب معرف‌های اپراتورها -->
                <button class="btn-add" id="btnAddReferrer" onclick="managerTabNav.showAddReferrerModal()" style="display: none;">
                    ➕ اضافه کردن معرف
                </button>
            </div>
        </main>
    </div>

    <!-- مودال افزودن اپراتور - نسخه Industrial‑Fantasy -->
    <div class="modal fade" id="addManagerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-md">
            <div class="modal-content manager-modal">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-user-plus"></i> افزودن اپراتور جدید
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <form id="addManagerForm">
                        <div class="mb-3">
                            <label class="form-label">نام کامل *</label>
                            <input type="text" class="form-control" name="name" placeholder="مثلاً علی احمدی" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">شماره تماس *</label>
                            <input type="text" class="form-control" name="phone" placeholder="09123456789" required>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">رمز عبور *</label>
                                <input type="password" class="form-control" name="password" minlength="6" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">تایید رمز عبور *</label>
                                <input type="password" class="form-control" name="confirm_password" minlength="6" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">کد ملی (اختیاری)</label>
                            <input type="text" class="form-control" name="national_code" maxlength="10">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">نقش کاربر</label>
                            <select class="form-select" name="role">
                                <option value="operator">اپراتور</option>
                            </select>
                        </div>

                        <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                    </form>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                    <button type="button" class="btn btn-primary" onclick="managerTabNav.submitAddManager()">افزودن اپراتور</button>
                </div>
            </div>
    </div>
</div>

<!-- مودال اضافه کردن معرف -->
<div class="modal fade" id="addReferrerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-user-plus"></i> اضافه کردن معرف جدید
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
            </div>
            <div class="modal-body">
                <form id="addReferrerForm">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="addRefName" class="form-label">نام معرف *</label>
                            <input type="text" class="form-control" id="addRefName" name="name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="addRefPhone" class="form-label">شماره تماس *</label>
                            <input type="text" class="form-control" id="addRefPhone" name="phone" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="addRefManager" class="form-label">اپراتور مسئول (ادمین/منیجر) *</label>
                        <select class="form-select" id="addRefManager" name="manager_id" required>
                            <option value="">انتخاب اپراتور</option>
                        </select>
                    </div>
                    <!-- CSRF token removed for this form -->
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                <button type="button" class="btn btn-primary" onclick="managerTabNav.submitAddReferrer()">
                    <i class="fas fa-plus"></i> اضافه کردن معرف
                </button>
            </div>
        </div>
    </div>
</div>

<!-- مودال ویرایش معرف - تک نسخه -->
<div class="modal fade" id="editReferrerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-edit"></i> ویرایش معرف
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
            </div>
            <div class="modal-body">
                <form id="editReferrerForm">
                    <input type="hidden" id="editReferrerId" name="id">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="editRefName" class="form-label">نام معرف *</label>
                            <input type="text" class="form-control" id="editRefName" name="name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="editRefPhone" class="form-label">شماره تماس *</label>
                            <input type="text" class="form-control" id="editRefPhone" name="phone" required>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                <button type="button" class="btn btn-primary" onclick="saveReferrerChanges()">
                    <i class="fas fa-save"></i> ذخیره تغییرات
                </button>
            </div>
        </div>
    </div>
</div>

<!-- مودال آمار معرف - تک نسخه -->
<div class="modal fade" id="referrerStatsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-chart-bar"></i> آمار معرف
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-4">
                        <div class="info-card">
                            <h6><i class="fas fa-user"></i> اطلاعات معرف</h6>
                            <p><strong>نام:</strong> <span id="statsRefName">-</span></p>
                            <p><strong>شماره تماس:</strong> <span id="statsRefPhone">-</span></p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="info-card">
                            <h6><i class="fas fa-shopping-cart"></i> آمار فروش</h6>
                            <p><strong>کل فروش‌ها:</strong> <span id="statsTotalSales">0</span></p>
                            <p><strong>آخرین فروش:</strong> <span id="statsLastSale">-</span></p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="info-card">
                            <h6><i class="fas fa-users"></i> زیرمجموعه‌ها</h6>
                            <div id="statsSubRefs" class="sub-referrers-list">
                                <div class="text-center text-muted">
                                    <i class="fas fa-spinner fa-spin"></i> در حال بارگذاری...
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row mt-4">
                    <div class="col-12">
                        <div class="info-card">
                            <h6><i class="fas fa-user-friends"></i> مشتری‌های مرتبط</h6>
                            <div id="statsCustomers" class="customers-list">
                                <div class="text-center text-muted">
                                    <i class="fas fa-spinner fa-spin"></i> در حال بارگذاری...
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">بستن</button>
            </div>
        </div>
    </div>
</div>

<!-- مودال آمار اپراتور -->
<div class="modal fade" id="managerStatsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-chart-line"></i> آمار اپراتور
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="info-card">
                            <h6><i class="fas fa-user-tie"></i> اطلاعات اپراتور</h6>
                            <p><strong>نام:</strong> <span id="statsManagerName">-</span></p>
                            <p><strong>شماره تماس:</strong> <span id="statsManagerPhone">-</span></p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="info-card">
                            <h6><i class="fas fa-chart-bar"></i> آمار کلی</h6>
                            <p><strong>تعداد معرف‌ها:</strong> <span id="statsTotalRefs">0</span></p>
                            <p><strong>فروش کل:</strong> <span id="statsTotalSales">0</span> ریال</p>
                        </div>
                    </div>
                </div>
                <div class="row mt-4">
                    <div class="col-12">
                        <div class="info-card">
                            <h6><i class="fas fa-users"></i> لیست معرف‌ها (مرتب بر اساس فروش)</h6>
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <th>نام معرف</th>
                                            <th>شماره تماس</th>
                                            <th>تعداد فروش</th>
                                            <th>مبلغ کل</th>
                                        </tr>
                                    </thead>
                                    <tbody id="statsRefList">
                                        <tr>
                                            <td colspan="4" class="text-center text-muted">
                                                <i class="fas fa-spinner fa-spin"></i> در حال بارگذاری...
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">بستن</button>
            </div>
        </div>
    </div>
</div>

    <!-- JavaScript -->
    <script src="/js/manager-admin.js"></script>
    <script>
        // مدیریت سایدبار موبایل
        function toggleSidebar() {
            const sidebar = document.querySelector('.sidebar');
            sidebar.classList.toggle('show');
        }
        
        // بستن سایدبار هنگام کلیک روی محتوا در موبایل
        document.addEventListener('click', function(e) {
            if (window.innerWidth <= 768) {
                const sidebar = document.querySelector('.sidebar');
                const content = document.querySelector('.content');
                if (!sidebar.contains(e.target) && sidebar.classList.contains('show')) {
                    sidebar.classList.remove('show');
                }
            }
        });
    </script>
</body>
</html>
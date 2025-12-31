<?php
/**
 * Layout Base مرکزی - سایدبار واحد و بخش محتوا
 * برای پروژه battery-1804.ir
 */

function renderLayout($pageTitle = '', $currentPage = '') {
    ?>
    <!DOCTYPE html>
    <html lang="fa" dir="rtl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo $pageTitle ? $pageTitle . ' - ' : ''; ?>سیستم مشتریان</title>
        
        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
        
        <!-- CSS -->
            <link href="/css/style.css" rel="stylesheet">
    <link href="/css/modal.css" rel="stylesheet">
        
        <!-- JavaScript -->
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
        <script src="/js/modal.js"></script>
        
        <script>window.csrf_token = '<?php echo Utils::generateCSRFToken(); ?>';</script>
    </head>
    <body>
        <div class="layout-wrapper">
            <!-- سایدبار -->
            <?php renderSidebar($currentPage); ?>
            
            <!-- محتوای اصلی -->
            <main class="content">
                <?php
                // محتوا توسط صفحه فراخوانی کننده تعریف می‌شود
                if (function_exists('renderPageContent')) {
                    renderPageContent();
                }
                ?>
            </main>
        </div>
        
        <!-- JavaScript اضافی -->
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
    <?php
}

function renderSidebar($currentPage = '') {
    $userRole = $_SESSION['role'] ?? 'guest';
    $userName = $_SESSION['name'] ?? 'کاربر';
    ?>
    <nav class="sidebar">
        <div class="sidebar-header">
            <div class="system-title">سیستم مشتریان</div>
            <div class="system-version">1.9</div>
            <div class="user-info">
                <i class="fas fa-user-circle"></i>
                <span><?php echo htmlspecialchars($userName); ?></span>
            </div>
        </div>
        
        <ul class="menu">
            <?php if ($userRole !== 'manager'): ?>
                <!-- منوهای مشترک - فقط برای اپراتورها -->
                <li>
                    <a href="/invoice_new.php" class="menu-item <?php echo $currentPage === 'invoice_new' ? 'active' : ''; ?>">
                        <i class="fas fa-file-invoice menu-icon"></i>
                        <span class="menu-text">ثبت فاکتور</span>
                    </a>
                </li>
                
                <li>
                    <a href="/customers.php" class="menu-item <?php echo $currentPage === 'customers' ? 'active' : ''; ?>">
                        <i class="fas fa-users menu-icon"></i>
                        <span class="menu-text">مشتریان</span>
                    </a>
                </li>
                
                <li>
                    <a href="/organizations.php" class="menu-item <?php echo $currentPage === 'organizations' ? 'active' : ''; ?>">
                        <i class="fas fa-building menu-icon"></i>
                        <span class="menu-text">ارگان‌ها</span>
                    </a>
                </li>
            <?php endif; ?>
            
            <?php if ($userRole === 'admin'): ?>
                <!-- منوهای مخصوص ادمین -->
                <li>
                    <a href="/admin/dashboard.php" class="menu-item <?php echo $currentPage === 'admin_dashboard' ? 'active' : ''; ?>">
                        <i class="fas fa-tachometer-alt menu-icon"></i>
                        <span class="menu-text">داشبورد مدیریت</span>
                    </a>
                </li>
                
                <li>
                    <a href="/collaborators.php" class="menu-item <?php echo $currentPage === 'collaborators' ? 'active' : ''; ?>">
                        <i class="fas fa-user-friends menu-icon"></i>
                        <span class="menu-text">همکاران</span>
                    </a>
                </li>
                
                <li>
                    <a href="/admin/operators.php" class="menu-item <?php echo $currentPage === 'operators' ? 'active' : ''; ?>">
                        <i class="fas fa-user-tie menu-icon"></i>
                        <span class="menu-text">مدیریت اپراتورها</span>
                    </a>
                </li>
                
                <li>
                    <a href="/admin/reports.php" class="menu-item <?php echo $currentPage === 'reports' ? 'active' : ''; ?>">
                        <i class="fas fa-chart-bar menu-icon"></i>
                        <span class="menu-text">گزارش‌گیری</span>
                    </a>
                </li>
                
                <li>
                    <a href="/admin/settlement.php" class="menu-item <?php echo $currentPage === 'settlement' ? 'active' : ''; ?>">
                        <i class="fas fa-calculator menu-icon"></i>
                        <span class="menu-text">تسویه حساب</span>
                    </a>
                </li>
                
            <?php elseif ($userRole === 'manager'): ?>
                <!-- منوهای مخصوص منیجر -->
                <li>
                    <a href="/Manager/manager/commission.php" class="menu-item <?php echo $currentPage === 'commission' ? 'active' : ''; ?>">
                        <i class="fas fa-calculator menu-icon"></i>
                        <span class="menu-text">محاسبه سود</span>
                    </a>
                </li>
                
                <li>
                    <a href="/Manager/manager/referrers_manager.php" class="menu-item <?php echo $currentPage === 'referrers' ? 'active' : ''; ?>">
                        <i class="fas fa-handshake menu-icon"></i>
                        <span class="menu-text">معرف‌های من</span>
                    </a>
                </li>
                
            <?php else: ?>
                <!-- منوهای پیش‌فرض -->
                <li>
                    <a href="/collaborators.php" class="menu-item <?php echo $currentPage === 'collaborators' ? 'active' : ''; ?>">
                        <i class="fas fa-user-friends menu-icon"></i>
                        <span class="menu-text">همکاران</span>
                    </a>
                </li>
            <?php endif; ?>
            
            <!-- منوی خروج -->
            <li>
                <a href="/logout.php" class="menu-item">
                    <i class="fas fa-sign-out-alt menu-icon"></i>
                    <span class="menu-text">خروج</span>
                </a>
            </li>
        </ul>
        
        <!-- دکمه همبرگر برای موبایل -->
        <button class="sidebar-toggle" onclick="toggleSidebar()">
            <i class="fas fa-bars"></i>
        </button>
    </nav>
    <?php
}
?>

<?php
/**
 * کامپوننت سایدبار - نمایش منوها بر اساس رول کاربر
 */
function renderSidebar($currentPage = '') {
    $userRole = $_SESSION['role'] ?? 'guest';
    ?>
    <aside class="sidebar">
        <div class="sidebar-header" style="font-family: 'Vazirmatn', sans-serif;">
            <div class="sidebar-brand">سیستم مشتریان</div>
            <div class="sidebar-version">1.9</div>
        </div>
        <div class="sidebar-menu">
            <?php if ($userRole === 'admin'): ?>
                <!-- منوهای مخصوص ادمین - داشبورد اول -->
                <a href="/admin/dashboard.php" class="menu-item <?php echo $currentPage === 'admin_dashboard' ? 'active' : ''; ?>">
                    <i class="fa-solid fa-gauge-high menu-icon"></i>
                    <span class="menu-text">داشبورد مدیریت</span>
                </a>
            <?php endif; ?>
            
            <?php if ($userRole !== 'manager'): ?>
                <!-- منوهای مشترک - فقط برای اپراتورها -->
                <a href="/invoice_new.php" class="menu-item <?php echo $currentPage === 'invoice_new' ? 'active' : ''; ?>">
                    <i class="fa-solid fa-file-invoice-dollar menu-icon"></i>
                    <span class="menu-text">ثبت فاکتور</span>
                </a>
                
                <a href="/customers.php" class="menu-item <?php echo $currentPage === 'customers' ? 'active' : ''; ?>">
                    <i class="fa-solid fa-users menu-icon"></i>
                    <span class="menu-text">مشتری‌ها</span>
                </a>
                
                <a href="/purchases.php" class="menu-item <?php echo $currentPage === 'purchases' ? 'active' : ''; ?>">
                    <i class="fa-solid fa-shopping-cart menu-icon"></i>
                    <span class="menu-text">خریدها</span>
                </a>

                <a href="/accounting.php" class="menu-item <?php echo $currentPage === 'accounting' ? 'active' : ''; ?>">
                    <i class="fa-solid fa-calculator menu-icon"></i>
                    <span class="menu-text">حسابداری</span>
                </a>

                <a href="/organizations.php" class="menu-item <?php echo $currentPage === 'organizations' ? 'active' : ''; ?>">
                    <i class="fa-solid fa-building menu-icon"></i>
                    <span class="menu-text">ارگان‌ها</span>
                </a>
            <?php endif; ?>
            
            <?php if ($userRole === 'admin'): ?>
                <!-- منوهای مدیریتی ادمین -->
                <a href="/admin/operators.php" class="menu-item <?php echo $currentPage === 'operators' ? 'active' : ''; ?>">
                    <i class="fa-solid fa-user-gear menu-icon"></i>
                    <span class="menu-text">مدیریت منیجرها</span>
                </a>
                
                <a href="/admin/reports.php" class="menu-item <?php echo $currentPage === 'reports' ? 'active' : ''; ?>">
                    <i class="fa-solid fa-chart-line menu-icon"></i>
                    <span class="menu-text">گزارش‌گیری</span>
                </a>
                
                <a href="/admin/settlement.php" class="menu-item <?php echo $currentPage === 'settlement' ? 'active' : ''; ?>">
                    <i class="fa-solid fa-money-check-dollar menu-icon"></i>
                    <span class="menu-text">تسویه حساب</span>
                </a>
                
            <?php elseif ($userRole === 'manager'): ?>
                <!-- منوهای مخصوص منیجر -->
                <a href="/Manager/manager/commission.php" class="menu-item <?php echo $currentPage === 'commission' ? 'active' : ''; ?>">
                    <i class="fa-solid fa-sack-dollar menu-icon"></i>
                    <span class="menu-text">محاسبه سود</span>
                </a>
                
                <a href="/Manager/manager/referrers_manager.php" class="menu-item <?php echo $currentPage === 'referrers' ? 'active' : ''; ?>">
                    <i class="fa-solid fa-user-group menu-icon"></i>
                    <span class="menu-text">معرف‌های من</span>
                </a>
                
            <?php endif; ?>
            
            <!-- منوی خروج -->
            <a href="/logout.php" class="menu-item">
                <i class="fa-solid fa-right-from-bracket menu-icon"></i>
                <span class="menu-text">خروج</span>
            </a>
        </div>
    </aside>
    <?php
}

/**
 * نمایش اطلاعات کاربر در سایدبار
 */
function renderUserInfo() {
    $userName = $_SESSION['name'] ?? 'کاربر';
    $userRole = $_SESSION['role'] ?? 'guest';
    $roleText = '';
    
    switch ($userRole) {
        case 'admin':
            $roleText = 'مدیر سیستم';
            break;
        case 'manager':
            $roleText = 'منیجر';
            break;
        case 'operator':
            $roleText = 'اپراتور';
            break;
        default:
            $roleText = 'کاربر';
    }
    ?>
    <div class="user-info">
        <div class="user-avatar">
            <i class="fas fa-user-circle"></i>
        </div>
        <div class="user-details">
            <div class="user-name"><?php echo htmlspecialchars($userName); ?></div>
            <div class="user-role"><?php echo $roleText; ?></div>
        </div>
    </div>
    <?php
}
?>

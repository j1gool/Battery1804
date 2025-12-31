<?php
/**
 * صفحه تنظیمات کمیسیون - ادمین
 * تنظیم درصدهای کمیسیون و فعال/غیرفعال کردن سیستم
 */
require_once dirname(dirname(__DIR__)) . '/config.php';

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی ادمین
if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    redirect('../../login.php');
}

$pageTitle = 'تنظیمات کمیسیون';

// دریافت تنظیمات فعلی
$db = Database::getInstance();
$settings = [];

try {
    $db->query("SELECT setting_key, setting_value FROM commission_settings");
    $results = $db->getAll();
    
    foreach ($results as $result) {
        $settings[$result['setting_key']] = $result['setting_value'];
    }
} catch (Exception $e) {
    // تنظیمات پیش‌فرض
    $settings = [
        'referrer_percentage' => '3',
        'manager_percentage' => '2',
        'system_active' => '1'
    ];
}

// پردازش فرم
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $referrerPercentage = (float)$_POST['referrer_percentage'];
    $managerPercentage = (float)$_POST['manager_percentage'];
    $systemActive = isset($_POST['system_active']) ? '1' : '0';
    
    try {
        $db->beginTransaction();
        
        // ذخیره درصد معرف
        $db->query("
            INSERT INTO commission_settings (setting_key, setting_value, description) 
            VALUES ('referrer_percentage', :value, 'درصد کمیسیون معرف') 
            ON DUPLICATE KEY UPDATE setting_value = :value, updated_at = CURRENT_TIMESTAMP
        ", ['value' => $referrerPercentage]);
        
        // ذخیره درصد منیجر
        $db->query("
            INSERT INTO commission_settings (setting_key, setting_value, description) 
            VALUES ('manager_percentage', :value, 'درصد کمیسیون منیجر') 
            ON DUPLICATE KEY UPDATE setting_value = :value, updated_at = CURRENT_TIMESTAMP
        ", ['value' => $managerPercentage]);
        
        // ذخیره وضعیت سیستم
        $db->query("
            INSERT INTO commission_settings (setting_key, setting_value, description) 
            VALUES ('system_active', :value, 'وضعیت فعال بودن سیستم کمیسیون') 
            ON DUPLICATE KEY UPDATE setting_value = :value, updated_at = CURRENT_TIMESTAMP
        ", ['value' => $systemActive]);
        
        $db->commit();
        
        $alert = Utils::createAlert('success', 'تنظیمات با موفقیت ذخیره شد');
        
        // به‌روزرسانی تنظیمات محلی
        $settings['referrer_percentage'] = $referrerPercentage;
        $settings['manager_percentage'] = $managerPercentage;
        $settings['system_active'] = $systemActive;
        
    } catch (Exception $e) {
        $db->rollback();
        $alert = Utils::createAlert('danger', 'خطا در ذخیره تنظیمات: ' . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> | <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../../css/style.css" rel="stylesheet">
    <style>
        .commission-header {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            text-align: center;
        }
        .settings-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .form-label {
            font-weight: bold;
            color: #333;
            margin-bottom: 10px;
        }
        .form-control {
            border-radius: 10px;
            border: 2px solid #e9ecef;
            padding: 12px 15px;
            font-size: 1rem;
        }
        .form-control:focus {
            border-color: #28a745;
            box-shadow: 0 0 0 0.2rem rgba(40, 167, 69, 0.25);
        }
        .btn-save {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border: none;
            border-radius: 10px;
            padding: 12px 30px;
            font-size: 1.1rem;
            font-weight: bold;
            color: white;
        }
        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(40, 167, 69, 0.3);
        }
        .status-badge {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: bold;
        }
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        /* استایل زیرمنوها */
        .menu-group {
            margin-bottom: 10px;
        }
        .menu-group-header {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: #0d6efd;
            cursor: pointer;
            border-radius: 8px;
            transition: all 0.3s ease;
            background: rgba(13,110,253,0.08);
            border-right: 3px solid rgba(13,110,253,0.5);
        }
        .menu-group-header:hover {
            background: rgba(13,110,253,0.15);
            color: #0b5ed7;
        }
        .menu-group-header .menu-icon {
            margin-left: 10px;
            font-size: 1.1rem;
        }
        .menu-group-header .menu-text {
            flex: 1;
            font-weight: 600;
        }
        .menu-group-header .menu-arrow {
            font-size: 0.8rem;
            transition: transform 0.3s ease;
        }
    </style>
</head>
<body>
    <div class="dashboard-layout">
        <!-- سایدبار -->
        <?php 
        // استفاده از سایدبار اصلی با مسیر مطلق از ریشه
        require_once(dirname(__DIR__) . '/includes/sidebar.php');
        renderSidebar('commission_settings');
        ?>
        
        <!-- محتوای اصلی -->

        <main class="main-content">
            <div class="commission-header">
                <h1><i class="fas fa-cog"></i> تنظیمات کمیسیون</h1>
                <p>تنظیم درصدهای کمیسیون و فعال/غیرفعال کردن سیستم</p>
            </div>

            <?php if (isset($alert)) echo $alert; ?>

            <div class="settings-card">
                <form method="POST">
                    <div class="row">
                        <div class="col-md-6 mb-4">
                            <label for="referrer_percentage" class="form-label">
                                <i class="fas fa-percentage"></i> درصد کمیسیون معرف
                            </label>
                            <div class="input-group">
                                <input type="number" 
                                       class="form-control" 
                                       id="referrer_percentage" 
                                       name="referrer_percentage" 
                                       value="<?php echo $settings['referrer_percentage'] ?? '3'; ?>" 
                                       min="0" 
                                       max="100" 
                                       step="0.1" 
                                       required>
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                        
                        <div class="col-md-6 mb-4">
                            <label for="manager_percentage" class="form-label">
                                <i class="fas fa-percentage"></i> درصد کمیسیون منیجر
                            </label>
                            <div class="input-group">
                                <input type="number" 
                                       class="form-control" 
                                       id="manager_percentage" 
                                       name="manager_percentage" 
                                       value="<?php echo $settings['manager_percentage'] ?? '2'; ?>" 
                                       min="0" 
                                       max="100" 
                                       step="0.1" 
                                       required>
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-12 mb-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" 
                                       type="checkbox" 
                                       id="system_active" 
                                       name="system_active" 
                                       <?php echo ($settings['system_active'] ?? '1') == '1' ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="system_active">
                                    <i class="fas fa-toggle-on"></i> سیستم کمیسیون فعال باشد
                                </label>
                            </div>
                            <small class="form-text text-muted">
                                در صورت غیرفعال بودن، هیچ کمیسیونی محاسبه نخواهد شد
                            </small>
                        </div>
                    </div>
                    
                    <div class="text-center">
                        <button type="submit" class="btn btn-save">
                            <i class="fas fa-save"></i> ذخیره تنظیمات
                        </button>
                    </div>
                </form>
            </div>
            
            <div class="settings-card">
                <h4><i class="fas fa-info-circle"></i> وضعیت فعلی سیستم</h4>
                <div class="row">
                    <div class="col-md-4">
                        <div class="text-center">
                            <h5>درصد معرف</h5>
                            <span class="status-badge status-active">
                                <?php echo $settings['referrer_percentage'] ?? '3'; ?>%
                            </span>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-center">
                            <h5>درصد منیجر</h5>
                            <span class="status-badge status-active">
                                <?php echo $settings['manager_percentage'] ?? '2'; ?>%
                            </span>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-center">
                            <h5>وضعیت سیستم</h5>
                            <span class="status-badge <?php echo ($settings['system_active'] ?? '1') == '1' ? 'status-active' : 'status-inactive'; ?>">
                                <?php echo ($settings['system_active'] ?? '1') == '1' ? 'فعال' : 'غیرفعال'; ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // مدیریت زیرمنوها
        document.addEventListener('DOMContentLoaded', function() {
            const menuGroups = document.querySelectorAll('.menu-group');
            
            menuGroups.forEach(group => {
                const header = group.querySelector('.menu-group-header');
                const content = group.querySelector('.menu-group-content');
                const arrow = header.querySelector('.menu-arrow');
                
                header.addEventListener('click', function() {
                    const isOpen = content.style.display === 'block';
                    
                    if (isOpen) {
                        content.style.display = 'none';
                        arrow.style.transform = 'rotate(0deg)';
                    } else {
                        content.style.display = 'block';
                        arrow.style.transform = 'rotate(180deg)';
                    }
                });
            });
        });
    </script>
</body>
</html>

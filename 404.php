<?php
/**
 * صفحه خطای 404 - صفحه یافت نشد
 * Domain: battery-1804.ir
 */

require_once 'config.php';

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// تنظیم کد وضعیت HTTP
http_response_code(404);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>صفحه یافت نشد - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Vazir', 'Tahoma', sans-serif;
        }
        .error-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .error-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 3rem;
            text-align: center;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            backdrop-filter: blur(10px);
        }
        .error-icon {
            font-size: 6rem;
            color: #e74c3c;
            margin-bottom: 1rem;
        }
        .error-title {
            font-size: 2.5rem;
            color: #2c3e50;
            margin-bottom: 1rem;
            font-weight: bold;
        }
        .error-message {
            font-size: 1.2rem;
            color: #7f8c8d;
            margin-bottom: 2rem;
            line-height: 1.6;
        }
        .btn-home {
            background: linear-gradient(45deg, #667eea, #764ba2);
            border: none;
            padding: 12px 30px;
            border-radius: 25px;
            color: white;
            text-decoration: none;
            font-weight: bold;
            transition: all 0.3s ease;
            display: inline-block;
        }
        .btn-home:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.2);
            color: white;
        }
        .site-info {
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid #ecf0f1;
            color: #95a5a6;
            font-size: 0.9rem;
        }
    </style>
</head>
<body>
    <div class="error-container">
        <div class="error-card">
            <div class="error-icon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h1 class="error-title">404</h1>
            <p class="error-message">
                متأسفانه صفحه‌ای که به دنبال آن هستید یافت نشد.<br>
                ممکن است آدرس اشتباه باشد یا صفحه حذف شده باشد.
            </p>
            <a href="<?php echo url('dashboard.php'); ?>" class="btn-home">
                <i class="fas fa-home me-2"></i>
                بازگشت به صفحه اصلی
            </a>
            <div class="site-info">
                <p><strong><?php echo SITE_NAME; ?></strong></p>
                <p>دامین: battery-1804.ir</p>
                <p>سیستم مدیریت مشتری - باطری سیار 1804</p>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

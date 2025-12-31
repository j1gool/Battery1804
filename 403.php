<?php
/**
 * صفحه خطای 403 - دسترسی غیرمجاز
 * Domain: battery-1804.ir
 */

require_once 'config.php';

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// تنظیم کد وضعیت HTTP
http_response_code(403);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>دسترسی غیرمجاز - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <style>
        body {
            background: linear-gradient(135deg, #f39c12 0%, #e67e22 100%);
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
            color: #f39c12;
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
            background: linear-gradient(45deg, #f39c12, #e67e22);
            border: none;
            padding: 12px 30px;
            border-radius: 25px;
            color: white;
            font-size: 1.1rem;
            text-decoration: none;
            display: inline-block;
            transition: transform 0.3s;
        }
        .btn-home:hover {
            transform: scale(1.05);
            color: white;
        }
    </style>
</head>
<body>
    <div class="error-container">
        <div class="error-card">
            <i class="fas fa-ban error-icon"></i>
            <h1 class="error-title">403 - دسترسی غیرمجاز</h1>
            <p class="error-message">
                متأسفانه شما اجازه دسترسی به این صفحه را ندارید.<br>
                لطفاً با مدیر سیستم تماس بگیرید.
            </p>
            <a href="<?php echo BASE_URL; ?>" class="btn-home">
                <i class="fas fa-home"></i> بازگشت به صفحه اصلی
            </a>
        </div>
    </div>
</body>
</html>


<?php
require_once 'config.php';

$db = Database::getInstance();
$alert = '';
$rewardThreshold = 5;


// پردازش فرم ثبت‌نام
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_customer'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('خطای امنیتی! لطفاً دوباره تلاش کنید.', 'danger');
    } else {
        $name = Utils::sanitize($_POST['name'] ?? '');
        $phone = Utils::sanitize($_POST['phone'] ?? '');
        $nationalId = Utils::sanitize($_POST['national_id'] ?? '');
        $email = Utils::sanitize($_POST['email'] ?? '');
        $address = Utils::sanitize($_POST['address'] ?? '');
        $postalCode = Utils::sanitize($_POST['postal_code'] ?? '');
        $organizationId = !empty($_POST['organization_id']) ? (int)$_POST['organization_id'] : null;
        $referrerCode = Utils::sanitize($_POST['referrer_code'] ?? '');
        $referrerId = null;
        $errors = [];

        // اعتبارسنجی سمت سرور
        if (empty($name)) $errors[] = 'نام و نام خانوادگی الزامی است.';
        if (empty($phone) || !preg_match('/^(09)[0-9]{9}$/', $phone)) $errors[] = 'شماره تلفن معتبر نیست.';
        if (!empty($nationalId) && !preg_match('/^[0-9]{10}$/', $nationalId)) $errors[] = 'کد ملی معتبر نیست.';
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'ایمیل معتبر نیست.';
        if (!empty($postalCode) && !preg_match('/^[0-9]{10}$/', $postalCode)) $errors[] = 'کد پستی معتبر نیست.';

        // بررسی کد معرف
        if (!empty($referrerCode)) {
            $db->query("SELECT id, phone, name, rewarded_referrals, (SELECT COUNT(*) FROM customers c WHERE c.referrer_id = r.id) as referral_count FROM referrers r WHERE referrer_code = :code", ['code' => $referrerCode]);
            $referrer = $db->getOne();
            if ($referrer) {
                $referrerId = $referrer['id'];
            } else {
                $errors[] = 'کد معرف معتبر نیست.';
            }
        }

        if (count($errors) === 0) {
            try {
                $db->query("SELECT id FROM customers WHERE phone = :phone OR (national_id = :nationalId AND national_id != '')", ['phone' => $phone, 'nationalId' => $nationalId]);
                if ($db->rowCount() > 0) {
                    $alert = Utils::createAlert('مشتری با این شماره تلفن یا کد ملی قبلاً ثبت شده است.', 'warning');
                } else {
                    $db->query("INSERT INTO customers (name, phone, national_id, email, address, postal_code, organization_id, referrer_id) VALUES (:name, :phone, :nationalId, :email, :address, :postalCode, :organizationId, :referrerId)", [
                        'name' => $name,
                        'phone' => $phone,
                        'nationalId' => $nationalId ?: null,
                        'email' => $email ?: null,
                        'address' => $address ?: null,
                        'postalCode' => $postalCode ?: null,
                        'organizationId' => $organizationId,
                        'referrerId' => $referrerId
                    ]);
                    $customerId = $db->lastInsertId();

                    $alert = Utils::createAlert('مشتری جدید با موفقیت ثبت شد.', 'success');
                }
            } catch (PDOException $e) {
                $alert = Utils::createAlert('خطا در ثبت مشتری: ' . $e->getMessage(), 'danger');
            }
        } else {
            $alert = Utils::createAlert(implode('<br>', $errors), 'danger');
        }
    }
}

// دریافت لیست ارگان‌ها
$db->query("SELECT id, name FROM organizations ORDER BY name");
$organizations = $db->getAll();

$pageTitle = 'ثبت‌نام مشتری';
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> | <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="css/style.css">
    <style>
        body { background-color: #f8f9fa; font-family: 'IRANSans', sans-serif; }
        .register-container { max-width: 600px; margin: 20px auto; padding: 20px; }
        .form-group { margin-bottom: 1.5rem; }
        .btn-lg { font-size: 1.25rem; padding: 0.75rem 1.5rem; }
        .alert { position: fixed; top: 20px; left: 50%; transform: translateX(-50%); z-index: 1000; width: 90%; max-width: 500px; opacity: 0; transition: opacity 0.5s ease-in-out; }
        .alert.show { opacity: 1; }
        .form-control.is-invalid { border-color: #dc3545; }
        .invalid-feedback { display: none; color: #dc3545; font-size: 0.875rem; }
        .form-control.is-invalid ~ .invalid-feedback { display: block; }
        .shake { animation: shake 0.5s; }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-10px); }
            50% { transform: translateX(10px); }
            75% { transform: translateX(-10px); }
        }
    </style>
</head>
<body>
    <div class="register-container">
        <h2 class="text-center mb-4"><i class="fas fa-user-plus ml-2"></i>ثبت‌نام مشتری جدید</h2>
        <div id="notification-area"><?php echo $alert; ?></div>
        <form method="POST" action="register.php" id="register-form" data-validate>
            <div class="form-group">
                <label for="name" class="form-label">نام و نام خانوادگی <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" class="form-control form-control-lg" required>
                <div class="invalid-feedback">نام و نام خانوادگی الزامی است.</div>
            </div>
            <div class="form-group">
                <label for="phone" class="form-label">شماره تماس <span class="text-danger">*</span></label>
                <input type="text" id="phone" name="phone" class="form-control form-control-lg" placeholder="09123456789" required>
                <div class="invalid-feedback">شماره تلفن باید با 09 شروع شود و 11 رقم باشد.</div>
            </div>
            <div class="form-group">
                <label for="national_id" class="form-label">کد ملی</label>
                <input type="text" id="national_id" name="national_id" class="form-control form-control-lg" placeholder="10 رقم">
                <div class="invalid-feedback">کد ملی باید 10 رقم باشد.</div>
            </div>
            <div class="form-group">
                <label for="email" class="form-label">ایمیل</label>
                <input type="email" id="email" name="email" class="form-control form-control-lg" placeholder="example@domain.com">
                <div class="invalid-feedback">ایمیل معتبر نیست.</div>
            </div>
            <div class="form-group">
                <label for="address" class="form-label">آدرس</label>
                <textarea id="address" name="address" class="form-control form-control-lg"></textarea>
            </div>
            <div class="form-group">
                <label for="postal_code" class="form-label">کد پستی</label>
                <input type="text" id="postal_code" name="postal_code" class="form-control form-control-lg" placeholder="10 رقم">
                <div class="invalid-feedback">کد پستی باید 10 رقم باشد.</div>
            </div>
            <div class="form-group">
                <label for="organization_id" class="form-label">ارگان</label>
                <select id="organization_id" name="organization_id" class="form-control form-control-lg">
                    <option value="">بدون ارگان</option>
                    <?php foreach ($organizations as $org): ?>
                        <option value="<?php echo $org['id']; ?>"><?php echo htmlspecialchars($org['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="referrer_code" class="form-label">کد معرف</label>
                <input type="text" id="referrer_code" name="referrer_code" class="form-control form-control-lg" placeholder="6 کاراکتر">
                <div class="invalid-feedback">کد معرف معتبر نیست.</div>
            </div>
            <input type="hidden" name="add_customer" value="1">
            <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
            <div class="form-actions text-center">
                <button type="submit" class="btn btn-primary btn-lg" id="submit-btn"><i class="fas fa-save ml-1"></i>ثبت مشتری</button>
            </div>
        </form>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/script.js"></script>
    <script>
        $(document).ready(function() {
            // اعتبارسنجی لحظه‌ای
            $('#phone').on('input', function() {
                const value = $(this).val();
                const regex = /^09[0-9]{9}$/;
                $(this).toggleClass('is-invalid', !regex.test(value) && value !== '');
            });

            $('#national_id').on('input', function() {
                const value = $(this).val();
                const regex = /^[0-9]{10}$/;
                $(this).toggleClass('is-invalid', !regex.test(value) && value !== '');
            });

            $('#email').on('input', function() {
                const value = $(this).val();
                const regex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                $(this).toggleClass('is-invalid', !regex.test(value) && value !== '');
            });

            $('#postal_code').on('input', function() {
                const value = $(this).val();
                const regex = /^[0-9]{10}$/;
                $(this).toggleClass('is-invalid', !regex.test(value) && value !== '');
            });

            $('#referrer_code').on('input', function() {
                const value = $(this).val();
                if (value.length > 0 && value.length !== 6) {
                    $(this).addClass('is-invalid');
                } else {
                    $(this).removeClass('is-invalid');
                }
            });

            // ارسال فرم با AJAX
            $('#register-form').on('submit', function(e) {
                e.preventDefault();
                const form = $(this);
                const submitBtn = $('#submit-btn');
                submitBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin ml-1"></i>در حال ثبت...');

                // بررسی اعتبارسنجی سمت کاربر
                let hasError = false;
                if (!$('#name').val()) {
                    $('#name').addClass('is-invalid');
                    hasError = true;
                }
                if (!$('#phone').val() || $('#phone').hasClass('is-invalid')) {
                    $('#phone').addClass('is-invalid');
                    hasError = true;
                }
                if ($('#national_id').val() && $('#national_id').hasClass('is-invalid')) {
                    hasError = true;
                }
                if ($('#email').val() && $('#email').hasClass('is-invalid')) {
                    hasError = true;
                }
                if ($('#postal_code').val() && $('#postal_code').hasClass('is-invalid')) {
                    hasError = true;
                }
                if ($('#referrer_code').val() && $('#referrer_code').hasClass('is-invalid')) {
                    hasError = true;
                }

                if (hasError) {
                    form.addClass('shake');
                    setTimeout(() => form.removeClass('shake'), 500);
                    submitBtn.prop('disabled', false).html('<i class="fas fa-save ml-1"></i>ثبت مشتری');
                    return;
                }

                $.ajax({
                    url: form.attr('action'),
                    method: 'POST',
                    data: form.serialize(),
                    success: function(response) {
                        const parser = new DOMParser();
                        const doc = parser.parseFromString(response, 'text/html');
                        const newAlert = $(doc).find('#notification-area').html();
                        if (newAlert) {
                            $('#notification-area').html(newAlert);
                            $('.alert').addClass('show');
                            setTimeout(() => $('.alert').removeClass('show').parent().html(''), 5000);
                            if (newAlert.includes('alert-success')) {
                                form[0].reset();
                                $('.form-control').removeClass('is-invalid');
                                $('#name').focus();
                            }
                        }
                        submitBtn.prop('disabled', false).html('<i class="fas fa-save ml-1"></i>ثبت مشتری');
                    },
                    error: function() {
                        $('#notification-area').html('<div class="alert alert-danger show">خطا در ارتباط با سرور!</div>');
                        setTimeout(() => $('.alert').removeClass('show').parent().html(''), 5000);
                        submitBtn.prop('disabled', false).html('<i class="fas fa-save ml-1"></i>ثبت مشتری');
                    }
                });
            });
        });
    </script>
</body>
</html>
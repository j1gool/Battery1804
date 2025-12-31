<?php
require_once 'config.php';
require_once 'admin/includes/sidebar.php';
require_once __DIR__ . '/services/AccountingInvoiceService.php';
require_once __DIR__ . '/services/AccountingReportService.php';
require_once __DIR__ . '/includes/accounting_helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isLoggedIn()) {
    redirect('login.php');
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'manager') {
    redirect('Manager/manager/commission.php');
}

$pageTitle = 'حسابداری';
$invoiceService = new AccountingInvoiceService();
$filters = accountingCollectFilters($_GET);
$perPageOptions = [20, 50, 100];
$perPage = (int)($_GET['per_page'] ?? 20);
if (!in_array($perPage, $perPageOptions, true)) {
    $perPage = 20;
}
$page = max(1, (int)($_GET['page'] ?? 1));
$totalInvoices = $invoiceService->countInvoices($filters);
$totalPages = max(1, (int)ceil($totalInvoices / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$filtersWithPagination = $filters;
$filtersWithPagination['limit'] = $perPage;
$filtersWithPagination['offset'] = ($page - 1) * $perPage;
$invoices = $invoiceService->fetchInvoices($filtersWithPagination);
$summary = $invoiceService->summarize($invoices);
$todayGregorian = date('Y-m-d');
$monthStart = date('Y-m-01');
$todayCount = $invoiceService->countByDateRange($todayGregorian, $todayGregorian);
$monthCount = $invoiceService->countByDateRange($monthStart, $todayGregorian);
$todaySums = $invoiceService->sumPaymentsByDateRange($todayGregorian, $todayGregorian);
$monthSums = $invoiceService->sumPaymentsByDateRange($monthStart, $todayGregorian);
$unexportedCount = $invoiceService->countInvoices(array_merge($filters, ['only_new' => true, 'include_exported' => false]));
$csrfToken = Utils::generateCSRFToken();
$jobLogs = $invoiceService->getRecentJobs(8);

$statusOptions = [
    '' => 'همه وضعیت‌ها',
    'paid' => 'تسویه شده',
    'pending' => 'نسیه / در انتظار',
    'cancelled' => 'لغو شده',
];

$paymentOptions = [
    '' => 'همه روش‌ها',
    'cash' => 'نقد',
    'card_to_card' => 'کارت به کارت',
    'pos' => 'کارتخوان',
    'cheque' => 'چک صیادی',
    'credit' => 'نسیه',
];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> - سیستم مشتریان</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <link rel="stylesheet" href="/css/style.css">
    <style>
        body {
            background: #f6f7fb;
            font-family: 'Vazirmatn', 'IRANSans', sans-serif;
        }
        .layout-wrapper {
            display: flex;
            min-height: 100vh;
            width: 100%;
        }
        .content {
            flex: 1;
            padding: 25px 35px;
            max-width: 1400px;
            width: 100%;
            margin: 0 auto;
        }
        .stats-card {
            background: #fff;
            border-radius: 16px;
            padding: 20px;
            border: 1px solid #e5e7eb;
            box-shadow: 0 15px 40px rgba(15, 23, 42, 0.08);
        }
        .stats-row {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
        }
        .stats-item {
            flex: 1;
            min-width: 200px;
            padding: 15px;
            border-radius: 12px;
            background: #f9fafb;
            border: 1px solid #e5e7eb;
        }
        .stats-item h4 {
            font-size: 14px;
            color: #6b7280;
            margin-bottom: 8px;
        }
        .stats-item strong {
            font-size: 20px;
            color: #111827;
        }
        .filters-card, .table-card {
            margin-top: 20px;
            background: #fff;
            border-radius: 16px;
            padding: 20px;
            border: 1px solid #e5e7eb;
            box-shadow: 0 8px 25px rgba(15, 23, 42, 0.05);
        }
        .table-responsive {
            overflow-x: auto;
        }
        .history-wrapper {
            width: 100%;
            margin: 0;
            padding: 0 35px 40px;
        }
        table th {
            white-space: nowrap;
            background: #f9fafb;
            font-size: 13px;
        }
        .badge-status {
            padding: 5px 10px;
            border-radius: 999px;
            font-size: 12px;
        }
        .badge-status.paid { background: #e0f2fe; color: #0369a1; }
        .badge-status.pending { background: #fef9c3; color: #92400e; }
        .badge-status.cancelled { background: #fee2e2; color: #991b1b; }
        .actions-bar {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 15px;
        }
        @media (min-width: 1600px) {
            .content {
                padding: 35px 50px;
            }
        }

        @media (max-width: 1200px) {
            .content {
                padding: 20px;
            }
            .history-wrapper {
                padding: 0 20px 30px;
            }
            .actions-bar {
                flex-direction: column;
                align-items: stretch;
            }
        }

        @media (max-width: 768px) {
            .content {
                padding: 15px;
            }
            .stats-row {
                flex-direction: column;
            }
            .history-wrapper {
                padding: 0 10px 25px;
            }
            .history-wrapper .table-responsive {
                overflow-x: auto;
            }
        }
        .pagination-bar {
            margin-top: 20px;
            display: flex;
            justify-content: center;
        }
        .pagination {
            display: flex;
            gap: 6px;
            list-style: none;
            padding: 0;
        }
        .pagination a,
        .pagination span {
            padding: 6px 12px;
            border-radius: 8px;
            border: 1px solid #d1d5db;
            text-decoration: none;
            color: #374151;
            font-size: 14px;
        }
        .pagination .active {
            background: #2563eb;
            color: #fff;
            border-color: #2563eb;
        }
        .pagination .disabled {
            opacity: 0.5;
            pointer-events: none;
        }
    </style>
</head>
<body>
    <div class="layout-wrapper">
        <?php renderSidebar('accounting'); ?>
        <main class="content">
            <div class="filters-card">
                <form id="accounting-filter-form" method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">از تاریخ </label>
                        <input type="text" name="date_from" class="form-control" placeholder="1404/09/01" value="<?php echo htmlspecialchars($filters['date_from'] ?? ''); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">تا تاریخ </label>
                        <input type="text" name="date_to" class="form-control" placeholder="1404/09/30" value="<?php echo htmlspecialchars($filters['date_to'] ?? ''); ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">وضعیت</label>
                        <select name="status" class="form-select">
                            <?php foreach ($statusOptions as $value => $label): ?>
                                <option value="<?php echo $value; ?>" <?php echo $filters['status'] === $value ? 'selected' : ''; ?>>
                                    <?php echo $label; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">روش پرداخت</label>
                        <select name="payment_method" class="form-select">
                            <?php foreach ($paymentOptions as $value => $label): ?>
                                <option value="<?php echo $value; ?>" <?php echo $filters['payment_method'] === $value ? 'selected' : ''; ?>>
                                    <?php echo $label; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">وضعیت حسابداری</label>
                        <select name="accountant_seen" class="form-select">
                            <option value="" <?php echo $filters['accountant_seen'] === '' ? 'selected' : ''; ?>>همه</option>
                            <option value="0" <?php echo $filters['accountant_seen'] === '0' ? 'selected' : ''; ?>>دیده نشده</option>
                            <option value="1" <?php echo $filters['accountant_seen'] === '1' ? 'selected' : ''; ?>>دیده شده</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">جستجو (نام / تلفن)</label>
                        <input type="text" name="search" class="form-control" value="<?php echo htmlspecialchars($filters['search'] ?? ''); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">تعداد در هر صفحه</label>
                        <select name="per_page" class="form-select">
                            <?php foreach ($perPageOptions as $option): ?>
                                <option value="<?php echo $option; ?>" <?php echo $perPage === $option ? 'selected' : ''; ?>>
                                    <?php echo $option; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end gap-3 flex-wrap">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="only_new" id="only_new" <?php echo $filters['only_new'] ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="only_new">فقط ارسال‌نشده‌ها</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="include_exported" id="include_exported" <?php echo $filters['include_exported'] ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="include_exported">شامل ارسال‌شده‌ها</label>
                        </div>
                    </div>
                    <div class="col-12 d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-search"></i> اعمال فیلتر</button>
                        <a href="accounting.php" class="btn btn-outline-secondary">پاک کردن فیلترها</a>
                    </div>
                </form>

                <div class="actions-bar">
                    <form method="POST" action="accounting_export.php" target="_blank" class="d-flex align-items-center gap-2 flex-wrap">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                        <?php foreach ($filters as $key => $value): ?>
                            <input type="hidden" name="<?php echo htmlspecialchars($key); ?>" value="<?php echo htmlspecialchars(is_bool($value) ? (int)$value : $value); ?>">
                        <?php endforeach; ?>
                        <input type="hidden" name="limit" value="<?php echo $perPage; ?>">
                        <input type="hidden" name="offset" value="<?php echo ($page - 1) * $perPage; ?>">
                        <div class="form-check me-2">
                            <input class="form-check-input" type="checkbox" value="1" name="mark_exported" id="mark_exported">
                            <label class="form-check-label" for="mark_exported">پس از دانلود به عنوان ارسال‌شده علامت بزن</label>
                        </div>
                        <div class="form-check me-2">
                            <input class="form-check-input" type="checkbox" value="1" name="export_current_page" id="export_current_page">
                            <label class="form-check-label" for="export_current_page">فقط فاکتورهای همین صفحه</label>
                        </div>
                        <button type="submit" class="btn btn-success">
                            <i class="fa-solid fa-file-excel"></i> خروجی اکسل
                        </button>
                    </form>

                    <button id="send-email-btn" class="btn btn-warning">
                        <i class="fa-solid fa-envelope"></i> ارسال ایمیل الان
                    </button>
                    <div class="btn-group" role="group">
                        <button type="button" class="btn btn-outline-success" data-bulk-seen="1">
                            <i class="fa-solid fa-eye"></i> علامت‌گذاری همه به عنوان دیده‌شده
                        </button>
                        <button type="button" class="btn btn-outline-secondary" data-bulk-seen="0">
                            <i class="fa-solid fa-eye-slash"></i> لغو دیده‌شدن
                        </button>
                    </div>
                </div>
            </div>

            <div class="table-card mt-3">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>شماره فاکتور</th>
                                <th>مبدا</th>
                                <th>نام مشتری</th>
                                <th>تلفن</th>
                                <th>باطری جدید</th>
                                <th>باطری فرسوده</th>
                                <th>نقد</th>
                                <th>کارت به کارت</th>
                                <th>کارتخوان</th>
                                <th>چک صیادی</th>
                                <th>نسیه</th>
                                <th>تاریخ</th>
                                <th>وضعیت</th>
                                <th>ارسال به حسابداری</th>
                                <th>عملیات</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($invoices)): ?>
                            <tr>
                                <td colspan="14" class="text-center text-muted">رکوردی یافت نشد.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($invoices as $invoice): ?>
                                <tr>
                                    <td><?php echo (int)($invoice['id'] ?? 0); ?></td>
                                    <td><?php echo htmlspecialchars($invoice['invoice_number'] ?? ''); ?></td>
                                    <td>
                                        <span class="badge <?php echo ($invoice['source'] ?? 'H') === 'P' ? 'bg-primary' : 'bg-secondary'; ?>">
                                            <?php echo ($invoice['source'] ?? 'H') === 'P' ? 'پ' : 'ح'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($invoice['customer_name'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($invoice['phone'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($invoice['battery_new_amps'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($invoice['battery_old_amps'] ?? ''); ?></td>
                                    <td><?php echo number_format((int)($invoice['payment_cash'] ?? 0)); ?></td>
                                    <td><?php echo number_format((int)($invoice['payment_card_to_card'] ?? 0)); ?></td>
                                    <td><?php echo number_format((int)($invoice['payment_pos'] ?? 0)); ?></td>
                                    <td><?php echo htmlspecialchars($invoice['payment_cheque_sayadi'] ?? ''); ?></td>
                                    <td><?php echo nl2br(htmlspecialchars($invoice['payment_credit_note'] ?? '')); ?></td>
                                    <td><?php echo accountingFormatJalali($invoice['date_gregorian'] ?? null); ?></td>
                                    <td>
                                        <span class="badge-status <?php echo $invoice['status']; ?>">
                                            <?php echo $statusOptions[$invoice['status']] ?? $invoice['status']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($invoice['exported_at'])): ?>
                                            <span class="badge bg-success">ارسال شده</span>
                                            <div class="small text-muted"><?php echo $invoice['exported_at']; ?></div>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">در صف</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <button
                                            class="btn btn-sm <?php echo $invoice['accountant_seen'] ? 'btn-outline-secondary' : 'btn-outline-primary'; ?>"
                                            data-toggle-seen
                                            data-id="<?php echo $invoice['id']; ?>"
                                            data-current="<?php echo $invoice['accountant_seen']; ?>"
                                        >
                                            <?php echo $invoice['accountant_seen'] ? 'لغو تأیید' : 'تأیید شد'; ?>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($totalPages > 1): ?>
                    <?php
                        $paginationRange = 2;
                        $startPage = max(1, $page - $paginationRange);
                        $endPage = min($totalPages, $page + $paginationRange);
                        $queryBase = $_GET;
                    ?>
                    <div class="pagination-bar">
                        <ul class="pagination">
                            <?php
                                $prevParams = array_merge($queryBase, ['page' => max(1, $page - 1)]);
                                $nextParams = array_merge($queryBase, ['page' => min($totalPages, $page + 1)]);
                            ?>
                            <li>
                                <a class="<?php echo $page <= 1 ? 'disabled' : ''; ?>" href="<?php echo 'accounting.php?' . http_build_query($prevParams); ?>">قبلی</a>
                            </li>
                            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                                <?php $pageParams = array_merge($queryBase, ['page' => $i]); ?>
                                <li>
                                    <?php if ($i === $page): ?>
                                        <span class="active"><?php echo $i; ?></span>
                                    <?php else: ?>
                                        <a href="<?php echo 'accounting.php?' . http_build_query($pageParams); ?>"><?php echo $i; ?></a>
                                    <?php endif; ?>
                                </li>
                            <?php endfor; ?>
                            <li>
                                <a class="<?php echo $page >= $totalPages ? 'disabled' : ''; ?>" href="<?php echo 'accounting.php?' . http_build_query($nextParams); ?>">بعدی</a>
                            </li>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
            <section class="history-wrapper">
                <div class="table-card">
                    <h4 class="mb-3"><i class="fa-solid fa-clipboard-list"></i> تاریخچه ارسال‌ها</h4>
                    <?php if (empty($jobLogs)): ?>
                        <p class="text-muted">لاگی برای نمایش وجود ندارد.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>نوع کار</th>
                                        <th>زمان اجرا</th>
                                        <th>وضعیت</th>
                                        <th>توضیحات</th>
                                        <th>دانلود</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($jobLogs as $log): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($log['job_type']); ?></td>
                                            <td><?php echo htmlspecialchars($log['run_at']); ?></td>
                                            <td>
                                                <span class="badge <?php echo $log['status'] === 'success' ? 'bg-success' : ($log['status'] === 'failed' ? 'bg-danger' : 'bg-secondary'); ?>">
                                                    <?php echo htmlspecialchars($log['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo nl2br(htmlspecialchars($log['message'] ?? '')); ?></td>
                                            <td>
                                                <?php if (!empty($log['file_path']) && file_exists($log['file_path'])): ?>
                                                    <a href="<?php echo htmlspecialchars(str_replace(ROOT_PATH, '', $log['file_path'])); ?>" class="btn btn-sm btn-outline-primary" download>
                                                        <i class="fa-solid fa-download"></i> دانلود
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </main>
    </div>

    <script>
        document.querySelectorAll('[data-toggle-seen]').forEach((button) => {
            button.addEventListener('click', () => {
                const invoiceId = button.getAttribute('data-id');
                const current = parseInt(button.getAttribute('data-current'), 10);
                const nextValue = current === 1 ? 0 : 1;
                const formData = new FormData();
                formData.append('csrf_token', '<?php echo $csrfToken; ?>');
                formData.append('invoice_id', invoiceId);
                formData.append('seen', nextValue);

                fetch('ajax/accounting_toggle_seen.php', {
                    method: 'POST',
                    body: formData
                }).then(response => response.json()).then((data) => {
                    if (data.success) {
                        button.setAttribute('data-current', nextValue);
                        button.classList.toggle('btn-outline-primary', nextValue === 0);
                        button.classList.toggle('btn-outline-secondary', nextValue === 1);
                        button.textContent = nextValue === 1 ? 'لغو تأیید' : 'تأیید شد';
                    } else {
                        alert(data.message || 'خطا در بروزرسانی وضعیت');
                    }
                }).catch(() => alert('خطا در ارتباط با سرور'));
            });
        });

        document.getElementById('send-email-btn').addEventListener('click', () => {
            const form = document.getElementById('accounting-filter-form');
            const formData = new FormData(form);
            formData.append('csrf_token', '<?php echo $csrfToken; ?>');

            fetch('ajax/accounting_send_email.php', {
                method: 'POST',
                body: formData
            }).then(response => response.json()).then((data) => {
                alert(data.message || (data.success ? 'ایمیل ارسال شد' : 'ارسال ایمیل ناموفق بود'));
            }).catch(() => alert('خطا در ارسال ایمیل'));
        });

        document.querySelectorAll('[data-bulk-seen]').forEach(button => {
            button.addEventListener('click', () => {
                const desired = button.getAttribute('data-bulk-seen');
                const form = document.getElementById('accounting-filter-form');
                const formData = new FormData(form);
                formData.append('csrf_token', '<?php echo $csrfToken; ?>');
                formData.append('seen', desired);
                fetch('ajax/accounting_mark_seen_bulk.php', {
                    method: 'POST',
                    body: formData
                }).then(response => response.json()).then((data) => {
                    alert(data.message || (data.success ? 'وضعیت با موفقیت بروزرسانی شد.' : 'خطا در بروزرسانی وضعیت'));
                    if (data.success) {
                        window.location.reload();
                    }
                }).catch(() => alert('خطا در بروزرسانی وضعیت'));
            });
        });
    </script>
</body>
</html>


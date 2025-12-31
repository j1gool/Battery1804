<?php

use Morilog\Jalali\Jalalian;

require_once __DIR__ . '/CustomerItemService.php';

class AccountingInvoiceService
{
    private $db;
    private $itemService;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->itemService = new CustomerItemService();
    }

    public function syncFromCustomer(int $customerId, ?string $sourceOverride = null): void
    {
        try {
            $this->db->query("SELECT * FROM customers WHERE id = :id", ['id' => $customerId]);
            $customer = $this->db->getOne();
            if (!$customer) {
                Utils::logSystem("AccountingInvoiceService: Customer not found with ID: {$customerId}", 'error');
                return;
            }

            $itemsByCustomer = $this->itemService->getItemsByCustomerIds([$customerId]);
            $usedByCustomer = $this->itemService->getUsedBatteriesByCustomerIds([$customerId]);

            $items = $itemsByCustomer[$customerId] ?? [];
            $usedBatteries = $usedByCustomer[$customerId] ?? [];

            $usedSummary = $this->buildUsedBatteriesSummary($customer, $usedBatteries);
            $lineEntry = $this->buildInvoiceLineEntry($customer, $items, $usedSummary);
            $meta = $this->getExistingInvoiceMeta($customerId);

            $this->db->query("DELETE FROM invoices WHERE customer_id = :id", ['id' => $customerId]);

            $data = $this->mapCustomerToInvoice($customer, $sourceOverride, $usedSummary, $lineEntry, $meta);
            $columns = implode(', ', array_keys($data));
            $placeholders = ':' . implode(', :', array_keys($data));
            
            // لاگ داده‌ها برای دیباگ
            Utils::logSystem("AccountingInvoiceService: Attempting to insert invoice for customer ID {$customerId}", 'info');
            Utils::logSystem("AccountingInvoiceService: Columns: {$columns}", 'info');
            Utils::logSystem("AccountingInvoiceService: Data sample - invoice_number: " . ($data['invoice_number'] ?? 'NULL') . ", customer_name: " . ($data['customer_name'] ?? 'NULL'), 'info');
            
            $this->db->query("INSERT INTO invoices ({$columns}) VALUES ({$placeholders})", $data);
            
            $insertedId = $this->db->lastInsertId();
            Utils::logSystem("AccountingInvoiceService: Successfully synced customer ID {$customerId} to invoices table (Invoice ID: {$insertedId})", 'info');
        } catch (Throwable $e) {
            Utils::logSystem("AccountingInvoiceService: Error syncing customer ID {$customerId}: " . $e->getMessage(), 'error');
            Utils::logSystem("AccountingInvoiceService: Stack trace: " . $e->getTraceAsString(), 'error');
            throw $e; // Re-throw to let caller handle it
        }
    }

    public function fetchInvoices(array $filters = []): array
    {
        $limit = isset($filters['limit']) ? max(0, (int)$filters['limit']) : 0;
        $offset = isset($filters['offset']) ? max(0, (int)$filters['offset']) : 0;
        unset($filters['limit'], $filters['offset']);

        $filter = $this->buildFilterSql($filters);
        $sql = "SELECT * FROM invoices WHERE 1=1 {$filter['sql']} ORDER BY date_gregorian DESC, id DESC";

        if ($limit > 0) {
            $sql .= " LIMIT " . $limit;
            if ($offset > 0) {
                $sql .= " OFFSET " . $offset;
            }
        }

        $this->db->query($sql, $filter['params']);
        $invoices = $this->db->getAll() ?: [];
        
        // اضافه کردن اطلاعات چک‌ها و قیمت‌ها از جدول customers
        foreach ($invoices as &$invoice) {
            $customerId = (int)($invoice['customer_id'] ?? 0);
            if ($customerId > 0) {
                $this->db->query("SELECT * FROM customers WHERE id = :id", ['id' => $customerId]);
                $customer = $this->db->getOne();
                if ($customer) {
                    // اضافه کردن قیمت کل و قیمت پرداختی از پیک
                    if (isset($customer['final_total_amount'])) {
                        $invoice['final_total_amount'] = (int)$customer['final_total_amount'];
                    }
                    if (isset($customer['total_paid_amount'])) {
                        $invoice['total_paid_amount'] = (int)$customer['total_paid_amount'];
                    }
                    
                    // محاسبه items_total از customer_items
                    $this->db->query("SELECT SUM(price * quantity) as items_total FROM customer_items WHERE customer_id = :id", ['id' => $customerId]);
                    $itemsResult = $this->db->getOne();
                    $itemsTotal = (int)($itemsResult['items_total'] ?? 0);
                    
                    // اگر items_total صفر است، از total_amount استفاده کن (برای فاکتورهای قدیمی)
                    if ($itemsTotal == 0) {
                        // برای فاکتورهای قدیمی: total_amount + discount_amount + battery_old_price
                        $totalAmount = (int)($customer['total_amount'] ?? 0);
                        $discountAmount = (int)($customer['discount_amount'] ?? 0);
                        $batteryOldPrice = (int)($invoice['battery_old_price'] ?? 0);
                        $itemsTotal = $totalAmount + $discountAmount + $batteryOldPrice;
                    }
                    $invoice['items_total'] = $itemsTotal;
                    
                    // محاسبه used_total از customer_used_batteries
                    $this->db->query("SELECT SUM(price) as used_total FROM customer_used_batteries WHERE customer_id = :id", ['id' => $customerId]);
                    $usedResult = $this->db->getOne();
                    $usedTotal = (int)($usedResult['used_total'] ?? 0);
                    
                    // اگر used_total صفر است، از battery_old_price استفاده کن (برای فاکتورهای قدیمی)
                    if ($usedTotal == 0) {
                        $usedTotal = (int)($invoice['battery_old_price'] ?? 0);
                    }
                    $invoice['used_total'] = $usedTotal;
                    
                    $source = $invoice['source'] ?? 'H';
                    $cheques = [];
                    for ($i = 1; $i <= 5; $i++) {
                        $amount = (int)($customer["check_{$i}_amount"] ?? 0);
                        if ($amount > 0) {
                            // برای پیک: از serial_number استفاده می‌کنیم
                            // برای باشگاه: از sayadi_id استفاده می‌کنیم (کوتاه‌تر است)
                            if ($source === 'P') {
                                $serial = trim($customer["check_{$i}_serial_number"] ?? '');
                            } else {
                                $serial = trim($customer["check_{$i}_sayadi_id"] ?? '');
                                // اگر sayadi_id خالی بود، از serial_number استفاده می‌کنیم
                                if (empty($serial)) {
                                    $serial = trim($customer["check_{$i}_serial_number"] ?? '');
                                }
                            }
                            
                            if (!empty($serial)) {
                                $cheques[] = [
                                    'amount' => $amount,
                                    'serial' => $serial
                                ];
                            }
                        }
                    }
                    $invoice['cheques_data'] = $cheques;
                    
                    // اضافه کردن اطلاعات قیمت کل و قیمت پرداختی
                    $invoice['total_amount'] = (int)($customer['total_amount'] ?? 0);
                    $invoice['discount_amount'] = (int)($customer['discount_amount'] ?? 0);
                    $invoice['payment_check'] = (int)($customer['payment_check'] ?? 0);
                    $invoice['payment_credit'] = (int)($customer['payment_credit'] ?? 0);
                    $invoice['payment_card'] = (int)($customer['payment_card'] ?? 0);
                }
            }
        }
        unset($invoice);
        
        return $invoices;
    }

    public function countInvoices(array $filters = []): int
    {
        unset($filters['limit'], $filters['offset']);
        $filter = $this->buildFilterSql($filters);
        $sql = "SELECT COUNT(*) as total FROM invoices WHERE 1=1 {$filter['sql']}";
        $this->db->query($sql, $filter['params']);
        $row = $this->db->getOne();
        return (int)($row['total'] ?? 0);
    }

    public function markExported(array $invoiceIds): void
    {
        $ids = array_filter(array_map('intval', $invoiceIds));
        if (empty($ids)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "UPDATE invoices SET exported_at = NOW(), accountant_seen = 1 WHERE id IN ({$placeholders})";
        $this->db->query($sql, $ids);
    }

    public function setAccountantSeen(int $invoiceId, bool $seen): void
    {
        $this->db->query(
            "UPDATE invoices SET accountant_seen = :seen WHERE id = :id",
            [
                'seen' => $seen ? 1 : 0,
                'id' => $invoiceId,
            ]
        );
    }

    public function logJob(string $type, string $status, ?string $message = null, ?string $filePath = null): void
    {
        $this->db->query(
            "INSERT INTO job_logs (job_type, run_at, status, message, file_path) VALUES (:type, :run_at, :status, :message, :file_path)",
            [
                'type' => $type,
                'run_at' => date('Y-m-d H:i:s'),
                'status' => $status,
                'message' => $message,
                'file_path' => $filePath,
            ]
        );
    }

    public function summarize(array $invoices): array
    {
        $totalPaid = 0; // مجموع پرداختی (نقد + کارت)
        $totalItems = 0; // مجموع مبلغ کل (بدون تخفیف)
        $totalDiscount = 0; // مجموع تخفیف
        $totalUsed = 0; // مجموع قیمت باطری فرسوده
        
        foreach ($invoices as $invoice) {
            $totalPaid += (int)($invoice['payment_cash'] ?? 0);
            $totalPaid += (int)($invoice['payment_card'] ?? 0);
            
            $totalItems += (int)($invoice['items_total'] ?? 0);
            $totalDiscount += (int)($invoice['discount_amount'] ?? 0);
            $totalUsed += (int)($invoice['used_total'] ?? 0);
        }

        return [
            'count' => count($invoices),
            'total_amount' => $totalPaid, // برای سازگاری با کد قدیمی
            'total_paid' => $totalPaid,
            'total_items' => $totalItems,
            'total_discount' => $totalDiscount,
            'total_used' => $totalUsed,
        ];
    }

    public function countByDateRange(?string $from = null, ?string $to = null): int
    {
        $sql = "SELECT COUNT(*) as total FROM invoices WHERE 1=1";
        $params = [];

        if (!empty($from)) {
            $sql .= " AND date_gregorian >= :from";
            $params['from'] = $this->normalizeDate($from);
        }

        if (!empty($to)) {
            $sql .= " AND date_gregorian <= :to";
            $params['to'] = $this->normalizeDate($to);
        }

        $this->db->query($sql, $params);
        $row = $this->db->getOne();
        return (int)($row['total'] ?? 0);
    }

    public function sumPaymentsByDateRange(?string $from = null, ?string $to = null): array
    {
        $sql = "SELECT 
                    COALESCE(SUM(payment_cash), 0) AS sum_cash,
                    COALESCE(SUM(payment_card_to_card), 0) AS sum_card_to_card,
                    COALESCE(SUM(payment_pos), 0) AS sum_pos
                FROM invoices WHERE 1=1";
        $params = [];

        if (!empty($from)) {
            $sql .= " AND date_gregorian >= :from";
            $params['from'] = $this->normalizeDate($from);
        }

        if (!empty($to)) {
            $sql .= " AND date_gregorian <= :to";
            $params['to'] = $this->normalizeDate($to);
        }

        $this->db->query($sql, $params);
        $row = $this->db->getOne() ?: [];
        return [
            'cash' => (int)($row['sum_cash'] ?? 0),
            'card_to_card' => (int)($row['sum_card_to_card'] ?? 0),
            'pos' => (int)($row['sum_pos'] ?? 0),
        ];
    }

    public function bulkSetAccountantSeen(array $filters, bool $seen): int
    {
        $filter = $this->buildFilterSql($filters);
        $sql = "UPDATE invoices SET accountant_seen = :seen WHERE 1=1 {$filter['sql']}";
        $params = array_merge($filter['params'], ['seen' => $seen ? 1 : 0]);
        $this->db->query($sql, $params);
        return $this->db->rowCount();
    }

    public function getRecentJobs(int $limit = 10): array
    {
        $limit = max(1, $limit);
        $sql = "SELECT job_type, run_at, status, message, file_path 
                FROM job_logs 
                ORDER BY run_at DESC 
                LIMIT {$limit}";
        $this->db->query($sql);
        return $this->db->getAll() ?: [];
    }

    private function mapCustomerToInvoice(
        array $customer,
        ?string $sourceOverride,
        array $usedSummary,
        array $lineEntry,
        array $meta
    ): array
    {
        $gregorianDate = $this->normalizeDate($customer['purchase_date'] ?? date('Y-m-d'));
        $status = ((int)($customer['payment_credit'] ?? 0) > 0) ? 'pending' : 'paid';
        
        // تشخیص منبع (پیک یا باشگاه)
        $source = $sourceOverride ? strtoupper(substr($sourceOverride, 0, 1)) : $this->detectSource($customer);
        
        // جمع‌آوری همه شماره‌های چک صیادی (فقط چک‌هایی که sayadi_id دارند)
        // برای نمایش در ستون قدیمی (سازگاری)
        $sayadiCheques = [];
        for ($i = 1; $i <= 5; $i++) {
            $sayadiId = trim($customer["check_{$i}_sayadi_id"] ?? '');
            if (!empty($sayadiId)) {
                $sayadiCheques[] = $sayadiId;
            }
        }
        $cheque = !empty($sayadiCheques) ? implode(' - ', $sayadiCheques) : null;

        return [
            'customer_id' => (int)$customer['id'],
            'item_index' => 1,
            'invoice_number' => $customer['invoice_number'] ?: null,
            'customer_name' => $customer['name'] ?? 'بدون نام',
            'phone' => $customer['phone'] ?? '',
            'battery_new_amps' => $this->truncateString($lineEntry['products_label'] ?? 'محصول', 50),
            'battery_old_amps' => $this->truncateString($lineEntry['used_label'], 50),
            'battery_old_price' => (int)($lineEntry['used_price'] ?? $usedSummary['total_price'] ?? 0),
            'date_gregorian' => $gregorianDate,
            'payment_cash' => (int)($customer['payment_cash'] ?? 0),
            'payment_card_to_card' => 0,
            'payment_pos' => (int)($customer['payment_card'] ?? 0),
            'payment_cheque_sayadi' => $this->truncateString($cheque, 255),
            'payment_credit_note' => $customer['credit_notes'] ?? $customer['notes'] ?? null,
            'status' => $status,
            'source' => $source,
            'accountant_seen' => (int)($meta['accountant_seen'] ?? 0),
            'exported_at' => $meta['exported_at'] ?? null,
            // توجه: final_total_amount و total_paid_amount در جدول invoices وجود ندارند
            // این مقادیر در fetchInvoices از جدول customers خوانده می‌شوند
        ];
    }

    private function getExistingInvoiceMeta(int $customerId): array
    {
        $this->db->query(
            "SELECT accountant_seen, exported_at FROM invoices WHERE customer_id = :id LIMIT 1",
            ['id' => $customerId]
        );
        return $this->db->getOne() ?: [];
    }

    private function buildInvoiceLineEntry(array $customer, array $items, array $usedSummary): array
    {
        if (empty($items)) {
            $items = [[
                'item_name' => $customer['new_battery_type'] ?? 'نامشخص',
                'ampere' => $customer['new_battery_ampere'] ?? null,
                'quantity' => max(1, (int)($customer['new_battery_quantity'] ?? 1)),
                'price' => (int)($customer['total_amount'] ?? 0),
                'serial_number' => $customer['battery_serial'] ?? $customer['battery_serial_number'] ?? null,
                'warranty_date' => $customer['warranty_date'] ?? null,
            ]];
        }

        $productsLabel = $this->buildProductsLabel($items);
        $usedLabel = $this->buildUsedLabel($usedSummary, $customer);

        return [
            'products_label' => $productsLabel,
            'used_label' => $usedLabel,
            'used_price' => (int)($usedSummary['total_price'] ?? 0),
        ];
    }

    private function buildProductsLabel(array $items): string
    {
        $parts = [];
        foreach ($items as $item) {
            $ampere = trim((string)($item['ampere'] ?? ''));
            $ampere = $ampere !== '' ? $this->normalizeDigits($ampere) : '';
            $name = trim((string)($item['item_name'] ?? ''));
            if ($ampere === '' && $name === '') {
                continue;
            }
            $segments = [];
            // برای صرفه‌جویی در فضا، فقط نام کوتاه یا آمپر را نمایش می‌دهیم
            if ($ampere !== '') {
                $segments[] = $ampere;
            }
            if ($name !== '' && mb_strlen($name) <= 20) {
                $segments[] = $name;
            }
            $parts[] = implode(' ', $segments);
            
            // محدود کردن به 3 محصول اول برای جلوگیری از رشته خیلی طولانی
            if (count($parts) >= 3) {
                break;
            }
        }

        if (empty($parts)) {
            return 'محصول';
        }

        $result = implode(' + ', $parts);
        // اگر هنوز خیلی طولانی است، فقط آمپرها را نمایش بده
        if (mb_strlen($result) > 45 && count($items) > 1) {
            $ampParts = [];
            foreach ($items as $item) {
                $ampere = trim((string)($item['ampere'] ?? ''));
                if ($ampere !== '') {
                    $ampParts[] = $this->normalizeDigits($ampere);
                }
                if (count($ampParts) >= 3) {
                    break;
                }
            }
            if (!empty($ampParts)) {
                $result = implode('+', $ampParts) . ' آمپر';
            }
        }

        return $result;
    }

    private function buildUsedLabel(array $usedSummary, array $customer): string
    {
        if (!empty($usedSummary['label'])) {
            return $usedSummary['label'];
        }

        $amp = trim((string)($customer['used_battery_ampere'] ?? ''));
        $amp = $amp !== '' ? $this->normalizeDigits($amp) : '';
        if ($amp !== '') {
            return $amp;
        }

        return '-';
    }

    private function detectSource(array $customer): string
    {
        $notes = mb_strtolower($customer['notes'] ?? '');
        if ($notes !== '' && (mb_strpos($notes, 'سفارش از سیستم پیک') !== false || mb_strpos($notes, 'پیک') !== false)) {
            return 'P';
        }
        return 'H';
    }

    private function buildFilterSql(array $filters): array
    {
        $sql = '';
        $params = [];

        $onlyNew = !empty($filters['only_new']);
        $includeExported = !empty($filters['include_exported']);

        // منطق فیلتر:
        // - به صورت پیش‌فرض: فقط exported_at IS NULL (ارسال‌نشده‌ها)
        // - اگر include_exported فعال باشد: همه فاکتورها (بدون فیلتر)
        // - اگر only_new فعال باشد: فقط exported_at IS NULL (همان پیش‌فرض)
        if (!$includeExported) {
            // به صورت پیش‌فرض فقط ارسال‌نشده‌ها را نمایش بده
            $sql .= " AND exported_at IS NULL";
        }
        // اگر include_exported فعال باشد، همه فاکتورها را نمایش بده (بدون فیلتر)

        if (!empty($filters['status']) && in_array($filters['status'], ['paid', 'pending', 'cancelled'], true)) {
            $sql .= " AND status = :status";
            $params['status'] = $filters['status'];
        }

        if (isset($filters['accountant_seen']) && $filters['accountant_seen'] !== '') {
            $sql .= " AND accountant_seen = :seen";
            $params['seen'] = (int)$filters['accountant_seen'];
        }

        if (!empty($filters['payment_method'])) {
            $method = $filters['payment_method'];
            $paymentColumns = [
                'cash' => 'payment_cash',
                'card_to_card' => 'payment_card_to_card',
                'pos' => 'payment_pos',
                'cheque' => 'payment_cheque_sayadi',
                'credit' => 'payment_credit_note',
            ];
            if (isset($paymentColumns[$method])) {
                $column = $paymentColumns[$method];
                if ($column === 'payment_cheque_sayadi' || $column === 'payment_credit_note') {
                    $sql .= " AND {$column} IS NOT NULL AND {$column} <> ''";
                } else {
                    $sql .= " AND {$column} > 0";
                }
            }
        }

        if (!empty($filters['date_from'])) {
            $sql .= " AND date_gregorian >= :date_from";
            $params['date_from'] = $this->normalizeDate($filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $sql .= " AND date_gregorian <= :date_to";
            $params['date_to'] = $this->normalizeDate($filters['date_to']);
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (customer_name LIKE :search OR phone LIKE :search)";
            $params['search'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['source']) && in_array(strtoupper($filters['source']), ['H', 'P'], true)) {
            $sql .= " AND source = :source";
            $params['source'] = strtoupper($filters['source']);
        }

        return ['sql' => $sql, 'params' => $params];
    }

    private function buildUsedBatteriesSummary(array $customer, array $usedBatteries): array
    {
        if (empty($usedBatteries)) {
            $amp = $customer['used_battery_ampere'] ?? null;
            return [
                'label' => $amp ? (string)$amp : null,
                'total_price' => 0,
            ];
        }

        $parts = [];
        $total = 0;
        foreach ($usedBatteries as $battery) {
            $amp = $battery['ampere'] ?? null;
            $price = (int)($battery['price'] ?? 0);
            $total += $price;

            if ($amp) {
                $parts[] = $this->normalizeDigits($amp) . ' آمپر';
            }
        }

        return [
            'label' => implode(' ؛ ', $parts),
            'total_price' => $total,
        ];
    }

    private function normalizeDate(?string $value): string
    {
        if (empty($value)) {
            return date('Y-m-d');
        }

        $value = trim($value);

        if ($value === '0000-00-00' || $value === '0000/00/00') {
            return date('Y-m-d');
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value;
        }

        if (preg_match('/^\d{4}\/\d{2}\/\d{2}$/', $value)) {
            try {
                // بررسی اینکه آیا سال شمسی است (1300-1500) یا میلادی
                [$year, $month, $day] = explode('/', $value);
                $yearInt = (int)$year;
                
                if ($yearInt >= 1300 && $yearInt <= 1500) {
                    // تاریخ شمسی - تبدیل به میلادی
                    $jalali = Jalalian::fromFormat('Y/m/d', $value);
                    return $jalali->toCarbon()->format('Y-m-d');
                } else {
                    // تاریخ میلادی - فقط فرمت را تغییر می‌دهیم
                    return sprintf('%04d-%02d-%02d', $yearInt, (int)$month, (int)$day);
                }
            } catch (Throwable $e) {
                Utils::logSystem("Error normalizing date '{$value}': " . $e->getMessage(), 'warning');
            }
        }

        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $value)) {
            [$day, $month, $year] = explode('/', $value);
            if ((int)$year > 1500) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        $timestamp = strtotime($value);
        if ($timestamp !== false) {
            return date('Y-m-d', $timestamp);
        }

        return date('Y-m-d');
    }

    private function truncateString(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $maxLength);
        }

        return substr($value, 0, $maxLength);
    }
    private function normalizeDigits(string $value): string
    {
        $map = [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'
        ];
        return strtr($value, $map);
    }
}


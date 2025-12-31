<?php
require_once 'config.php';
require_once 'api.php';

$db = Database::getInstance();
$alert = '';

// همگام‌سازی داده‌ها از API با دیتابیس
$ordersResponse = callApi('/api/orders', ['days' => 30]);
if ($ordersResponse['success']) {
    $orders = $ordersResponse['data']['orders'];

    foreach ($orders as $order) {
        $customerData = $order['customer'];
        $mobile = $customerData['mobile'];

        $db->query("SELECT id FROM customers WHERE phone = :phone", ['phone' => $mobile]);
        $localCustomer = $db->getOne();
        $customerId = $localCustomer ? $localCustomer['id'] : null;

        if (!$localCustomer) {
            $birthDate = !empty($customerData['birthday']) ? date('Y-m-d', strtotime($customerData['birthday'])) : null;
            $db->query("
                INSERT INTO customers (name, phone, email, address, city, province, postal_code, national_id, birthday, nickname, api_customer_id)
                VALUES (:name, :phone, :email, :address, :city, :province, :postal_code, :national_id, :birthday, :nickname, :api_id)
            ", [
                'name' => $customerData['nickname'],
                'phone' => $mobile,
                'email' => $customerData['email'],
                'address' => $order['address']['delivery_address'] ?? null,
                'city' => $customerData['city'] ?? null,
                'province' => $customerData['province'] ?? null,
                'postal_code' => $customerData['postal_code'] ?? null,
                'national_id' => $customerData['national_id'] ?? null,
                'birthday' => $birthDate,
                'nickname' => $customerData['nickname'],
                'api_id' => $customerData['id']
            ]);
            $customerId = $db->lastInsertId();
        }

        $db->query("
            INSERT INTO orders (id, api_merchant_id, customer_id, total_price, status, status_label, created_at, created_at_fa)
            VALUES (:id, :merchant_id, :customer_id, :total_price, :status, :status_label, :created_at, :created_at_fa)
            ON DUPLICATE KEY UPDATE
                api_merchant_id = :merchant_id,
                customer_id = :customer_id,
                total_price = :total_price,
                status = :status,
                status_label = :status_label,
                created_at = :created_at,
                created_at_fa = :created_at_fa
        ", [
            'id' => $order['id'],
            'merchant_id' => $order['merchant_id'],
            'customer_id' => $customerId,
            'total_price' => $order['order_details']['total_price'],
            'status' => $order['order_details']['status'],
            'status_label' => $order['order_details']['status_label'],
            'created_at' => $order['dates']['created_at'],
            'created_at_fa' => $order['dates']['created_at_fa']
        ]);
    }

    file_put_contents('sync_log.txt', date('Y-m-d H:i:s') . " - همگام‌سازی با موفقیت انجام شد.\n", FILE_APPEND);
} else {
    file_put_contents('sync_log.txt', date('Y-m-d H:i:s') . " - خطا در همگام‌سازی: " . $ordersResponse['message'] . "\n", FILE_APPEND);
}
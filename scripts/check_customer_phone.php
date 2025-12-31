<?php
require __DIR__ . '/../config.php';

$phone = $argv[1] ?? '';
if ($phone === '') {
    fwrite(STDERR, "Usage: php scripts/check_customer_phone.php <phone>\n");
    exit(1);
}

$db = Database::getInstance();
$db->query("
    SELECT id, invoice_number, total_amount, discount_amount, settlement_adjustment,
           payment_cash, payment_card, payment_check, payment_credit
    FROM customers
    WHERE phone = :phone
    ORDER BY id DESC
    LIMIT 10
", ['phone' => $phone]);

foreach ($db->getAll() ?: [] as $row) {
    $final = max(0, ($row['total_amount'] ?? 0) - ($row['discount_amount'] ?? 0) + ($row['settlement_adjustment'] ?? 0));
    $paid = ($row['payment_cash'] ?? 0) + ($row['payment_card'] ?? 0) + ($row['payment_check'] ?? 0);
    $remaining = $final - $paid;
    echo sprintf(
        "#%d inv:%s total:%d discount:%d cash:%d card:%d check:%d credit:%d final:%d paid:%d remaining:%d\n",
        $row['id'],
        $row['invoice_number'],
        $row['total_amount'],
        $row['discount_amount'],
        $row['payment_cash'],
        $row['payment_card'],
        $row['payment_check'],
        $row['payment_credit'],
        $final,
        $paid,
        $remaining
    );
}


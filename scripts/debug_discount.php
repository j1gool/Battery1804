<?php
require __DIR__ . '/../config.php';

$db = Database::getInstance();
$threshold = 50;
$db->query("
    SELECT id, invoice_number, total_amount, discount_amount, settlement_adjustment,
           payment_cash, payment_card, payment_check, payment_credit
    FROM customers
    WHERE discount_amount > 0
    ORDER BY id DESC
    LIMIT {$threshold}
");

foreach ($db->getAll() ?: [] as $row) {
    $finalAmount = max(0, ($row['total_amount'] ?? 0) - ($row['discount_amount'] ?? 0) + ($row['settlement_adjustment'] ?? 0));
    $paid = ($row['payment_cash'] ?? 0) + ($row['payment_card'] ?? 0) + ($row['payment_check'] ?? 0);
    echo sprintf(
        "#%d inv:%s total:%d discount:%d cash:%d card:%d check:%d credit:%d calc_final:%d calc_paid:%d diff:%d\n",
        $row['id'],
        $row['invoice_number'],
        $row['total_amount'],
        $row['discount_amount'],
        $row['payment_cash'],
        $row['payment_card'],
        $row['payment_check'],
        $row['payment_credit'],
        $finalAmount,
        $paid,
        $finalAmount - $paid
    );
}


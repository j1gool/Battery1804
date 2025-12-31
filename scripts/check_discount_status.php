<?php
require __DIR__ . '/../config.php';

$db = Database::getInstance();
$condition = '';
if (PHP_SAPI === 'cli' && isset($argv[1]) && $argv[1] === '--with-credit') {
    $condition = 'AND payment_credit > 0';
}

$db->query("
    SELECT id, name, total_amount, discount_amount, payment_cash, payment_card, payment_check, payment_credit
    FROM customers
    WHERE discount_amount > 0 {$condition}
    ORDER BY id DESC
    LIMIT 20
");

foreach ($db->getAll() ?? [] as $row) {
    echo sprintf(
        "#%d %s | total=%s | discount=%s | cash=%s | card=%s | check=%s | credit=%s\n",
        $row['id'],
        $row['name'],
        $row['total_amount'],
        $row['discount_amount'],
        $row['payment_cash'],
        $row['payment_card'],
        $row['payment_check'],
        $row['payment_credit']
    );
}


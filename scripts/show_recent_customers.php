<?php
require __DIR__ . '/../config.php';

$limit = isset($argv[1]) ? (int)$argv[1] : 10;
if ($limit <= 0) {
    $limit = 10;
}

$db = Database::getInstance();
$db->query("
    SELECT id, name, total_amount, discount_amount, payment_cash, payment_card, payment_check, payment_credit, created_at
    FROM customers
    ORDER BY id DESC
    LIMIT {$limit}
");

foreach ($db->getAll() ?? [] as $row) {
    echo sprintf(
        "#%d %s | total=%s | discount=%s | cash=%s | card=%s | check=%s | credit=%s | created=%s\n",
        $row['id'],
        $row['name'],
        $row['total_amount'],
        $row['discount_amount'],
        $row['payment_cash'],
        $row['payment_card'],
        $row['payment_check'],
        $row['payment_credit'],
        $row['created_at']
    );
}


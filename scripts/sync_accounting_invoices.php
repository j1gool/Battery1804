<?php

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/services/AccountingInvoiceService.php';

$service = new AccountingInvoiceService();
$db = Database::getInstance();

$db->query("SELECT id FROM customers ORDER BY id ASC");
$customers = $db->getAll() ?: [];

$count = 0;
foreach ($customers as $customer) {
    $service->syncFromCustomer((int)$customer['id']);
    $count++;
}

echo "Synced {$count} customers into invoices table." . PHP_EOL;


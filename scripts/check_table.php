<?php

require __DIR__ . '/../config.php';

$name = $argv[1] ?? '';
if ($name === '') {
    echo "Usage: php scripts/check_table.php <table>\n";
    exit(1);
}

$db = Database::getInstance();
$db->query("SHOW TABLES LIKE '{$name}'");
$exists = (bool)$db->getOne();
echo $name . ': ' . ($exists ? 'exists' : 'missing') . PHP_EOL;


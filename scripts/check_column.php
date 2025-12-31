<?php

require __DIR__ . '/../config.php';

[$script, $table, $column] = $argv + [null, null, null];
if (!$table || !$column) {
    echo "Usage: php scripts/check_column.php <table> <column>\n";
    exit(1);
}

$db = Database::getInstance();
$db->query("SHOW COLUMNS FROM {$table} LIKE '{$column}'");
$exists = (bool)$db->getOne();
echo "{$table}.{$column}: " . ($exists ? 'exists' : 'missing') . PHP_EOL;


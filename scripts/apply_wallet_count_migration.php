<?php

require_once __DIR__ . '/../config.php';

try {
    $db = Database::getInstance();
    $sql = file(__DIR__ . '/../migrations/003_add_wallet_sale_counts.sql', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    $statements = [];
    $buffer = '';

    foreach ($sql as $line) {
        $trimmed = trim($line);
        if (stripos($trimmed, '--') === 0 || $trimmed === '') {
            continue;
        }

        $buffer .= ' ' . $line;
        if (substr(rtrim($line), -1) === ';') {
            $statements[] = trim($buffer);
            $buffer = '';
        }
    }

    foreach ($statements as $statement) {
        $cleanStatement = rtrim($statement, ';');
        if ($cleanStatement === '') {
            continue;
        }
        $db->query($cleanStatement);
        echo "Executed: {$cleanStatement}\n";
    }

    echo "Migration completed successfully.\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}


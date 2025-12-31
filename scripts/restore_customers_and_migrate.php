<?php
/**
 * Restore customers table from SQL dump and run migrations
 */
require_once dirname(__DIR__) . '/config.php';

$db = Database::getInstance();

echo "Starting restoration and migration process...\n\n";

// Step 1: Check if customers table exists
echo "Step 1: Checking if customers table exists...\n";
$db->query("SHOW TABLES LIKE 'customers'");
$exists = $db->getOne();

if ($exists) {
    echo "WARNING: customers table already exists!\n";
    echo "Do you want to DROP it and recreate? (This will delete all data!)\n";
    echo "If you want to proceed, please manually drop the table first.\n";
    exit(1);
}

// Step 2: Import customers.sql
echo "\nStep 2: Importing customers.sql...\n";
$sqlFile = dirname(__DIR__) . '/customers.sql';

if (!file_exists($sqlFile)) {
    die("ERROR: customers.sql file not found at: $sqlFile\n");
}

// Read SQL file
$sql = file_get_contents($sqlFile);

// Remove database name references
$sql = preg_replace('/USE\s+`?[^`;]+`?;/i', '', $sql);
$sql = preg_replace('/`automa10_db2`\.`customers`/i', '`customers`', $sql);

// Split by semicolons but preserve those inside strings
$statements = [];
$current = '';
$inString = false;
$stringChar = '';

for ($i = 0; $i < strlen($sql); $i++) {
    $char = $sql[$i];
    $current .= $char;
    
    if (!$inString && ($char === '"' || $char === "'" || $char === '`')) {
        $inString = true;
        $stringChar = $char;
    } elseif ($inString && $char === $stringChar && $sql[$i-1] !== '\\') {
        $inString = false;
    } elseif (!$inString && $char === ';') {
        $stmt = trim($current);
        if (!empty($stmt) && !preg_match('/^(--|SET|START|COMMIT)/i', $stmt)) {
            $statements[] = $stmt;
        }
        $current = '';
    }
}

// Execute statements
$successCount = 0;
$errorCount = 0;

foreach ($statements as $stmt) {
    if (empty(trim($stmt))) continue;
    
    try {
        $db->query($stmt);
        $successCount++;
    } catch (Exception $e) {
        $errorCount++;
        if (strpos($e->getMessage(), 'Duplicate entry') === false) {
            echo "ERROR executing statement: " . substr($stmt, 0, 100) . "...\n";
            echo "Error: " . $e->getMessage() . "\n";
        }
    }
}

echo "Imported $successCount statements successfully.\n";
if ($errorCount > 0) {
    echo "WARNING: $errorCount statements had errors (may be duplicates).\n";
}

// Step 3: Remove pishro_invoice_id column if it exists (from old migration)
echo "\nStep 3: Cleaning up old columns...\n";
try {
    $db->query("ALTER TABLE customers DROP COLUMN pishro_invoice_id");
    echo "Removed pishro_invoice_id column.\n";
} catch (Exception $e) {
    if (strpos($e->getMessage(), "doesn't exist") === false) {
        echo "Note: pishro_invoice_id column doesn't exist (already cleaned).\n";
    }
}

// Step 4: Run migration 007 (customer_items and customer_used_batteries)
echo "\nStep 4: Running migration 007 (customer_items tables)...\n";
$migration007 = file_get_contents(dirname(__DIR__) . '/migrations/007_create_customer_items.sql');
$migration007 = str_replace('ON DUPLICATE KEY UPDATE', '-- ON DUPLICATE KEY UPDATE', $migration007); // Disable duplicate key updates for initial import

try {
    // Split and execute
    $statements = explode(';', $migration007);
    foreach ($statements as $stmt) {
        $stmt = trim($stmt);
        if (empty($stmt) || preg_match('/^(--|START|COMMIT)/i', $stmt)) continue;
        
        try {
            $db->query($stmt);
        } catch (Exception $e) {
            if (strpos($e->getMessage(), 'already exists') === false) {
                echo "WARNING: " . $e->getMessage() . "\n";
            }
        }
    }
    echo "Migration 007 completed.\n";
} catch (Exception $e) {
    echo "ERROR in migration 007: " . $e->getMessage() . "\n";
}

// Step 5: Run migration 008 (warranty_date and rate_per_amp)
echo "\nStep 5: Running migration 008 (warranty_date update)...\n";
$migration008 = file_get_contents(dirname(__DIR__) . '/migrations/008_update_warranty_to_date.sql');

try {
    $statements = explode(';', $migration008);
    foreach ($statements as $stmt) {
        $stmt = trim($stmt);
        if (empty($stmt) || preg_match('/^(--|START|COMMIT)/i', $stmt)) continue;
        
        try {
            $db->query($stmt);
        } catch (Exception $e) {
            if (strpos($e->getMessage(), 'doesn\'t exist') !== false || 
                strpos($e->getMessage(), 'Duplicate column') !== false) {
                echo "Note: " . $e->getMessage() . "\n";
            } else {
                echo "WARNING: " . $e->getMessage() . "\n";
            }
        }
    }
    echo "Migration 008 completed.\n";
} catch (Exception $e) {
    echo "ERROR in migration 008: " . $e->getMessage() . "\n";
}

// Step 6: Sync accounting invoices
echo "\nStep 6: Syncing accounting invoices...\n";
require_once dirname(__DIR__) . '/services/AccountingInvoiceService.php';
require_once dirname(__DIR__) . '/services/CustomerItemService.php';

$accountingService = new AccountingInvoiceService();
$itemService = new CustomerItemService();

$db->query("SELECT id FROM customers ORDER BY id ASC");
$customers = $db->getAll() ?: [];

$synced = 0;
$errors = 0;

foreach ($customers as $customer) {
    try {
        // Sync items from old structure
        $customerId = (int)$customer['id'];
        
        // Get customer full data
        $db->query("SELECT * FROM customers WHERE id = :id", ['id' => $customerId]);
        $customerData = $db->getOne();
        
        if ($customerData) {
            // Create items from old structure if not exists
            $db->query("SELECT COUNT(*) as cnt FROM customer_items WHERE customer_id = :id", ['id' => $customerId]);
            $itemCount = $db->getOne()['cnt'] ?? 0;
            
            if ($itemCount == 0 && (!empty($customerData['new_battery_ampere']) || !empty($customerData['new_battery_type']))) {
                // Create item from old structure
                $itemService->saveItems($customerId, [[
                    'item_name' => $customerData['new_battery_type'] ?? 'بدون عنوان',
                    'ampere' => $customerData['new_battery_ampere'] ?? null,
                    'warranty_date' => null,
                    'serial_number' => $customerData['battery_serial_number'] ?? null,
                    'price' => max(0, (int)($customerData['total_amount'] ?? 0) - (int)($customerData['discount_amount'] ?? 0)),
                    'quantity' => 1,
                ]], true);
            }
            
            // Create used batteries from old structure if not exists
            $db->query("SELECT COUNT(*) as cnt FROM customer_used_batteries WHERE customer_id = :id", ['id' => $customerId]);
            $usedCount = $db->getOne()['cnt'] ?? 0;
            
            if ($usedCount == 0 && !empty($customerData['used_battery_received']) && $customerData['used_battery_received'] == 1) {
                $itemService->saveUsedBatteries($customerId, [[
                    'ampere' => $customerData['used_battery_ampere'] ?? null,
                    'rate_per_amp' => 0,
                    'price' => 0, // Old structure didn't have price
                ]], true);
            }
            
            // Sync to accounting
            $accountingService->syncFromCustomer($customerId);
            $synced++;
        }
    } catch (Exception $e) {
        $errors++;
        if ($synced % 100 == 0 || $errors < 10) {
            echo "Error syncing customer {$customerId}: " . $e->getMessage() . "\n";
        }
    }
    
    if ($synced % 100 == 0) {
        echo "Synced $synced customers...\n";
    }
}

echo "\nSync completed: $synced customers synced, $errors errors.\n";
echo "\nAll done! Customers table restored and migrations applied.\n";



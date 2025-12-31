<?php
/**
 * Migration Runner Script
 * Executes all database migrations in order
 */

require_once 'config.php';

// Create a dedicated PDO connection for migrations (needed for multi-statement SQL)
$pdo = new PDO(
    "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
    DB_USER,
    DB_PASS,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => true, // Enable multi-statement execution
    ]
);

$db = Database::getInstance();

// Create migrations tracking table if it doesn't exist
try {
    $db->query("
        CREATE TABLE IF NOT EXISTS migrations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            migration_name VARCHAR(255) NOT NULL UNIQUE,
            executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_migration_name (migration_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "✓ Migrations tracking table ready\n";
} catch (Exception $e) {
    die("Error creating migrations table: " . $e->getMessage() . "\n");
}

// Get list of migration files
$migrationsDir = __DIR__ . '/migrations';
$migrationFiles = glob($migrationsDir . '/*.sql');
sort($migrationFiles); // Ensure they run in order

if (empty($migrationFiles)) {
    die("No migration files found in migrations directory.\n");
}

echo "\nFound " . count($migrationFiles) . " migration file(s)\n";
echo "========================================\n\n";

$executed = 0;
$skipped = 0;
$errors = 0;

foreach ($migrationFiles as $migrationFile) {
    $migrationName = basename($migrationFile);
    
    // Check if migration has already been executed
    $db->query("SELECT id FROM migrations WHERE migration_name = :name", ['name' => $migrationName]);
    if ($db->rowCount() > 0) {
        echo "⊘ Skipping: {$migrationName} (already executed)\n";
        $skipped++;
        continue;
    }
    
    echo "→ Running: {$migrationName}\n";
    
    try {
        // Read migration file
        $sql = file_get_contents($migrationFile);
        
        if ($sql === false) {
            throw new Exception("Could not read migration file");
        }
        
        // Remove comments and empty lines for cleaner execution
        // But keep the SQL intact
        $sql = trim($sql);
        
        if (empty($sql)) {
            echo "  ⚠ Warning: Migration file is empty\n";
            // Still mark it as executed to avoid re-running
            $db->query("INSERT INTO migrations (migration_name) VALUES (:name)", ['name' => $migrationName]);
            $skipped++;
            continue;
        }
        
        // Check if migration already has transaction control
        $hasTransaction = (stripos($sql, 'START TRANSACTION') !== false || 
                           stripos($sql, 'BEGIN') !== false);
        
        // Check if migration contains DDL statements (which cause implicit commits)
        $hasDDL = (preg_match('/\b(CREATE|DROP|ALTER|TRUNCATE)\s+(TABLE|DATABASE|INDEX|VIEW)/i', $sql));
        
        // Remove comment-only lines (lines starting with --)
        $lines = explode("\n", $sql);
        $cleanedLines = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            // Skip comment-only lines, but keep lines with code before comments
            if (!empty($trimmed) && !preg_match('/^--/', $trimmed)) {
                $cleanedLines[] = $line;
            }
        }
        $sql = implode("\n", $cleanedLines);
        
        if (empty(trim($sql))) {
            echo "  ⚠ Warning: Migration file is empty after cleaning\n";
            $db->query("INSERT INTO migrations (migration_name) VALUES (:name)", ['name' => $migrationName]);
            $skipped++;
            continue;
        }
        
        // Execute migration using PDO exec() for multi-statement support
        // Note: DDL statements cause implicit commits, so we don't wrap them in transactions
        if ($hasTransaction || $hasDDL) {
            // Migration has its own transaction or contains DDL (which auto-commits), execute directly
            try {
                $pdo->exec($sql);
                $db->query("INSERT INTO migrations (migration_name) VALUES (:name)", ['name' => $migrationName]);
                echo "  ✓ Success\n";
                $executed++;
            } catch (Exception $e) {
                throw $e;
            }
        } else {
            // Wrap in transaction (only for DML statements)
            $pdo->beginTransaction();
            try {
                $pdo->exec($sql);
                $pdo->commit();
                $db->query("INSERT INTO migrations (migration_name) VALUES (:name)", ['name' => $migrationName]);
                echo "  ✓ Success\n";
                $executed++;
            } catch (Exception $e) {
                try {
                    $pdo->rollBack();
                } catch (Exception $rollbackException) {
                    // Transaction may have already been committed or rolled back
                }
                throw $e;
            }
        }
        
    } catch (Exception $e) {
        echo "  ✗ Error: " . $e->getMessage() . "\n";
        $errors++;
    }
    
    echo "\n";
}

echo "========================================\n";
echo "Summary:\n";
echo "  Executed: {$executed}\n";
echo "  Skipped:  {$skipped}\n";
echo "  Errors:   {$errors}\n";
echo "\n";

if ($errors > 0) {
    echo "⚠ Some migrations failed. Please review the errors above.\n";
    exit(1);
} else {
    echo "✓ All migrations completed successfully!\n";
    exit(0);
}


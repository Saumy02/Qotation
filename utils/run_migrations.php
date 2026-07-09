<?php
require_once dirname(__DIR__) . '/config/db.php';

$migrations = [
    'migration_add_crm_fields.sql',
    'migration_add_buyback_columns.sql',
    'migration_website_queries.sql'
];

echo "Starting migrations...\n";

foreach ($migrations as $file) {
    $path = dirname(__DIR__) . '/database/migrations/' . $file;
    if (!file_exists($path)) {
        echo "File not found: $file\n";
        continue;
    }

    echo "Running $file... ";
    try {
        $sql = file_get_contents($path);
        // Split SQL by semicolon, but handle cases where semicolon is inside strings (naive split)
        // For better results, PDO exec can handle some, but multi-query is better with mysqli or separate execs.
        // The crm_fields migration uses variables and PREPARE, so it needs to be run in a way that supports it.
        
        $pdo->exec($sql);
        echo "Success\n";
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage() . "\n";
    }
}

echo "Migrations completed.\n";
?>

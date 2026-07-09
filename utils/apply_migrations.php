<?php
require_once '../config/db.php';

echo "<h1>Applying Database Migrations</h1>";

$migrationsDir = '../database/migrations/';
$files = [
    'migration_add_crm_fields.sql',
    'migration_add_buyback_columns.sql',
    'migration_add_partner_status.sql',
    'migration_website_queries.sql',
    'migration_fix_quotation_customer_partner_status.sql',
    'migration_add_crm_fields_to_clients_partners.sql'
];

foreach ($files as $file) {
    if (!file_exists($migrationsDir . $file)) {
        echo "<p style='color:red;'>File not found: $file</p>";
        continue;
    }

    echo "<h3>Processing $file...</h3>";
    $sql = file_get_contents($migrationsDir . $file);
    
    // Split SQL by semicolons (simple approach)
    // Note: This won't handle complex stored procedures or delimiters correctly, 
    // but should work for simple ALTER TABLE.
    $queries = explode(';', $sql);
    
    foreach ($queries as $query) {
        $query = trim($query);
        if (empty($query)) continue;
        
        try {
            $pdo->exec($query);
            echo "<p style='color:green;'>Executed: " . substr($query, 0, 50) . "...</p>";
        } catch (Exception $e) {
            echo "<p style='color:orange;'>Warning/Error: " . $e->getMessage() . "</p>";
        }
    }
}

echo "<h2>Done! Please refresh your dashboard.</h2>";
?>

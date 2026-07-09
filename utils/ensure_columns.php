<?php
require_once dirname(__DIR__) . '/config/db.php';
try {
    $pdo->exec("ALTER TABLE quotations ADD COLUMN notes TEXT NULL");
    echo "Added notes column.\n";
} catch (Exception $e) { /* Ignore if exists */ }
try {
    $pdo->exec("ALTER TABLE quotations ADD COLUMN tax_note VARCHAR(255) NULL");
    echo "Added tax_note column.\n";
} catch (Exception $e) { /* Ignore if exists */ }
echo "Done.";

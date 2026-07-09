<?php
require_once 'config/db.php';

echo "--- PRODUCTS TABLE ---\n";
$stmt = $pdo->query("DESCRIBE products");
while ($row = $stmt->fetch()) {
    print_r($row);
}

echo "\n--- QUOTATIONS TABLE ---\n";
$stmt = $pdo->query("DESCRIBE quotations");
while ($row = $stmt->fetch()) {
    print_r($row);
}
?>

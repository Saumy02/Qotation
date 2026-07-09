<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Customer.php';
require_login();
require_admin();

if (isset($_GET['id'])) {
    $customerModel = new Customer($pdo);
    $customerModel->delete(intval($_GET['id']));
}

header('Location: ' . ($_SERVER['HTTP_REFERER'] ?: 'dashboard.php'));
exit;
?>

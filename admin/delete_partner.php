<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Partner.php';
require_login();
require_admin();

if (isset($_GET['id'])) {
    $partnerModel = new Partner($pdo);
    $partnerModel->delete(intval($_GET['id']));
}

header('Location: ' . ($_SERVER['HTTP_REFERER'] ?: 'dashboard.php'));
exit;
?>

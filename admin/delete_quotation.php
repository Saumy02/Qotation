<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_login();
require_admin();

if (isset($_GET['id'])) {
    $quotationModel = new Quotation($pdo);
    $quotationModel->delete(intval($_GET['id']));
    $redirect = $_SERVER['HTTP_REFERER'] ?? 'quotations.php';
    header('Location: ' . $redirect);
} else {
    header('Location: quotations.php');
}
exit;
?>
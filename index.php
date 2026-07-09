<?php
require_once 'config/app.php';

if (is_logged_in()) {
    if (has_role('admin')) {
        header('Location: ' . BASE_URL . 'admin/dashboard.php');
    } elseif (has_role('distributor')) {
        header('Location: ' . BASE_URL . 'distributor/dashboard.php');
    } else {
        header('Location: ' . BASE_URL . 'sales/dashboard.php');
    }
} else {
    header('Location: ' . BASE_URL . 'login.php');
}
exit;
?>
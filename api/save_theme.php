<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/UserSetting.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !is_logged_in()) {
    echo json_encode(['ok' => false, 'error' => 'Not logged in']);
    exit;
}

// Only for sales users (admin theme stays in localStorage only)
if (!is_sales()) {
    echo json_encode(['ok' => false, 'error' => 'Admin users manage theme locally']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$theme = $input['theme'] ?? ($_POST['theme'] ?? '');

if (!in_array($theme, ['light', 'dark'], true)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid theme']);
    exit;
}

$model = new UserSetting($pdo);
$ok = $model->save($_SESSION['user_id'], ['theme' => $theme]);
echo json_encode(['ok' => $ok]);

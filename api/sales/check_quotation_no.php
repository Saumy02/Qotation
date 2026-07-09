<?php
/**
 * AJAX endpoint to check if a quotation number already exists.
 * Returns JSON: { "exists": true/false }
 */
require_once '../../config/app.php';
require_once '../../config/db.php';
require_once '../../models/Quotation.php';
require_once '../../helpers/auth.php';

header('Content-Type: application/json');
require_login();

$quotationNo = trim($_GET['quotation_no'] ?? '');
$excludeId = isset($_GET['exclude_id']) ? intval($_GET['exclude_id']) : null;

if ($quotationNo === '') {
    echo json_encode(['exists' => false]);
    exit;
}

$quotationModel = new Quotation($pdo);
$exists = $quotationModel->quotationNoExists($quotationNo, $excludeId);

echo json_encode(['exists' => $exists]);

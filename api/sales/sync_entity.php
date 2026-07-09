<?php
// API endpoint to sync customer/partner data across all their quotations
header('Content-Type: application/json');
require_once '../../config/app.php';
require_once '../../config/db.php';
require_once '../../models/Quotation.php';
require_once '../../models/Customer.php';
require_once '../../models/Partner.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$type = $data['type'] ?? ''; // 'customer' or 'partner'
$name = $data['name'] ?? '';
$fields = $data['fields'] ?? [];

if (empty($type) || empty($name) || empty($fields)) {
    echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
    exit;
}

$quotationModel = new Quotation($pdo);
$result = false;

if ($type === 'customer') {
    $result = $quotationModel->syncCustomerData($name, $fields);
} elseif ($type === 'partner') {
    $result = $quotationModel->syncPartnerData($name, $fields);
}

if ($result) {
    echo json_encode(['success' => true, 'message' => ucfirst($type) . ' data synced across all quotations']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to sync data']);
}

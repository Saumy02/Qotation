<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_login();

if (has_role('admin')) {
    header('Location: ' . BASE_URL . 'admin/dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . 'sales/history.php');
    exit;
}

verify_csrf_token($_POST['csrf_token'] ?? '');

$quotationId = intval($_POST['quotation_id'] ?? 0);

$allowedStages = ['New', 'Lead', 'Follow up', 'Demo', 'Won', 'Lost', 'Hold'];
$crmStage = clean($_POST['crm_stage'] ?? '');
if ($crmStage === '' || !in_array($crmStage, $allowedStages, true)) {
    $crmStage = 'New';
}

$prob = intval($_POST['probability'] ?? 0);
if ($prob < 0) { $prob = 0; }
if ($prob > 100) { $prob = 100; }

$expectedClose = $_POST['expected_close_date'] ?? '';
$expectedClose = is_string($expectedClose) ? trim($expectedClose) : '';
$expectedClose = ($expectedClose === '') ? null : $expectedClose;

$lastInteracted = $_POST['last_interacted_at'] ?? '';
$lastInteracted = is_string($lastInteracted) ? trim($lastInteracted) : '';
$lastInteracted = ($lastInteracted === '') ? null : $lastInteracted;

$nextStep = $_POST['next_step'] ?? '';
$nextStep = is_string($nextStep) ? trim($nextStep) : '';
$nextStep = ($nextStep === '') ? null : $nextStep;

$contactName = $_POST['contact_name'] ?? '';
$contactName = is_string($contactName) ? trim($contactName) : '';
$contactName = ($contactName === '') ? null : clean($contactName);

$contactEmail = $_POST['contact_email'] ?? '';
$contactEmail = is_string($contactEmail) ? trim($contactEmail) : '';
$contactEmail = ($contactEmail === '') ? null : clean($contactEmail);

$customerName = $_POST['customer_name'] ?? '';
$customerName = is_string($customerName) ? trim($customerName) : '';
$customerName = ($customerName === '') ? null : clean($customerName);

$partnerName = $_POST['partner_name'] ?? '';
$partnerName = is_string($partnerName) ? trim($partnerName) : '';
$partnerName = ($partnerName === '') ? null : clean($partnerName);

// CRM Stage to Status mapping - New and Lead are separate
$stageToStatus = [
    'New' => 'New',
    'Lead' => 'Lead',
    'Follow up' => 'Follow-up',
    'Demo' => 'Demo',
    'Won' => 'Won',
    'Lost' => 'Lost',
    'Hold' => 'On Hold'
];

$data = [
    'crm_stage' => $crmStage,
    'status' => $stageToStatus[$crmStage] ?? 'New',
    'probability' => $prob,
    'expected_close_date' => $expectedClose,
    'last_interacted_at' => $lastInteracted,
    'next_step' => $nextStep,
    'contact_name' => $contactName,
    'contact_email' => $contactEmail,
    'customer_name' => $customerName,
    'partner_name' => $partnerName
];

// Get sales person ID for current user to allow updating assigned records
$salesPersonStmt = $pdo->prepare("SELECT id FROM sales_persons WHERE email = ? LIMIT 1");
$salesPersonStmt->execute([$_SESSION['user_email'] ?? '']);
$salesPerson = $salesPersonStmt->fetch();
$salesPersonId = $salesPerson ? intval($salesPerson['id']) : null;

$quotationModel = new Quotation($pdo);
$ok = $quotationModel->updateCrmFieldsBySalesUser($quotationId, $_SESSION['user_id'], $data, $salesPersonId);

if ($ok) {
    $_SESSION['flash_success'] = 'CRM fields updated.';
} else {
    $_SESSION['flash_error'] = 'Failed to update CRM fields.';
}

$back = $_SERVER['HTTP_REFERER'] ?? (BASE_URL . 'sales/history.php');
// Add timestamp to prevent browser caching
$back .= (strpos($back, '?') !== false ? '&' : '?') . '_t=' . time();
header('Location: ' . $back);
exit;

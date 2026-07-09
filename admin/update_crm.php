<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_login();
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . 'admin/dashboard.php');
    exit;
}

verify_csrf_token($_POST['csrf_token'] ?? '');

$quotationId = intval($_POST['quotation_id'] ?? 0);

$allowedStages = ['Lead', 'Follow up', 'Demo', 'Won', 'Lost', 'Hold'];
$crmStage = clean($_POST['crm_stage'] ?? '');
if ($crmStage === '' || !in_array($crmStage, $allowedStages, true)) {
    $crmStage = 'Lead';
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

$data = [
    'crm_stage' => $crmStage,
    'probability' => $prob,
    'expected_close_date' => $expectedClose,
    'last_interacted_at' => $lastInteracted,
    'next_step' => $nextStep,
    'contact_name' => $contactName,
    'contact_email' => $contactEmail
];

// Sync legacy status with CRM stage
$stageToStatus = [
    'Lead' => 'Lead',
    'Follow up' => 'Follow-up',
    'Demo' => 'Demo',
    'Won' => 'Won',
    'Lost' => 'Lost',
    'Hold' => 'On Hold'
];
if (isset($stageToStatus[$crmStage])) {
    $data['status'] = $stageToStatus[$crmStage];
}

$quotationModel = new Quotation($pdo);
$ok = $quotationModel->updateCrmFieldsByAdmin($quotationId, $data);

if ($ok) {
    $_SESSION['flash_success'] = 'CRM fields updated.';
} else {
    $_SESSION['flash_error'] = 'Failed to update CRM fields.';
}

$back = $_SERVER['HTTP_REFERER'] ?? (BASE_URL . 'admin/quotations.php');
header('Location: ' . $back);
exit;

<?php
// API endpoint to sync status and crm_stage for all quotations
header('Content-Type: application/json');
require_once '../../config/app.php';
require_once '../../config/db.php';
require_once '../../models/Quotation.php';

require_login();
require_admin();

// Status to CRM Stage mapping
$statusToCrmMap = [
    'New' => 'Lead',
    'Follow-up' => 'Contacted',
    'Demo' => 'Demo',
    'Won' => 'Won',
    'Lost' => 'Lost',
    'On Hold' => 'Fridge'
];

// CRM Stage to Status mapping
$crmToStatusMap = [
    'Lead' => 'New',
    'Contacted' => 'Follow-up',
    'Qualified' => 'Follow-up',
    'Proposal made' => 'Follow-up',
    'Demo' => 'Demo',
    'Won' => 'Won',
    'Lost' => 'Lost',
    'Fridge' => 'On Hold'
];

$synced = 0;

// Sync status to crm_stage
foreach ($statusToCrmMap as $status => $crmStage) {
    $stmt = $pdo->prepare("UPDATE quotations SET crm_stage = ? WHERE status = ? AND (crm_stage IS NULL OR crm_stage != ?)");
    $stmt->execute([$crmStage, $status, $crmStage]);
    $synced += $stmt->rowCount();
}

// Sync crm_stage to status (where status doesn't match)
foreach ($crmToStatusMap as $crmStage => $status) {
    $stmt = $pdo->prepare("UPDATE quotations SET status = ? WHERE crm_stage = ? AND (status IS NULL OR status != ?)");
    $stmt->execute([$status, $crmStage, $status]);
    $synced += $stmt->rowCount();
}

echo json_encode([
    'success' => true,
    'message' => "Synced $synced quotations. Status and CRM Stage are now synchronized.",
    'synced_count' => $synced
]);

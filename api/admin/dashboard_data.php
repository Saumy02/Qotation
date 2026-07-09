<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_login();
require_admin();

header('Content-Type: application/json; charset=utf-8');

$hasStatusColumn = false;
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM quotations LIKE 'status'");
    $hasStatusColumn = (bool) $colStmt->fetch();
} catch (Exception $e) {
    $hasStatusColumn = false;
}

$hasCrmColumns = false;
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM quotations LIKE 'crm_stage'");
    $hasCrmColumns = (bool) $colStmt->fetch();
} catch (Exception $e) {
    $hasCrmColumns = false;
}

$counts = [
    'New' => 0, 'Follow-up' => 0, 'Demo' => 0, 'Won' => 0, 'Lost' => 0, 'On Hold' => 0
];
if ($hasStatusColumn) {
    $stmt = $pdo->query("SELECT COALESCE(NULLIF(status, ''), 'New') AS st, COUNT(*) AS c FROM quotations GROUP BY COALESCE(NULLIF(status, ''), 'New')");
    foreach ($stmt->fetchAll() as $row) {
        if (isset($counts[$row['st']])) {
            $counts[$row['st']] = intval($row['c']);
        }
    }
}

$stageCounts = ['Lead' => 0, 'Follow up' => 0, 'Demo' => 0, 'Won' => 0, 'Lost' => 0, 'Hold' => 0];
if ($hasCrmColumns) {
    $stmt = $pdo->query("SELECT COALESCE(NULLIF(crm_stage, ''), 'Lead') AS st, COUNT(*) AS c FROM quotations GROUP BY COALESCE(NULLIF(crm_stage, ''), 'Lead')");
    foreach ($stmt->fetchAll() as $row) {
        if (isset($stageCounts[$row['st']])) {
            $stageCounts[$row['st']] = intval($row['c']);
        }
    }
}

$trendStmt = $pdo->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c, SUM(grand_total) AS total FROM quotations GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY ym DESC LIMIT 6");
$trendRows = array_reverse($trendStmt->fetchAll());
$trendLabels = [];
$trendCounts = [];
$trendTotals = [];
foreach ($trendRows as $r) {
    $trendLabels[] = $r['ym'];
    $trendCounts[] = intval($r['c']);
    $trendTotals[] = floatval($r['total'] ?? 0);
}

echo json_encode([
    'ok' => true,
    'hasStatusColumn' => $hasStatusColumn,
    'hasCrmColumns' => $hasCrmColumns,
    'statusCounts' => $counts,
    'stageCounts' => $hasCrmColumns ? $stageCounts : null,
    'trend' => [
        'labels' => $trendLabels,
        'counts' => $trendCounts,
        'totals' => $trendTotals
    ]
]);

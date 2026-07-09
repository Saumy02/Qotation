<?php
// Prevent browser caching to ensure fresh data
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");

require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_once '../models/Setting.php';
require_once '../models/Customer.php';
require_once '../models/Partner.php';
require_once '../helpers/auth.php';
require_login();

// Redirect admin to admin dashboard if they land here
if (has_role('admin')) {
    header('Location: ' . BASE_URL . 'admin/dashboard.php');
    exit;
}

$quotationModel = new Quotation($pdo);
$settingModel = new Setting($pdo);
$customerModel = new Customer($pdo);
$partnerModel = new Partner($pdo);
$settings = $settingModel->getSettings();

$csrf_token = generate_csrf_token();
$statusFilter = $_GET['status'] ?? '';
$allowedStatuses = ['', 'New', 'Follow-up', 'Demo', 'Won', 'Lost', 'On Hold'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

function dashboard_status_badge_class($status)
{
    switch ($status) {
        case 'Won': return 'bg-success';
        case 'Lost': return 'bg-danger';
        case 'On Hold': return 'bg-warning text-dark';
        case 'Follow-up': return 'bg-info text-dark';
        case 'Demo': return 'bg-purple text-white'; // Custom color
        case 'New': default: return 'bg-primary';
    }
}

// --- Column Detection ---
$hasStatusColumn = false;
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM quotations LIKE 'status'");
    $hasStatusColumn = (bool) $colStmt->fetch();
} catch (Exception $e) { $hasStatusColumn = false; }

$hasCrmColumns = false;
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM quotations LIKE 'crm_stage'");
    $hasCrmColumns = (bool) $colStmt->fetch();
} catch (Exception $e) { $hasCrmColumns = false; }

// Get sales person ID for current user
$salesPersonStmt = $pdo->prepare("SELECT id FROM sales_persons WHERE email = ? LIMIT 1");
$salesPersonStmt->execute([$_SESSION['user_email'] ?? '']);
$salesPerson = $salesPersonStmt->fetch();
$salesPersonId = $salesPerson ? $salesPerson['id'] : null;

// --- Individual Sales Person KPIs ---
$kpi = ['won' => 0.0, 'expected' => 0.0, 'avg_value' => 0.0, 'won_count' => 0, 'total_opportunities' => 0, 'avg_sales_cycle_days' => 0, 'closing_pct' => 0];
$stageCounts = [];
$topAccounts = [];

if ($hasCrmColumns) {
    if ($salesPersonId) {
        $stageStmt = $pdo->prepare("SELECT COALESCE(NULLIF(crm_stage, ''), 'Lead') AS st, COUNT(*) AS c FROM quotations WHERE user_id = ? OR sales_person_id = ? GROUP BY COALESCE(NULLIF(crm_stage, ''), 'Lead')");
        $stageStmt->execute([$_SESSION['user_id'], $salesPersonId]);
        foreach ($stageStmt->fetchAll() as $r) { $stageCounts[$r['st']] = intval($r['c']); }

        $kpiStmt = $pdo->prepare("SELECT SUM(CASE WHEN crm_stage = 'Won' THEN grand_total ELSE 0 END) AS won_amount, SUM(grand_total * (LEAST(GREATEST(COALESCE(probability,0),0),100) / 100)) AS expected_amount, AVG(grand_total) AS avg_value, SUM(CASE WHEN crm_stage = 'Won' THEN 1 ELSE 0 END) AS won_count, COUNT(*) AS total_count, AVG(CASE WHEN crm_stage = 'Won' AND expected_close_date IS NOT NULL THEN DATEDIFF(expected_close_date, DATE(created_at)) ELSE NULL END) AS avg_cycle FROM quotations WHERE user_id = ? OR sales_person_id = ?");
        $kpiStmt->execute([$_SESSION['user_id'], $salesPersonId]);
        $row = $kpiStmt->fetch();
        $kpi['won'] = floatval($row['won_amount'] ?? 0);
        $kpi['expected'] = floatval($row['expected_amount'] ?? 0);
        $kpi['avg_value'] = floatval($row['avg_value'] ?? 0);
        $kpi['won_count'] = intval($row['won_count'] ?? 0);
        $kpi['total_opportunities'] = intval($row['total_count'] ?? 0);
        $kpi['avg_sales_cycle_days'] = intval(round(floatval($row['avg_cycle'] ?? 0)));
        $kpi['closing_pct'] = $kpi['total_opportunities'] > 0 ? round(($kpi['won_count'] / $kpi['total_opportunities']) * 100) : 0;

        $accStmt = $pdo->prepare("SELECT customer_name, SUM(CASE WHEN crm_stage='Won' THEN grand_total ELSE 0 END) AS won_amount FROM quotations WHERE user_id = ? OR sales_person_id = ? GROUP BY customer_name ORDER BY won_amount DESC LIMIT 5");
        $accStmt->execute([$_SESSION['user_id'], $salesPersonId]);
        $topAccounts = $accStmt->fetchAll();
    } else {
        $stageStmt = $pdo->prepare("SELECT COALESCE(NULLIF(crm_stage, ''), 'Lead') AS st, COUNT(*) AS c FROM quotations WHERE user_id = ? GROUP BY COALESCE(NULLIF(crm_stage, ''), 'Lead')");
        $stageStmt->execute([$_SESSION['user_id']]);
        foreach ($stageStmt->fetchAll() as $r) { $stageCounts[$r['st']] = intval($r['c']); }

        $kpiStmt = $pdo->prepare("SELECT SUM(CASE WHEN crm_stage = 'Won' THEN grand_total ELSE 0 END) AS won_amount, SUM(grand_total * (LEAST(GREATEST(COALESCE(probability,0),0),100) / 100)) AS expected_amount, AVG(grand_total) AS avg_value, SUM(CASE WHEN crm_stage = 'Won' THEN 1 ELSE 0 END) AS won_count, COUNT(*) AS total_count, AVG(CASE WHEN crm_stage = 'Won' AND expected_close_date IS NOT NULL THEN DATEDIFF(expected_close_date, DATE(created_at)) ELSE NULL END) AS avg_cycle FROM quotations WHERE user_id = ?");
        $kpiStmt->execute([$_SESSION['user_id']]);
        $row = $kpiStmt->fetch();
        $kpi['won'] = floatval($row['won_amount'] ?? 0);
        $kpi['expected'] = floatval($row['expected_amount'] ?? 0);
        $kpi['avg_value'] = floatval($row['avg_value'] ?? 0);
        $kpi['won_count'] = intval($row['won_count'] ?? 0);
        $kpi['total_opportunities'] = intval($row['total_count'] ?? 0);
        $kpi['avg_sales_cycle_days'] = intval(round(floatval($row['avg_cycle'] ?? 0)));
        $kpi['closing_pct'] = $kpi['total_opportunities'] > 0 ? round(($kpi['won_count'] / $kpi['total_opportunities']) * 100) : 0;

        $accStmt = $pdo->prepare("SELECT customer_name, SUM(CASE WHEN crm_stage='Won' THEN grand_total ELSE 0 END) AS won_amount FROM quotations WHERE user_id = ? GROUP BY customer_name ORDER BY won_amount DESC LIMIT 5");
        $accStmt->execute([$_SESSION['user_id']]);
        $topAccounts = $accStmt->fetchAll();
    }
}

// --- User's Stats ---
// Show all quotations created by this user OR assigned to their linked sales person
$userQuotationsQuery = "SELECT COUNT(*) FROM quotations WHERE user_id = ?";
$userQuotationsParams = [$_SESSION['user_id']];
if ($salesPersonId) {
    $userQuotationsQuery = "SELECT COUNT(*) FROM quotations WHERE user_id = ? OR sales_person_id = ?";
    $userQuotationsParams = [$_SESSION['user_id'], $salesPersonId];
}
if ($statusFilter && $hasStatusColumn) { $userQuotationsQuery .= ($salesPersonId ? " AND " : " AND ") . "status = ?"; $userQuotationsParams[] = $statusFilter; }
$stmt = $pdo->prepare($userQuotationsQuery);
$stmt->execute($userQuotationsParams);
$totalQuotations = $stmt->fetchColumn();

$totalAmountQuery = "SELECT COALESCE(SUM(grand_total), 0) FROM quotations WHERE user_id = ?";
$totalAmountParams = [$_SESSION['user_id']];
if ($salesPersonId) {
    $totalAmountQuery = "SELECT COALESCE(SUM(grand_total), 0) FROM quotations WHERE user_id = ? OR sales_person_id = ?";
    $totalAmountParams = [$_SESSION['user_id'], $salesPersonId];
}
$stmt = $pdo->prepare($totalAmountQuery);
$stmt->execute($totalAmountParams);
$totalAmount = $stmt->fetchColumn();

// Status counts (from crm_stage)
$counts = ['New' => 0, 'Lead' => 0, 'Follow up' => 0, 'Demo' => 0, 'Won' => 0, 'Lost' => 0, 'Hold' => 0];
$pendingCount = 0;
if ($hasCrmColumns) {
    if ($salesPersonId) {
        $stmt = $pdo->prepare("SELECT COALESCE(NULLIF(crm_stage, ''), 'Lead') AS st, COUNT(*) AS c FROM quotations WHERE user_id = ? OR sales_person_id = ? GROUP BY COALESCE(NULLIF(crm_stage, ''), 'Lead')");
        $stmt->execute([$_SESSION['user_id'], $salesPersonId]);
        foreach ($stmt->fetchAll() as $row) { if (isset($counts[$row['st']])) { $counts[$row['st']] = intval($row['c']); } }
    } else {
        $stmt = $pdo->prepare("SELECT COALESCE(NULLIF(crm_stage, ''), 'Lead') AS st, COUNT(*) AS c FROM quotations WHERE user_id = ? GROUP BY COALESCE(NULLIF(crm_stage, ''), 'Lead')");
        $stmt->execute([$_SESSION['user_id']]);
        foreach ($stmt->fetchAll() as $row) { if (isset($counts[$row['st']])) { $counts[$row['st']] = intval($row['c']); } }
    }
    // Calculate pending (New + Lead + Follow up + Hold + Demo)
    $pendingCount = $counts['New'] + $counts['Lead'] + $counts['Follow up'] + $counts['Hold'] + $counts['Demo'];
}

// Monthly trend
if ($salesPersonId) {
    $trendStmt = $pdo->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c, SUM(grand_total) AS total FROM quotations WHERE user_id = ? OR sales_person_id = ? GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY ym DESC LIMIT 6");
    $trendStmt->execute([$_SESSION['user_id'], $salesPersonId]);
} else {
    $trendStmt = $pdo->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c, SUM(grand_total) AS total FROM quotations WHERE user_id = ? GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY ym DESC LIMIT 6");
    $trendStmt->execute([$_SESSION['user_id']]);
}
$trendRows = array_reverse($trendStmt->fetchAll());
$trendLabels = []; $trendCounts = []; $trendTotals = [];
foreach ($trendRows as $r) { $trendLabels[] = $r['ym']; $trendCounts[] = intval($r['c']); $trendTotals[] = floatval($r['total'] ?? 0); }

// Recent quotations
if ($salesPersonId) {
    $recentStmt = $pdo->prepare("SELECT q.*, COALESCE(s.name, 'Unassigned') AS sales_person_name FROM quotations q LEFT JOIN sales_persons s ON q.sales_person_id = s.id WHERE q.user_id = ? OR q.sales_person_id = ? ORDER BY q.created_at DESC LIMIT 5");
    $recentStmt->execute([$_SESSION['user_id'], $salesPersonId]);
} else {
    $recentStmt = $pdo->prepare("SELECT q.*, COALESCE(s.name, 'Unassigned') AS sales_person_name FROM quotations q LEFT JOIN sales_persons s ON q.sales_person_id = s.id WHERE q.user_id = ? ORDER BY q.created_at DESC LIMIT 5");
    $recentStmt->execute([$_SESSION['user_id']]);
}
$recentQuotations = $recentStmt->fetchAll();

// My pipeline
$myPipelines = [];
if ($hasCrmColumns) {
    if ($salesPersonId) {
        $pipelineStmt = $pdo->prepare("SELECT q.*, COALESCE(s.name, 'Unassigned') AS sales_person_name FROM quotations q LEFT JOIN sales_persons s ON q.sales_person_id = s.id WHERE q.user_id = ? OR q.sales_person_id = ? ORDER BY q.created_at DESC LIMIT 200");
        $pipelineStmt->execute([$_SESSION['user_id'], $salesPersonId]);
        $myPipelines = $pipelineStmt->fetchAll();
    } else {
        $pipelineStmt = $pdo->prepare("SELECT q.*, COALESCE(s.name, 'Unassigned') AS sales_person_name FROM quotations q LEFT JOIN sales_persons s ON q.sales_person_id = s.id WHERE q.user_id = ? ORDER BY q.created_at DESC LIMIT 200");
        $pipelineStmt->execute([$_SESSION['user_id']]);
        $myPipelines = $pipelineStmt->fetchAll();
    }
}
// My Clients & Partners
$hasCrmClientColumns = false;
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM customers LIKE 'lead_source'");
    $hasCrmClientColumns = (bool) $colStmt->fetch();
} catch (Exception $e) { $hasCrmClientColumns = false; }

$myCustomers = [];
$myPartners = [];
if ($hasCrmClientColumns) {
    $custStmt = $pdo->prepare("SELECT * FROM customers WHERE (user_id = ? OR user_id IS NULL) ORDER BY name ASC LIMIT 100");
    $custStmt->execute([$_SESSION['user_id']]);
    $myCustomers = $custStmt->fetchAll();

    $partStmt = $pdo->prepare("SELECT * FROM partners WHERE (user_id = ? OR user_id IS NULL) ORDER BY name ASC LIMIT 100");
    $partStmt->execute([$_SESSION['user_id']]);
    $myPartners = $partStmt->fetchAll();
}

// Demo Stats - Sync with dashboard
$demoStats = ['total' => 0, 'lead' => 0, 'demo' => 0, 'won' => 0, 'lost' => 0, 'follow_up' => 0, 'hold' => 0];
try {
    if ($salesPersonId) {
        $demoStmt = $pdo->prepare("SELECT status, COUNT(*) AS c FROM demos WHERE user_id = ? GROUP BY status");
        $demoStmt->execute([$_SESSION['user_id']]);
    } else {
        $demoStmt = $pdo->prepare("SELECT status, COUNT(*) AS c FROM demos WHERE user_id = ? GROUP BY status");
        $demoStmt->execute([$_SESSION['user_id']]);
    }
    foreach ($demoStmt->fetchAll() as $row) {
        $demoStats[strtolower(str_replace(' ', '_', $row['status']))] = intval($row['c']);
        $demoStats['total'] += intval($row['c']);
    }
} catch (Exception $e) { /* Demo table might not exist */ }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Dashboard | <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css?v=2">
    <?php require_once '../helpers/user_theme.php'; ?>
    <style>
        /* ── HERO ── */
        .dash-hero {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 40%, #ec4899 100%);
            border: none;
            border-radius: 18px;
            box-shadow: 0 20px 60px rgba(99,102,241,.35);
            position: relative;
            overflow: hidden;
            color: #fff;
        }
        .dash-hero::before {
            content: '';
            position: absolute;
            top: -60px; right: -60px;
            width: 250px; height: 250px;
            background: rgba(255,255,255,.08);
            border-radius: 50%;
        }
        .dash-hero::after {
            content: '';
            position: absolute;
            bottom: -80px; left: -40px;
            width: 200px; height: 200px;
            background: rgba(255,255,255,.06);
            border-radius: 50%;
        }
        [data-theme="dark"] .dash-hero {
            background: linear-gradient(135deg, #4338ca 0%, #7c3aed 50%, #be185d 100%);
            box-shadow: 0 20px 60px rgba(99,102,241,.45);
        }

        /* ── STAT CARDS ── */
        .kpi-card {
            border: none !important;
            border-radius: 16px !important;
            padding: 20px !important;
            position: relative;
            overflow: hidden;
            transition: transform .25s ease, box-shadow .25s ease;
            cursor: pointer;
        }
        .kpi-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 16px 40px rgba(0,0,0,.18) !important;
        }
        .kpi-card::after {
            content: '';
            position: absolute;
            bottom: -20px; right: -20px;
            width: 90px; height: 90px;
            background: rgba(255,255,255,.12);
            border-radius: 50%;
        }
        .kpi-card .kpi-icon {
            width: 48px; height: 48px;
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            background: rgba(255,255,255,.2);
            font-size: 22px;
            flex-shrink: 0;
        }
        .kpi-card .kpi-label {
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .6px;
            opacity: .85;
            margin-bottom: 4px;
        }
        .kpi-card .kpi-value {
            font-size: 1.6rem;
            font-weight: 800;
            line-height: 1;
            letter-spacing: -1px;
        }
        .kpi-card .kpi-trend {
            font-size: 0.72rem;
            opacity: .8;
            margin-top: 6px;
        }

        .kpi-blue   { background: linear-gradient(135deg,#6366f1,#4338ca); color:#fff; box-shadow:0 8px 24px rgba(99,102,241,.4); }
        .kpi-green  { background: linear-gradient(135deg,#10b981,#059669); color:#fff; box-shadow:0 8px 24px rgba(16,185,129,.4); }
        .kpi-gold   { background: linear-gradient(135deg,#f59e0b,#d97706); color:#fff; box-shadow:0 8px 24px rgba(245,158,11,.4); }
        .kpi-pink   { background: linear-gradient(135deg,#ec4899,#db2777); color:#fff; box-shadow:0 8px 24px rgba(236,72,153,.4); }
        .kpi-purple { background: linear-gradient(135deg,#8b5cf6,#6d28d9); color:#fff; box-shadow:0 8px 24px rgba(139,92,246,.4); }
        .kpi-cyan   { background: linear-gradient(135deg,#06b6d4,#0284c7); color:#fff; box-shadow:0 8px 24px rgba(6,182,212,.4); }
        .kpi-red    { background: linear-gradient(135deg,#ef4444,#b91c1c); color:#fff; box-shadow:0 8px 24px rgba(239,68,68,.4); }
        .kpi-dark   { background: linear-gradient(135deg,#1e293b,#0f172a); color:#fff; box-shadow:0 8px 24px rgba(15,23,42,.5); }

        /* ── QUICK ACTIONS ── */
        .quick-btn {
            border-radius: 12px !important;
            padding: 10px 22px !important;
            font-weight: 600 !important;
            font-size: .85rem !important;
            border: none !important;
            transition: all .2s ease !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
        }
        .quick-btn:hover { transform: translateY(-2px); }

        /* ── SECTION HEADERS ── */
        .section-title {
            font-size: .75rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #6366f1;
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 14px;
        }
        .section-title::after {
            content: '';
            flex: 1;
            height: 2px;
            background: linear-gradient(to right, rgba(99,102,241,.3), transparent);
            border-radius: 2px;
        }

        /* ── MINI PROGRESS BAR ── */
        .mini-funnel-bar {
            height: 8px;
            border-radius: 4px;
            transition: width .8s ease;
        }

        /* ── WIN RATE RING ── */
        .goal-ring {
            width: 80px; height: 80px;
            border-radius: 50%;
            background: conic-gradient(#22c55e <?php echo $kpi['closing_pct'] * 3.6; ?>deg, rgba(255,255,255,.15) 0deg);
            display: flex; align-items: center; justify-content: center;
            position: relative;
            flex-shrink: 0;
        }

        /* ── REFRESH INDICATOR ── */
        @keyframes spin { to { transform: rotate(360deg); } }
        .spin { animation: spin 1s linear infinite; }

        /* ── PULSE ── */
        @keyframes pulse {
            0%,100% { box-shadow: 0 0 0 0 rgba(34,197,94,.5); }
            50%      { box-shadow: 0 0 0 6px rgba(34,197,94,0); }
        }
        .pulse { animation: pulse 2s ease infinite; }

        /* ── COUNTER ANIMATION ── */
        .counter { font-variant-numeric: tabular-nums; }

        /* ── TABLE ── */
        .crm-table th, .crm-table td { font-size: .75rem; }
        .table thead th {
            font-size: .7rem;
            text-transform: uppercase;
            letter-spacing: .3px;
            font-weight: 700;
        }
        .table tbody td { font-size: .8rem; }
        .card-header h5, .card-header .fw-bold { font-size: .9rem; }
        .badge { font-size: .7rem; }
        .btn-sm { font-size: .7rem; }

        /* ── DARK MODE OVERRIDES ── */
        [data-theme="dark"] table thead th {
            background-color: #1e293b !important;
            color: #fff !important;
            border-bottom: 2px solid #6366f1 !important;
        }
        [data-theme="dark"] table tbody td { color: #f1f5f9 !important; }
        [data-theme="dark"] .card-body { background-color: rgba(15,23,42,.95) !important; }
        [data-theme="dark"] .text-muted { color: rgba(226,232,240,.9) !important; }
        [data-theme="dark"] .kpi-card { opacity: .95; }

        /* ── STAT COMPAT (old classes still used in CRM section) ── */
        .stat-card { padding: 18px; border-radius: 14px; }
        [data-theme="dark"] .stat-card, [data-theme="dark"] .stat-card * { color:#fff !important; }
        .bg-stat-1 { background: linear-gradient(135deg,#6366f1,#4338ca) !important; }
        .bg-stat-2 { background: linear-gradient(135deg,#10b981,#059669) !important; }
        .bg-stat-3 { background: linear-gradient(135deg,#f59e0b,#d97706) !important; }
    </style>
</head>

<body>

    <div class="sidebar">
        <div class="brand-logo">
            <?php if (!empty($settings['logo_path'])): ?>
                <img src="../<?php echo $settings['logo_path']; ?>" alt="Logo" class="img-fluid">
            <?php else: ?>
                <div class="brand-name"><?php echo $settings['company_name']; ?></div>
            <?php endif; ?>
        </div>
        <nav class="nav flex-column">
            <a class="nav-link active" href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a class="nav-link" href="pipeline.php"><i class="bi bi-plus-circle"></i> Pipeline</a>
            <a class="nav-link" href="crm.php"><i class="bi bi-graph-up"></i> Analytics</a>
            <a class="nav-link" href="demos.php"><i class="bi bi-laptop"></i> Demos</a>
            <a class="nav-link" href="history.php"><i class="bi bi-file-earmark-text"></i> Quotation</a>
            <a class="nav-link" href="clients.php"><i class="bi bi-people"></i> Clients & Partners</a>
            <a class="nav-link" href="settings.php"><i class="bi bi-gear"></i> Settings</a>
            <div class="nav-divider"></div>
            <a class="nav-link nav-logout" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>

    <div class="main-content">
        <!-- Hero Header -->
        <div class="card dash-hero mb-4">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-4">
                    <div class="d-flex align-items-center gap-3 py-2">
                        <div class="d-flex align-items-center justify-content-center rounded-circle" style="width:64px;height:64px;background:rgba(255,255,255,.18);border:2px solid rgba(255,255,255,.35);flex-shrink:0;">
                            <i class="bi bi-person-fill" style="font-size:28px;color:#fff;"></i>
                        </div>
                        <div>
                            <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:rgba(255,255,255,.7);margin-bottom:4px;">Sales Dashboard</div>
                            <h2 class="fw-bold mb-1" style="color:#fff;font-size:1.4rem;line-height:1.15;">Welcome back, <span style="color:#fde68a;"><?php echo htmlspecialchars($_SESSION['user_name']); ?></span>!</h2>
                            <p style="color:rgba(255,255,255,.75);font-size:.82rem;margin:0;">Here's your personal performance overview.</p>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-4">
                        <?php if ($hasCrmColumns): ?>
                        <div class="goal-ring" title="Win Rate <?php echo $kpi['closing_pct']; ?>%">
                            <div style="position:absolute;width:60px;height:60px;border-radius:50%;background:linear-gradient(135deg,#6366f1,#8b5cf6);display:flex;flex-direction:column;align-items:center;justify-content:center;">
                                <div style="font-size:1rem;font-weight:800;color:#fff;line-height:1;"><?php echo $kpi['closing_pct']; ?>%</div>
                                <div style="font-size:.55rem;color:rgba(255,255,255,.8);text-transform:uppercase;letter-spacing:.5px;">Win</div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php if (!empty($settings['logo_path'])): ?>
                            <div class="px-3" style="border-left:1px solid rgba(255,255,255,.25);">
                                <img src="../<?php echo $settings['logo_path']; ?>" alt="Logo" style="max-height:44px;filter:brightness(0) invert(1) drop-shadow(0 1px 4px rgba(0,0,0,.3));">
                            </div>
                        <?php endif; ?>

                        <div class="text-end">
                            <div id="live-datetime" style="font-size:.95rem;font-weight:700;color:#fff;line-height:1.25;letter-spacing:-.3px;"><?php echo date('D, d M Y h:i:s A'); ?></div>
                            <div class="d-flex align-items-center justify-content-end mt-1 gap-1">
                                <span class="rounded-circle pulse" style="width:7px;height:7px;background:#22c55e;display:inline-block;flex-shrink:0;"></span>
                                <span style="font-size:.65rem;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:rgba(255,255,255,.75);">Live</span>
                                <span id="auto-refresh-badge" style="font-size:.6rem;color:rgba(255,255,255,.5);margin-left:6px;">Auto-refresh in <span id="refresh-countdown">300</span>s</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="mb-4">
            <div class="section-title"><i class="bi bi-lightning-charge-fill"></i> Quick Actions</div>
            <div class="d-flex flex-wrap gap-3">
                <a href="create_quotation.php" class="btn btn-primary quick-btn shadow-sm">
                    <i class="bi bi-plus-circle-fill"></i> New Quotation
                </a>
                <a href="pipeline.php" class="btn quick-btn shadow-sm text-white" style="background:linear-gradient(135deg,#8b5cf6,#6d28d9);">
                    <i class="bi bi-kanban-fill"></i> Pipeline
                </a>
                <a href="demos.php?v=<?php echo time(); ?>" class="btn quick-btn shadow-sm text-white" style="background:linear-gradient(135deg,#06b6d4,#0284c7);">
                    <i class="bi bi-laptop-fill"></i> Demos
                </a>
                <a href="history.php" class="btn btn-success quick-btn shadow-sm text-white">
                    <i class="bi bi-file-earmark-text-fill"></i> My Quotations
                </a>
                <a href="clients.php" class="btn quick-btn shadow-sm text-white" style="background:linear-gradient(135deg,#f59e0b,#d97706);">
                    <i class="bi bi-people-fill"></i> Clients
                </a>
                <a href="settings.php" class="btn btn-secondary quick-btn shadow-sm">
                    <i class="bi bi-sliders"></i> Settings
                </a>
            </div>
        </div>

        <?php if (!$hasStatusColumn): ?>
            <div class="alert alert-warning">
                Status tracking is not enabled yet. Please contact admin to enable CRM features.
            </div>
        <?php endif; ?>

        <!-- Stats KPI Cards -->
        <div class="section-title"><i class="bi bi-grid-3x3-gap-fill"></i> Performance Overview</div>
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-4 col-lg">
                <a href="history.php" class="text-decoration-none">
                    <div class="card kpi-card kpi-blue h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">My Quotations</div>
                                <div class="kpi-value counter"><?php echo $totalQuotations; ?></div>
                                <div class="kpi-trend"><i class="bi bi-file-earmark-text me-1"></i>All time</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-file-earmark-text-fill"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <a href="history.php" class="text-decoration-none">
                    <div class="card kpi-card kpi-green h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Total Value</div>
                                <div class="kpi-value">₹<?php echo number_format($totalAmount / 1000, 1); ?>K</div>
                                <div class="kpi-trend"><i class="bi bi-graph-up-arrow me-1"></i>Portfolio</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-currency-rupee"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <a href="history.php?filter=won" class="text-decoration-none">
                    <div class="card kpi-card kpi-gold h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Won Deals</div>
                                <div class="kpi-value counter"><?php echo $kpi['won_count']; ?></div>
                                <div class="kpi-trend"><i class="bi bi-trophy-fill me-1"></i>Closed won</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-trophy-fill"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <a href="history.php?filter=won" class="text-decoration-none">
                    <div class="card kpi-card kpi-pink h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Won Revenue</div>
                                <div class="kpi-value">₹<?php echo number_format($kpi['won'] / 1000, 1); ?>K</div>
                                <div class="kpi-trend"><i class="bi bi-cash-stack me-1"></i>Realized</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-cash-stack"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <a href="history.php?filter=pending" class="text-decoration-none">
                    <div class="card kpi-card kpi-purple h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Pending Deals</div>
                                <div class="kpi-value counter"><?php echo $pendingCount; ?></div>
                                <div class="kpi-trend"><i class="bi bi-hourglass-split me-1"></i>In progress</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-hourglass-split"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <a href="demos.php?v=<?php echo time(); ?>" class="text-decoration-none">
                    <div class="card kpi-card kpi-cyan h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Total Demos</div>
                                <div class="kpi-value counter"><?php echo $demoStats['total']; ?></div>
                                <div class="kpi-trend"><i class="bi bi-laptop-fill me-1"></i>Scheduled</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-laptop-fill"></i></div>
                        </div>
                    </div>
                </a>
            </div>

            <?php if ($hasCrmColumns): ?>
            <div class="col-6 col-md-4 col-lg">
                <a href="crm.php" class="text-decoration-none">
                    <div class="card kpi-card kpi-blue h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Expected Rev</div>
                                <div class="kpi-value">₹<?php echo number_format($kpi['expected'] / 1000, 1); ?>K</div>
                                <div class="kpi-trend"><i class="bi bi-stars me-1"></i>Probability-weighted</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-stars"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <a href="crm.php" class="text-decoration-none">
                    <div class="card kpi-card kpi-green h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Avg Deal Value</div>
                                <div class="kpi-value">₹<?php echo number_format($kpi['avg_value'] / 1000, 1); ?>K</div>
                                <div class="kpi-trend"><i class="bi bi-bar-chart-fill me-1"></i>Per quotation</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-bar-chart-fill"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <a href="crm.php" class="text-decoration-none">
                    <div class="card kpi-card kpi-gold h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Win Rate</div>
                                <div class="kpi-value"><?php echo $kpi['closing_pct']; ?>%</div>
                                <div class="kpi-trend"><i class="bi bi-bullseye me-1"></i>Close ratio</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-bullseye"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <a href="pipeline.php" class="text-decoration-none">
                    <div class="card kpi-card kpi-pink h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Opportunities</div>
                                <div class="kpi-value counter"><?php echo $kpi['total_opportunities']; ?></div>
                                <div class="kpi-trend"><i class="bi bi-kanban-fill me-1"></i>In pipeline</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-kanban-fill"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <a href="crm.php" class="text-decoration-none">
                    <div class="card kpi-card kpi-dark h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Avg Sales Cycle</div>
                                <div class="kpi-value"><?php echo $kpi['avg_sales_cycle_days']; ?>d</div>
                                <div class="kpi-trend"><i class="bi bi-calendar-range me-1"></i>Days to close</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-calendar-range"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($hasCrmColumns): ?>
        <!-- Revenue Analytics -->
        <div class="section-title"><i class="bi bi-bar-chart-line-fill"></i> Revenue Analytics</div>
        <div class="row g-3 mb-4">
            <div class="col-lg-6">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center pt-3 px-3">
                        <div class="fw-bold"><i class="bi bi-bar-chart-fill text-primary me-2"></i>My Revenue</div>
                        <div class="text-muted small">Expected vs Won</div>
                    </div>
                    <div class="card-body">
                        <div style="height: 250px;">
                            <canvas id="revenueChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center pt-3 px-3">
                        <div class="fw-bold"><i class="bi bi-funnel-fill text-danger me-2"></i>My Sales Funnel</div>
                        <div class="text-muted small">Stage Distribution</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Stage</th>
                                        <th class="text-end">Count</th>
                                        <th class="text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $orderedStages = ['New', 'Lead', 'Follow up', 'Demo', 'Won', 'Lost', 'Hold'];
                                    foreach ($orderedStages as $st):
                                        $count = $stageCounts[$st] ?? 0;
                                    ?>
                                        <tr>
                                            <td>
                                                <span class="badge <?php 
                                                    $stageBadgeClass = [
                                                        'Won' => 'bg-success',
                                                        'Lost' => 'bg-danger',
                                                        'Lead' => 'bg-secondary',
                                                        'New' => 'bg-primary',
                                                        'Demo' => 'bg-warning text-dark',
                                                        'Follow up' => 'bg-info',
                                                        'Hold' => 'bg-dark text-white'
                                                    ];
                                                    echo $stageBadgeClass[$st] ?? 'bg-secondary';
                                                ?>"><?php echo $st; ?></span>
                                            </td>
                                            <td class="text-end fw-bold"><?php echo $count; ?></td>
                                            <td class="text-center">
                                                <?php if ($count > 0): ?>
                                                    <button type="button" class="btn btn-xs btn-outline-primary" data-bs-toggle="modal" data-bs-target="#stageQuotationsModal" data-stage="<?php echo htmlspecialchars($st); ?>">
                                                        <i class="bi bi-pencil-square"></i> Update
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-muted small">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr class="table-light">
                                        <td class="fw-bold">Total</td>
                                        <td class="text-end fw-bold text-primary"><?php echo array_sum($stageCounts); ?></td>
                                        <td></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Accounts -->
        <div class="section-title"><i class="bi bi-star-fill"></i> Top Accounts &amp; Status</div>
        <div class="row g-3 mb-4">
            <div class="col-lg-7">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center pt-3 px-3">
                        <div class="fw-bold"><i class="bi bi-star-fill text-warning me-2"></i>My Top Accounts</div>
                        <div class="text-muted small">By Won Revenue</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Account</th>
                                        <th class="text-end">Won Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($topAccounts)): ?>
                                        <tr><td colspan="2" class="text-center text-muted py-3">No account data yet</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($topAccounts as $acc): ?>
                                            <tr>
                                                <td class="fw-semibold"><?php echo htmlspecialchars($acc['customer_name']); ?></td>
                                                <td class="text-end fw-bold text-success">₹ <?php echo number_format($acc['won_amount'], 0); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center pt-3 px-3">
                        <div class="fw-bold"><i class="bi bi-pie-chart-fill text-primary me-2"></i>My Status</div>
                    </div>
                    <div class="card-body">
                        <div style="height: 250px;">
                            <canvas id="statusChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Growth Chart -->
        <div class="section-title"><i class="bi bi-graph-up-arrow"></i> 6-Month Growth Trend</div>
        <div class="row g-3 mb-4">
            <div class="col-12">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center pt-3 px-3">
                        <div class="fw-bold"><i class="bi bi-graph-up-arrow text-success me-2"></i>My 6-Month Growth</div>
                    </div>
                    <div class="card-body">
                        <div style="height: 250px;">
                            <canvas id="trendChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Recent Quotations -->
        <div class="section-title mt-2"><i class="bi bi-clock-history"></i> Recent Quotations</div>
        <div class="row mt-2">
            <div class="col-12">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <span class="fw-bold"><i class="bi bi-file-earmark-text-fill text-primary me-2"></i>My Recent Quotations</span>
                        <a href="history.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Quotation No</th>
                                        <th>Customer</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                        <th>Amount</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recentQuotations)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-4 text-muted">No quotations found.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($recentQuotations as $q): ?>
                                            <tr>
                                                <td class="fw-semibold"><?php echo htmlspecialchars($q['quotation_no']); ?></td>
                                                <td>
                                                    <?php 
                                                    $display_company = ($q['customer_company_name'] ?? '') ?: (($q['partner_name'] ?? '') ?: ($q['customer_name'] ?? ''));
                                                    echo htmlspecialchars($display_company); 
                                                    ?>
                                                    <?php if (($q['customer_company_name'] ?? '') || ($q['partner_name'] ?? '')): ?>
                                                        <br><small class="text-muted"><?php echo htmlspecialchars($q['customer_name'] ?? ''); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php $st = $q['crm_stage'] ?? 'Lead'; ?>
                                                    <?php
                                                    $stageClass = [
                                                        'Won' => 'bg-success',
                                                        'Lost' => 'bg-danger',
                                                        'Lead' => 'bg-secondary',
                                                        'New' => 'bg-primary',
                                                        'Demo' => 'bg-warning text-dark',
                                                        'Follow up' => 'bg-info',
                                                        'Hold' => 'bg-dark text-white'
                                                    ];
                                                    $badgeClass = $stageClass[$st] ?? 'bg-secondary';
                                                    ?>
                                                    <span class="badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars($st); ?></span>
                                                </td>
                                                <td><?php echo date('d M Y', strtotime($q['created_at'])); ?></td>
                                                <td class="fw-bold">₹ <?php echo number_format($q['grand_total'], 2); ?></td>
                                                <td>
                                                    <a href="view_quotation.php?id=<?php echo $q['id']; ?>" class="btn btn-action btn-outline-primary btn-sm" target="_blank"><i class="bi bi-eye"></i> View</a>
                                                    <a href="edit_quotation.php?id=<?php echo $q['id']; ?>" class="btn btn-action btn-outline-success btn-sm"><i class="bi bi-pencil-square"></i> Edit</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($hasCrmColumns): ?>
        <!-- My CRM Pipeline -->
        <div class="section-title mt-3"><i class="bi bi-kanban-fill"></i> My CRM Pipeline</div>
        <div class="row mt-2">
            <div class="col-12">
                <div class="card shadow-sm border-0" id="crm">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <span class="fw-bold"><i class="bi bi-diagram-3-fill text-purple me-2" style="color:#8b5cf6;"></i>Personal Pipeline</span>
                        <div class="text-muted small">Last <?php echo count($myPipelines); ?> records</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle table-sm crm-table">
                                <thead class="table-light">
                                    <tr>
                                        <th>Company Name</th>
                                        <th>Contact Name</th>
                                        <th>Contact Email</th>
                                        <th>Stage</th>
                                        <th class="text-end">Value</th>
                                        <th class="text-end">Probability</th>
                                        <th class="text-end">Expected Revenue</th>
                                        <th>Creation Date</th>
                                        <th>Expected Close</th>
                                        <th>Progress</th>
                                        <th>Last Interacted</th>
                                        <th>Next Step</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($myPipelines)): ?>
                                        <tr>
                                            <td colspan="13" class="text-center text-muted py-4">No pipeline data found. Create quotations to see them here.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($myPipelines as $p): ?>
                                            <?php
                                            $prob = isset($p['probability']) ? intval($p['probability']) : 0;
                                            if ($prob < 0) $prob = 0;
                                            if ($prob > 100) $prob = 100;
                                            $stage = $p['crm_stage'] ?? 'Lead';
                                            $value = floatval($p['grand_total'] ?? 0);
                                            $expected = ($value * $prob) / 100.0;
                                            $createdDate = !empty($p['created_at']) ? date('d-M-Y', strtotime($p['created_at'])) : '';
                                            $expectedClose = !empty($p['expected_close_date']) ? date('d-M-Y', strtotime($p['expected_close_date'])) : '';
                                            $lastInteracted = !empty($p['last_interacted_at']) ? date('d-M-Y', strtotime($p['last_interacted_at'])) : '';

                                            $stageClass = [
                                                'Won' => 'bg-success',
                                                'Lost' => 'bg-danger',
                                                'Lead' => 'bg-secondary',
                                                'New' => 'bg-primary',
                                                'Demo' => 'bg-warning text-dark',
                                                'Follow up' => 'bg-info',
                                                'Hold' => 'bg-dark text-white'
                                            ];
                                            $badgeClass = $stageClass[$stage] ?? 'bg-secondary';
                                            ?>
                                            <?php
                                            // Use customer_company_name or partner_name for Company Name column
                                            $companyName = '';
                                            if (!empty($p['customer_company_name'])) {
                                                $companyName = $p['customer_company_name'];
                                            } elseif (!empty($p['partner_name'])) {
                                                $companyName = $p['partner_name'];
                                            } elseif (!empty($p['customer_name'])) {
                                                $companyName = $p['customer_name'];
                                            }
                                            ?>
                                            <tr>
                                                <td class="fw-semibold"><?php echo htmlspecialchars($companyName); ?></td>
                                                <td><?php echo htmlspecialchars($p['contact_name'] ?? ''); ?></td>
                                                <td><?php echo htmlspecialchars($p['contact_email'] ?? ''); ?></td>
                                                <td><span class="badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars($stage); ?></span></td>
                                                <td class="text-end">₹ <?php echo number_format($value, 0); ?></td>
                                                <td class="text-end"><?php echo $prob; ?>%</td>
                                                <td class="text-end fw-semibold">₹ <?php echo number_format($expected, 0); ?></td>
                                                <td><?php echo $createdDate; ?></td>
                                                <td><?php echo $expectedClose; ?></td>
                                                <td>
                                                    <div class="progress" style="height: 8px; width: 90px;">
                                                        <div class="progress-bar" style="width: <?php echo $prob; ?>%"></div>
                                                    </div>
                                                </td>
                                                <td><?php echo $lastInteracted; ?></td>
                                                <td class="text-muted small"><?php echo htmlspecialchars($p['next_step'] ?? ''); ?></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#crmEditModal" data-quotation-id="<?php echo intval($p['id']); ?>" data-customer-name="<?php echo htmlspecialchars($p['customer_name'] ?? ''); ?>" data-partner-name="<?php echo htmlspecialchars($p['partner_name'] ?? ''); ?>" data-crm-stage="<?php echo htmlspecialchars($stage); ?>" data-probability="<?php echo htmlspecialchars($prob); ?>" data-expected-close-date="<?php echo htmlspecialchars($p['expected_close_date'] ?? ''); ?>" data-last-interacted-at="<?php echo htmlspecialchars($p['last_interacted_at'] ?? ''); ?>" data-next-step="<?php echo htmlspecialchars($p['next_step'] ?? ''); ?>" data-contact-name="<?php echo htmlspecialchars($p['contact_name'] ?? ''); ?>" data-contact-email="<?php echo htmlspecialchars($p['contact_email'] ?? ''); ?>">Edit</button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Stage Quotations Modal -->
        <div class="modal fade" id="stageQuotationsModal" tabindex="-1" aria-labelledby="stageQuotationsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="stageQuotationsModalLabel">Update Stage: <span id="modalStageName"></span></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Quotation</th>
                                        <th>Customer</th>
                                        <th>Amount</th>
                                        <th>Current Stage</th>
                                        <th>Update To</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="stageQuotationsTableBody">
                                    <!-- Populated by JavaScript -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- CRM Edit Modal -->
        <div class="modal fade" id="crmEditModal" tabindex="-1" aria-labelledby="crmEditModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <form method="POST" action="update_crm.php">
                        <div class="modal-header">
                            <h5 class="modal-title" id="crmEditModalLabel">Edit CRM</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            <input type="hidden" name="quotation_id" id="crmQuotationId" value="">

                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label small">Stage</label>
                                    <select class="form-select" name="crm_stage" id="crmStage">
                                        <option value="New">New</option>
                                        <option value="Lead">Lead</option>
                                        <option value="Follow up">Follow up</option>
                                        <option value="Demo">Demo</option>
                                        <option value="Won">Won</option>
                                        <option value="Lost">Lost</option>
                                        <option value="Hold">Hold</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Probability (%)</label>
                                    <input type="number" min="0" max="100" class="form-control" name="probability" id="crmProbability" value="0">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Expected Close Date</label>
                                    <input type="date" class="form-control" name="expected_close_date" id="crmExpectedCloseDate" value="">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label small">Customer Name</label>
                                    <input type="text" class="form-control" name="customer_name" id="crmCustomerName" value="">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small">Partner Name</label>
                                    <input type="text" class="form-control" name="partner_name" id="crmPartnerName" value="">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label small">Last interacted</label>
                                    <input type="datetime-local" class="form-control" name="last_interacted_at" id="crmLastInteractedAt" value="">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small">Next step</label>
                                    <input type="text" class="form-control" name="next_step" id="crmNextStep" value="">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label small">Contact name</label>
                                    <input type="text" class="form-control" name="contact_name" id="crmContactName" value="">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small">Contact email</label>
                                    <input type="email" class="form-control" name="contact_email" id="crmContactEmail" value="">
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Save</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Clients & Partners CRM Section -->
        <?php if ($hasCrmClientColumns): ?>
        <div class="section-title mt-3"><i class="bi bi-people-fill"></i> Clients &amp; Partners</div>
        <div class="row mt-2" id="crm-clients">
            <div class="col-12">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <span class="fw-bold"><i class="bi bi-people-fill text-primary me-2"></i>My Clients &amp; Partners</span>
                        <a href="clients.php" class="btn btn-sm btn-outline-primary">Manage All</a>
                    </div>
                    <div class="card-body">
                        <!-- Tabs -->
                        <ul class="nav nav-tabs mb-3" id="crmClientTabs">
                            <li class="nav-item">
                                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-customers">
                                    <i class="bi bi-person-fill me-1"></i> Customers (<?php echo count($myCustomers); ?>)
                                </button>
                            </li>
                            <li class="nav-item">
                                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-partners">
                                    <i class="bi bi-building me-1"></i> Partners (<?php echo count($myPartners); ?>)
                                </button>
                            </li>
                        </ul>
                        <div class="tab-content">
                            <!-- Customers Tab -->
                            <div class="tab-pane fade show active" id="tab-customers">
                                <div class="mb-2">
                                    <input type="text" class="form-control form-control-sm" id="customerSearch" placeholder="Search by name, company, phone, lead...">
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-hover table-sm align-middle crm-table" id="customerTable">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Name</th>
                                                <th>Company</th>
                                                <th>Phone</th>
                                                <th>Alt Phone</th>
                                                <th>Email</th>
                                                <th>Lead Source</th>
                                                <th>Product Phase</th>
                                                <th>Status</th>
                                                <th>Follow-up</th>
                                                <th>Next Action</th>
                                                <th>Last Contacted</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($myCustomers)): ?>
                                                <tr><td colspan="11" class="text-center text-muted py-3">No customers yet. <a href="clients.php">Add one</a>.</td></tr>
                                            <?php else: ?>
                                                <?php foreach ($myCustomers as $c): ?>
                                                    <tr>
                                                        <td class="fw-semibold"><?php echo htmlspecialchars($c['name']); ?></td>
                                                        <td><?php echo htmlspecialchars($c['company_name'] ?? ''); ?></td>
                                                        <td><?php echo htmlspecialchars($c['phone'] ?? ''); ?></td>
                                                        <td><?php echo htmlspecialchars($c['alt_phone'] ?? ''); ?></td>
                                                        <td><?php echo htmlspecialchars($c['email'] ?? ''); ?></td>
                                                        <td><?php echo htmlspecialchars($c['lead_source'] ?? ''); ?></td>
                                                        <td><?php echo htmlspecialchars($c['product_phase'] ?? ''); ?></td>
                                                        <td>
                                                            <?php $st = $c['status'] ?? ''; ?>
                                                            <?php if ($st): ?>
                                                                <span class="badge <?php echo $st === 'approved' ? 'bg-success' : ($st === 'rejected' ? 'bg-danger' : ($st === 'followup required' ? 'bg-warning text-dark' : 'bg-secondary')); ?>">
                                                                    <?php echo ucfirst($st); ?>
                                                                </span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td><?php echo !empty($c['follow_up_date']) ? date('d M Y', strtotime($c['follow_up_date'])) : ''; ?></td>
                                                        <td class="text-muted small"><?php echo htmlspecialchars($c['next_action'] ?? ''); ?></td>
                                                        <td><?php echo !empty($c['last_contacted_date']) ? date('d M Y', strtotime($c['last_contacted_date'])) : ''; ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <!-- Partners Tab -->
                            <div class="tab-pane fade" id="tab-partners">
                                <div class="mb-2">
                                    <input type="text" class="form-control form-control-sm" id="partnerSearch" placeholder="Search by name, company, phone, lead...">
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-hover table-sm align-middle crm-table" id="partnerTable">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Name</th>
                                                <th>Company</th>
                                                <th>Phone</th>
                                                <th>Alt Phone</th>
                                                <th>Email</th>
                                                <th>Lead Source</th>
                                                <th>Product Phase</th>
                                                <th>Status</th>
                                                <th>Follow-up</th>
                                                <th>Next Action</th>
                                                <th>Last Contacted</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($myPartners)): ?>
                                                <tr><td colspan="11" class="text-center text-muted py-3">No partners yet. <a href="clients.php">Add one</a>.</td></tr>
                                            <?php else: ?>
                                                <?php foreach ($myPartners as $p): ?>
                                                    <tr>
                                                        <td class="fw-semibold"><?php echo htmlspecialchars($p['name']); ?></td>
                                                        <td><?php echo htmlspecialchars($p['company_name'] ?? ''); ?></td>
                                                        <td><?php echo htmlspecialchars($p['phone'] ?? ''); ?></td>
                                                        <td><?php echo htmlspecialchars($p['alt_phone'] ?? ''); ?></td>
                                                        <td><?php echo htmlspecialchars($p['email'] ?? ''); ?></td>
                                                        <td><?php echo htmlspecialchars($p['lead_source'] ?? ''); ?></td>
                                                        <td><?php echo htmlspecialchars($p['product_phase'] ?? ''); ?></td>
                                                        <td>
                                                            <?php $st = $p['status'] ?? ''; ?>
                                                            <?php if ($st): ?>
                                                                <span class="badge <?php echo $st === 'approved' ? 'bg-success' : ($st === 'rejected' ? 'bg-danger' : ($st === 'followup required' ? 'bg-warning text-dark' : 'bg-secondary')); ?>">
                                                                    <?php echo ucfirst($st); ?>
                                                                </span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td><?php echo !empty($p['follow_up_date']) ? date('d M Y', strtotime($p['follow_up_date'])) : ''; ?></td>
                                                        <td class="text-muted small"><?php echo htmlspecialchars($p['next_action'] ?? ''); ?></td>
                                                        <td><?php echo !empty($p['last_contacted_date']) ? date('d M Y', strtotime($p['last_contacted_date'])) : ''; ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
    <script>
        (function () {
            const trendLabels = <?php echo json_encode($trendLabels); ?>;
            const trendCounts = <?php echo json_encode($trendCounts); ?>;
            const trendTotals = <?php echo json_encode($trendTotals); ?>;

            <?php if ($hasCrmColumns): ?>
            const modal = document.getElementById('crmEditModal');
            if (modal) {
                modal.addEventListener('show.bs.modal', function (event) {
                    const button = event.relatedTarget;
                    if (!button) return;

                    const qid = button.getAttribute('data-quotation-id') || '';
                    const customerName = button.getAttribute('data-customer-name') || '';
                    const partnerName = button.getAttribute('data-partner-name') || '';
                    const stage = button.getAttribute('data-crm-stage') || 'Lead';
                    const prob = button.getAttribute('data-probability') || '0';
                    const expectedClose = button.getAttribute('data-expected-close-date') || '';
                    const lastInteracted = button.getAttribute('data-last-interacted-at') || '';
                    const nextStep = button.getAttribute('data-next-step') || '';
                    const contactName = button.getAttribute('data-contact-name') || '';
                    const contactEmail = button.getAttribute('data-contact-email') || '';

                    modal.querySelector('#crmQuotationId').value = qid;
                    modal.querySelector('#crmCustomerName').value = customerName;
                    modal.querySelector('#crmPartnerName').value = partnerName;
                    modal.querySelector('#crmStage').value = stage;

                    const toDatetimeLocal = function (s) {
                        if (!s) return '';
                        const d = new Date(s.replace(' ', 'T'));
                        if (isNaN(d.getTime())) return '';
                        const pad = (n) => String(n).padStart(2, '0');
                        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
                    };

                    const qidEl = document.getElementById('crmQuotationId');
                    if (qidEl) qidEl.value = qid;
                    const stageEl = document.getElementById('crmStage');
                    if (stageEl) stageEl.value = stage;
                    const probEl = document.getElementById('crmProbability');
                    if (probEl) probEl.value = prob;
                    const expEl = document.getElementById('crmExpectedCloseDate');
                    if (expEl) expEl.value = expectedClose;
                    const lastEl = document.getElementById('crmLastInteractedAt');
                    if (lastEl) lastEl.value = toDatetimeLocal(lastInteracted);
                    const nextEl = document.getElementById('crmNextStep');
                    if (nextEl) nextEl.value = nextStep;
                    const cnEl = document.getElementById('crmContactName');
                    if (cnEl) cnEl.value = contactName;
                    const ceEl = document.getElementById('crmContactEmail');
                    if (ceEl) ceEl.value = contactEmail;
                });
            }

            // Stage Quotations Modal
            const stageModal = document.getElementById('stageQuotationsModal');
            if (stageModal) {
                stageModal.addEventListener('show.bs.modal', function (event) {
                    const button = event.relatedTarget;
                    if (!button) return;
                    const stage = button.getAttribute('data-stage') || '';
                    document.getElementById('modalStageName').textContent = stage;
                    
                    // Filter and display quotations for this stage
                    const tbody = document.getElementById('stageQuotationsTableBody');
                    tbody.innerHTML = '';
                    
                    <?php
                    // Create a JavaScript array of all pipelines
                    $allPipelinesJs = [];
                    if (!empty($myPipelines)) {
                        foreach ($myPipelines as $p) {
                            $allPipelinesJs[] = [
                                'id' => $p['id'],
                                'quotation_no' => $p['quotation_no'],
                                'customer_name' => $p['customer_name'] ?? '',
                                'grand_total' => floatval($p['grand_total'] ?? 0),
                                'crm_stage' => $p['crm_stage'] ?? 'Lead',
                                'contact_name' => $p['contact_name'] ?? '',
                                'contact_email' => $p['contact_email'] ?? ''
                            ];
                        }
                    }
                    ?>
                    const allPipelines = <?php echo json_encode($allPipelinesJs); ?>;
                    const stagePipelines = allPipelines.filter(p => p.crm_stage === stage);
                    
                    const stages = ['New', 'Lead', 'Follow up', 'Demo', 'Won', 'Lost', 'Hold'];
                    
                    if (stagePipelines.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">No quotations in this stage</td></tr>';
                    } else {
                        stagePipelines.forEach(function(p) {
                            const row = document.createElement('tr');
                            row.innerHTML = `
                                <td class="fw-semibold">${p.quotation_no}</td>
                                <td>${p.customer_name}<br><small class="text-muted">${p.contact_name}</small></td>
                                <td class="text-end">₹ ${p.grand_total.toLocaleString('en-IN', {minimumFractionDigits: 2})}</td>
                                <td><span class="badge bg-secondary">${p.crm_stage}</span></td>
                                <td>
                                    <select class="form-select form-select-sm stage-update-select" data-quotation-id="${p.id}">
                                        ${stages.map(s => `<option value="${s}" ${s === p.crm_stage ? 'selected' : ''}>${s}</option>`).join('')}
                                    </select>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-success save-stage-btn" data-quotation-id="${p.id}">Update</button>
                                </td>
                            `;
                            tbody.appendChild(row);
                        });
                        
                        // Add event listeners for save buttons
                        tbody.querySelectorAll('.save-stage-btn').forEach(function(btn) {
                            btn.addEventListener('click', function() {
                                const qid = this.getAttribute('data-quotation-id');
                                const select = tbody.querySelector(`.stage-update-select[data-quotation-id="${qid}"]`);
                                const newStage = select.value;
                                
                                // Submit update via form
                                const form = document.createElement('form');
                                form.method = 'POST';
                                form.action = 'update_crm.php';
                                form.innerHTML = `
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                    <input type="hidden" name="quotation_id" value="${qid}">
                                    <input type="hidden" name="crm_stage" value="${newStage}">
                                    <input type="hidden" name="probability" value="${newStage === 'Won' ? '100' : (newStage === 'Lost' ? '0' : '50')}">
                                `;
                                document.body.appendChild(form);
                                form.submit();
                            });
                        });
                    }
                });
            }

            // Revenue Chart
            const revenueCtx = document.getElementById('revenueChart');
            if (revenueCtx) {
                new Chart(revenueCtx, {
                    type: 'bar',
                    data: {
                        labels: ['Expected', 'Won'],
                        datasets: [{
                            label: 'Revenue (₹)',
                            data: [
                                <?php echo json_encode(floatval($kpi['expected'])); ?>,
                                <?php echo json_encode(floatval($kpi['won'])); ?>
                            ],
                            backgroundColor: ['#6366f1', '#10b981'],
                            borderRadius: 8,
                            barThickness: 40
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: { callback: v => '₹' + (v >= 1000 ? (v / 1000) + 'K' : v) }
                            }
                        }
                    }
                });
            }
            <?php endif; ?>

            <?php if ($hasCrmColumns): ?>
            // Status Chart
            const statusLabels = ['New', 'Lead', 'Follow up', 'Demo', 'Won', 'Lost', 'Hold'];
            const statusData = [
                <?php echo intval($counts['New']); ?>,
                <?php echo intval($counts['Lead']); ?>,
                <?php echo intval($counts['Follow up']); ?>,
                <?php echo intval($counts['Demo']); ?>,
                <?php echo intval($counts['Won']); ?>,
                <?php echo intval($counts['Lost']); ?>,
                <?php echo intval($counts['Hold']); ?>
            ];

            const statusCtx = document.getElementById('statusChart');
            if (statusCtx) {
                new Chart(statusCtx, {
                    type: 'doughnut',
                    data: {
                        labels: statusLabels,
                        datasets: [{
                            data: statusData,
                            backgroundColor: ['#0d6efd', '#6366f1', '#06b6d4', '#8b5cf6', '#10b981', '#ef4444', '#f59e0b'],
                            hoverOffset: 15,
                            borderRadius: 6,
                            borderWidth: 2,
                            borderColor: document.documentElement.getAttribute('data-theme') === 'dark' ? '#1e293b' : '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { padding: 20, usePointStyle: true, boxWidth: 8 }
                            }
                        },
                        cutout: '75%'
                    }
                });
            }
            <?php endif; ?>

            // Trend Chart
            const trendCtx = document.getElementById('trendChart');
            if (trendCtx) {
                new Chart(trendCtx, {
                    data: {
                        labels: trendLabels,
                        datasets: [
                            {
                                type: 'bar',
                                label: 'Amount (₹)',
                                data: trendTotals,
                                yAxisID: 'y',
                                backgroundColor: 'rgba(99, 102, 241, 0.25)',
                                borderColor: '#6366f1',
                                borderWidth: 2,
                                borderRadius: 8,
                                barThickness: 25
                            },
                            {
                                type: 'line',
                                label: 'Quotations',
                                data: trendCounts,
                                yAxisID: 'y1',
                                borderColor: '#ec4899',
                                backgroundColor: 'rgba(236, 72, 153, 0.1)',
                                tension: 0.45,
                                fill: true,
                                pointRadius: 4,
                                pointBackgroundColor: '#ec4899',
                                pointBorderColor: '#fff',
                                pointBorderWidth: 2,
                                pointHoverRadius: 7
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top',
                                align: 'end',
                                labels: { usePointStyle: true, boxWidth: 8 }
                            }
                        },
                        scales: {
                            y: {
                                position: 'left',
                                ticks: { callback: function (v) { return '₹ ' + v; } }
                            },
                            y1: {
                                position: 'right',
                                grid: { drawOnChartArea: false },
                                ticks: { precision: 0 }
                            }
                        }
                    }
                });
            }

            // Live clock + auto-refresh countdown
            let refreshCountdown = 300;
            const countdownEl = document.getElementById('refresh-countdown');

            function startClock() {
                const liveDate = document.getElementById('live-datetime');
                if (!liveDate) return;

                setInterval(() => {
                    const d = new Date();
                    const days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

                    let h = d.getHours();
                    const m = d.getMinutes().toString().padStart(2, '0');
                    const s = d.getSeconds().toString().padStart(2, '0');
                    const ampm = h >= 12 ? 'PM' : 'AM';
                    h = h % 12;
                    h = h ? h : 12;
                    const hr = h.toString().padStart(2, '0');

                    liveDate.textContent = `${days[d.getDay()]}, ${d.getDate().toString().padStart(2, '0')} ${months[d.getMonth()]} ${d.getFullYear()} ${hr}:${m}:${s} ${ampm}`;

                    // auto-refresh countdown
                    refreshCountdown--;
                    if (countdownEl) countdownEl.textContent = refreshCountdown;
                    if (refreshCountdown <= 0) {
                        window.location.reload();
                    }
                }, 1000);
            }

            startClock();

            // Clients & Partners Live Search
            function setupTableSearch(inputId, tableId) {
                const input = document.getElementById(inputId);
                const table = document.getElementById(tableId);
                if (!input || !table) return;
                input.addEventListener('keyup', function () {
                    const q = this.value.toLowerCase();
                    table.querySelectorAll('tbody tr').forEach(function (row) {
                        row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
                    });
                });
            }
            setupTableSearch('customerSearch', 'customerTable');
            setupTableSearch('partnerSearch', 'partnerTable');
        })();
    </script>
</body>

</html>
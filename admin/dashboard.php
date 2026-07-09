<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_once '../models/Setting.php';
require_once '../models/Product.php';
require_once '../models/SalesPerson.php';
require_once '../models/Customer.php';
require_once '../models/Partner.php';
require_login();
require_admin();

$quotationModel = new Quotation($pdo);
$settingModel = new Setting($pdo);
$productModel = new Product($pdo);
$salesPersonModel = new SalesPerson($pdo);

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
        case 'Won':
            return 'bg-success';
        case 'Lost':
            return 'bg-danger';
        case 'On Hold':
            return 'bg-warning text-dark';
        case 'Follow-up':
            return 'bg-info text-dark';
        case 'Demo':
            return 'bg-purple text-white';
        case 'New':
        default:
            return 'bg-primary';
    }
}

// --- Column Detection Start ---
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

$kpi = [
    'won' => 0.0,
    'expected' => 0.0,
    'avg_value' => 0.0,
    'won_count' => 0,
    'total_opportunities' => 0,
    'avg_sales_cycle_days' => 0,
    'most_sold_rep' => '-',
    'team_closing_pct' => 0
];

$closingByRep = [];
$expectedByRep = [];
$wonByRep = [];
$targetByRep = [];
$stageCounts = [];
$topAccounts = [];

if ($hasCrmColumns) {
    // Stage counts for funnel
    $stageStmt = $pdo->query("SELECT COALESCE(NULLIF(crm_stage, ''), 'Lead') AS st, COUNT(*) AS c FROM quotations GROUP BY COALESCE(NULLIF(crm_stage, ''), 'Lead')");
    $stageData = $stageStmt->fetchAll();
    foreach ($stageData as $r) {
        $stageCounts[$r['st']] = intval($r['c']);
    }

    // Main CRM KPIs
    $kpiStmt = $pdo->query(
        "SELECT 
            SUM(CASE WHEN crm_stage = 'Won' THEN grand_total ELSE 0 END) AS won_amount,
            SUM(grand_total * (LEAST(GREATEST(COALESCE(probability,0),0),100) / 100)) AS expected_amount,
            AVG(grand_total) AS avg_value,
            SUM(CASE WHEN crm_stage = 'Won' THEN 1 ELSE 0 END) AS won_count,
            COUNT(*) AS total_count,
            AVG(CASE WHEN crm_stage = 'Won' AND expected_close_date IS NOT NULL THEN DATEDIFF(expected_close_date, DATE(created_at)) ELSE NULL END) AS avg_cycle
        FROM quotations"
    );
    $row = $kpiStmt->fetch();

    $kpi['won'] = floatval($row['won_amount'] ?? 0);
    $kpi['expected'] = floatval($row['expected_amount'] ?? 0);
    $kpi['avg_value'] = floatval($row['avg_value'] ?? 0);
    $kpi['won_count'] = intval($row['won_count'] ?? 0);
    $kpi['total_opportunities'] = intval($row['total_count'] ?? 0);
    $kpi['avg_sales_cycle_days'] = intval(round(floatval($row['avg_cycle'] ?? 0)));
    $kpi['team_closing_pct'] = $kpi['total_opportunities'] > 0 ? round(($kpi['won_count'] / $kpi['total_opportunities']) * 100) : 0;

    // Rep performance
    $repStmt = $pdo->query(
        "SELECT 
            COALESCE(s.name, 'Unassigned') AS rep,
            COUNT(*) AS total,
            SUM(CASE WHEN q.crm_stage = 'Won' THEN 1 ELSE 0 END) AS won_count,
            SUM(CASE WHEN q.crm_stage = 'Won' THEN q.grand_total ELSE 0 END) AS won_amount,
            SUM(q.grand_total * (LEAST(GREATEST(COALESCE(q.probability,0),0),100) / 100)) AS expected_amount,
            MAX(COALESCE(s.target_amount, 0)) AS target_amount
        FROM quotations q
        LEFT JOIN sales_persons s ON q.sales_person_id = s.id
        GROUP BY COALESCE(s.name, 'Unassigned')
        ORDER BY won_amount DESC"
    );
    $repData = $repStmt->fetchAll();
    foreach ($repData as $r) {
        $rep = $r['rep'];
        if ($kpi['most_sold_rep'] === '-' || $r['won_amount'] > ($wonByRep[$kpi['most_sold_rep']] ?? 0)) {
             $kpi['most_sold_rep'] = $rep;
        }
        $closingByRep[$rep] = (intval($r['total']) > 0) ? round((intval($r['won_count']) / intval($r['total'])) * 100) : 0;
        $expectedByRep[$rep] = floatval($r['expected_amount'] ?? 0);
        $wonByRep[$rep] = floatval($r['won_amount'] ?? 0);
        $targetByRep[$rep] = floatval($r['target_amount'] ?? 0);
    }

    // Top accounts
    $accStmt = $pdo->query("SELECT customer_name, SUM(CASE WHEN crm_stage='Won' THEN grand_total ELSE 0 END) AS won_amount FROM quotations GROUP BY customer_name ORDER BY won_amount DESC LIMIT 5");
    $topAccounts = $accStmt->fetchAll();
}

function analytics_stage_order($stage) {
    $map = ['Lead'=>1, 'Contacted'=>2, 'Qualified'=>3, 'Proposal made'=>4, 'Won'=>5, 'Lost'=>6, 'Fridge'=>7];
    return $map[$stage] ?? 99;
}
// --- CRM Analytics Logic Merge End ---

// Fetch original totals if not already fetched via CRM logic
$stmt = $pdo->query("SELECT COUNT(*) FROM quotations");
$totalQuotations = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'sales'");
$totalSalesUsers = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM products");
$totalProducts = $stmt->fetchColumn();

// Calculate total revenue (sum of all quotation amounts)
$stmt = $pdo->query("SELECT COALESCE(SUM(grand_total), 0) FROM quotations");
$totalRevenue = floatval($stmt->fetchColumn());

// Distributor Tracker stats
$distStats = ['total' => 0, 'done' => 0, 'promising' => 0, 'cases' => 0, 'distributors' => 0];
try {
    $r = $pdo->query("SELECT COUNT(*) AS total,
        SUM(meeting_done='Yes') AS done,
        SUM(promising='Yes') AS promising,
        SUM(case_identified='Yes') AS cases,
        COUNT(DISTINCT distributor_user_id) AS distributors
        FROM distributor_meetings")->fetch();
    if ($r) {
        $distStats = ['total' => intval($r['total']), 'done' => intval($r['done']),
            'promising' => intval($r['promising']), 'cases' => intval($r['cases']),
            'distributors' => intval($r['distributors'])];
    }
} catch (Exception $e) {}

// Status counts (existing status pipeline)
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

// Monthly trend (existing)
$trendStmt = $pdo->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c, SUM(grand_total) AS total FROM quotations GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY ym DESC LIMIT 6");
$trendRows = array_reverse($trendStmt->fetchAll());
$trendLabels = []; $trendCounts = []; $trendTotals = [];
foreach ($trendRows as $r) {
    $trendLabels[] = $r['ym'];
    $trendCounts[] = intval($r['c']);
    $trendTotals[] = floatval($r['total'] ?? 0);
}

// Recent quotations (existing)
$recentQuotations = array_slice($quotationModel->getAll(), 0, 5);

// All Clients & Partners for admin
$hasCrmClientColumns = false;
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM customers LIKE 'lead_source'");
    $hasCrmClientColumns = (bool) $colStmt->fetch();
} catch (Exception $e) { $hasCrmClientColumns = false; }

$allCustomers = [];
$allPartners = [];
if ($hasCrmClientColumns) {
    $allCustomers = $pdo->query("SELECT * FROM customers ORDER BY name ASC LIMIT 300")->fetchAll();
    $allPartners = $pdo->query("SELECT * FROM partners ORDER BY name ASC LIMIT 300")->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard |
        <?php echo APP_NAME; ?>
    </title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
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

        /* ── KPI CARDS ── */
        .kpi-card {
            border: none !important;
            border-radius: 16px !important;
            padding: 20px !important;
            position: relative;
            overflow: hidden;
            transition: transform .25s ease, box-shadow .25s ease;
            cursor: pointer;
        }
        .kpi-card:hover { transform: translateY(-5px); box-shadow: 0 16px 40px rgba(0,0,0,.18) !important; }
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
        .kpi-card .kpi-label { font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.6px; opacity:.85; margin-bottom:4px; }
        .kpi-card .kpi-value { font-size:1.6rem; font-weight:800; line-height:1; letter-spacing:-1px; }
        .kpi-card .kpi-trend { font-size:.72rem; opacity:.8; margin-top:6px; }

        .kpi-blue   { background:linear-gradient(135deg,#6366f1,#4338ca); color:#fff; box-shadow:0 8px 24px rgba(99,102,241,.4); }
        .kpi-green  { background:linear-gradient(135deg,#10b981,#059669); color:#fff; box-shadow:0 8px 24px rgba(16,185,129,.4); }
        .kpi-gold   { background:linear-gradient(135deg,#f59e0b,#d97706); color:#fff; box-shadow:0 8px 24px rgba(245,158,11,.4); }
        .kpi-pink   { background:linear-gradient(135deg,#ec4899,#db2777); color:#fff; box-shadow:0 8px 24px rgba(236,72,153,.4); }
        .kpi-purple { background:linear-gradient(135deg,#8b5cf6,#6d28d9); color:#fff; box-shadow:0 8px 24px rgba(139,92,246,.4); }
        .kpi-cyan   { background:linear-gradient(135deg,#06b6d4,#0284c7); color:#fff; box-shadow:0 8px 24px rgba(6,182,212,.4); }
        .kpi-red    { background:linear-gradient(135deg,#ef4444,#b91c1c); color:#fff; box-shadow:0 8px 24px rgba(239,68,68,.4); }
        .kpi-dark   { background:linear-gradient(135deg,#1e293b,#0f172a); color:#fff; box-shadow:0 8px 24px rgba(15,23,42,.5); }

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

        /* ── SECTION TITLES ── */
        .section-title {
            font-size:.75rem; font-weight:800; text-transform:uppercase; letter-spacing:1px;
            color:#6366f1; display:flex; align-items:center; gap:8px; margin-bottom:14px;
        }
        .section-title::after {
            content:''; flex:1; height:2px;
            background:linear-gradient(to right,rgba(99,102,241,.3),transparent);
            border-radius:2px;
        }

        /* ── PULSE ── */
        @keyframes pulse { 0%,100%{box-shadow:0 0 0 0 rgba(34,197,94,.5);} 50%{box-shadow:0 0 0 6px rgba(34,197,94,0);} }
        .pulse { animation: pulse 2s ease infinite; }

        /* ── TABLE ── */
        .crm-table th, .crm-table td { font-size:.75rem; }
        .table thead th { font-size:.7rem; text-transform:uppercase; letter-spacing:.3px; font-weight:700; }
        .table tbody td { font-size:.8rem; }
        .card-header h5, .card-header .fw-bold { font-size:.9rem; }
        .badge { font-size:.7rem; }

        /* ── STAT COMPAT ── */
        .stat-card { padding:18px; border-radius:14px; }

        /* ── FILTER PILL ── */
        .filter-pill { border-radius: 999px; }
        .filter-pill.active { border-color:rgba(99,102,241,.6) !important; box-shadow:0 6px 18px rgba(99,102,241,.18); }

        /* ── DARK MODE ── */
        [data-theme="dark"] table thead th { background-color:#1e293b !important; color:#fff !important; border-bottom:2px solid #6366f1 !important; }
        [data-theme="dark"] table tbody td { color:#f1f5f9 !important; }
        [data-theme="dark"] .card-body { background-color:rgba(15,23,42,.95) !important; }
        [data-theme="dark"] .text-muted { color:rgba(226,232,240,.9) !important; }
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
            <a class="nav-link" href="crm_pipeline.php"><i class="bi bi-table"></i> Pipeline</a>
            <a class="nav-link disabled text-muted" href="#" onclick="alert('Coming Soon!'); return false;"><i class="bi bi-chat-left-quote"></i> Queries <span class="badge bg-warning text-dark ms-1" style="font-size: 0.6rem;">Soon</span></a>
            <a class="nav-link" href="crm_analytics.php"><i class="bi bi-graph-up"></i> Analytics</a>
            <a class="nav-link" href="products.php"><i class="bi bi-box-seam"></i> Products</a>
            <a class="nav-link" href="quotations.php"><i class="bi bi-file-earmark-text"></i> Sales</a>
            <a class="nav-link" href="users.php"><i class="bi bi-people-fill"></i> Users</a>
            <a class="nav-link" href="clients_partners.php"><i class="bi bi-building"></i> Clients &amp; Partners</a>
            <a class="nav-link" href="distributor_tracker.php"><i class="bi bi-clipboard-data"></i> Distributor Tracker</a>
            <a class="nav-link" href="settings.php"><i class="bi bi-gear"></i> Settings</a>
            <div class="nav-divider"></div>
            <a class="nav-link nav-logout" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>

    <div class="main-content">
        <div class="card dash-hero mb-4">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-4">
                    <div class="d-flex align-items-center gap-3 py-2">
                        <div class="d-flex align-items-center justify-content-center rounded-circle" style="width:64px;height:64px;background:rgba(255,255,255,.18);border:2px solid rgba(255,255,255,.35);flex-shrink:0;">
                            <i class="bi bi-shield-lock-fill" style="font-size:28px;color:#fff;"></i>
                        </div>
                        <div>
                            <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:rgba(255,255,255,.7);margin-bottom:4px;">Super Admin Dashboard</div>
                            <h2 class="fw-bold mb-1" style="color:#fff;font-size:1.4rem;line-height:1.15;">Welcome back, <span style="color:#fde68a;"><?php echo htmlspecialchars($_SESSION['user_name']); ?></span>!</h2>
                            <p style="color:rgba(255,255,255,.75);font-size:.82rem;margin:0;">Manage your business ecosystem with ease.</p>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-4">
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
                                <span style="font-size:.6rem;color:rgba(255,255,255,.5);margin-left:6px;">Auto-refresh in <span id="refresh-countdown">300</span>s</span>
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
                <a href="quotations.php#create" class="btn btn-primary quick-btn shadow-sm">
                    <i class="bi bi-plus-circle-fill"></i> New Quotation
                </a>
                <a href="products.php" class="btn quick-btn shadow-sm text-white" style="background:linear-gradient(135deg,#10b981,#059669);">
                    <i class="bi bi-box-seam-fill"></i> Add Product
                </a>
                <a href="users.php" class="btn quick-btn shadow-sm text-white" style="background:linear-gradient(135deg,#06b6d4,#0284c7);">
                    <i class="bi bi-person-plus-fill"></i> Add User
                </a>
                <a href="sales_persons.php" class="btn quick-btn shadow-sm text-white" style="background:linear-gradient(135deg,#8b5cf6,#6d28d9);">
                    <i class="bi bi-person-badge-fill"></i> Sales Persons
                </a>
                <a href="crm_pipeline.php" class="btn quick-btn shadow-sm text-white" style="background:linear-gradient(135deg,#f59e0b,#d97706);">
                    <i class="bi bi-kanban-fill"></i> Pipeline
                </a>
                <a href="settings.php" class="btn btn-secondary quick-btn shadow-sm">
                    <i class="bi bi-sliders"></i> Settings
                </a>
            </div>
        </div>

        <?php if (!$hasStatusColumn): ?>
            <div class="alert alert-warning">
                Status tracking is not enabled in your database yet. Please run <strong>database/migrations/migration_add_partner_status.sql</strong> to add the <code>status</code> column.
                The dashboard will still work, but CRM pipeline filters and charts are hidden until then.
            </div>
        <?php endif; ?>

        <!-- KPI Cards -->
        <div class="section-title"><i class="bi bi-grid-3x3-gap-fill"></i> Business Overview</div>
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-4 col-lg">
                <a href="quotations.php" class="text-decoration-none">
                    <div class="card kpi-card kpi-blue h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Total Quotations</div>
                                <div class="kpi-value"><?php echo $totalQuotations; ?></div>
                                <div class="kpi-trend"><i class="bi bi-file-earmark-text me-1"></i>All time</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-file-earmark-text-fill"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <a href="users.php" class="text-decoration-none">
                    <div class="card kpi-card kpi-cyan h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Sales Users</div>
                                <div class="kpi-value"><?php echo $totalSalesUsers; ?></div>
                                <div class="kpi-trend"><i class="bi bi-people-fill me-1"></i>Active</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-people-fill"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <a href="products.php" class="text-decoration-none">
                    <div class="card kpi-card kpi-gold h-100">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Total Products</div>
                                <div class="kpi-value"><?php echo $totalProducts; ?></div>
                                <div class="kpi-trend"><i class="bi bi-box-seam me-1"></i>Catalog</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-box-seam-fill"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <div class="card kpi-card kpi-green h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Won Revenue</div>
                            <div class="kpi-value">₹<?php echo number_format($kpi['won'] / 1000, 1); ?>K</div>
                            <div class="kpi-trend"><i class="bi bi-trophy-fill me-1"></i>Realized</div>
                        </div>
                        <div class="kpi-icon"><i class="bi bi-trophy-fill"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <div class="card kpi-card kpi-purple h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Total Revenue</div>
                            <div class="kpi-value">₹<?php echo number_format($totalRevenue / 1000, 1); ?>K</div>
                            <div class="kpi-trend"><i class="bi bi-wallet-fill me-1"></i>Portfolio</div>
                        </div>
                        <div class="kpi-icon"><i class="bi bi-wallet-fill"></i></div>
                    </div>
                </div>
            </div>

            <?php if ($hasCrmColumns): ?>
            <div class="col-6 col-md-4 col-lg">
                <div class="card kpi-card kpi-blue h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Expected Rev</div>
                            <div class="kpi-value">₹<?php echo number_format($kpi['expected'] / 1000, 1); ?>K</div>
                            <div class="kpi-trend"><i class="bi bi-stars me-1"></i>Weighted</div>
                        </div>
                        <div class="kpi-icon"><i class="bi bi-stars"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <div class="card kpi-card kpi-cyan h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Avg Deal Value</div>
                            <div class="kpi-value">₹<?php echo number_format($kpi['avg_value'] / 1000, 1); ?>K</div>
                            <div class="kpi-trend"><i class="bi bi-bar-chart-fill me-1"></i>Per deal</div>
                        </div>
                        <div class="kpi-icon"><i class="bi bi-bar-chart-fill"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <div class="card kpi-card kpi-green h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Team Win Rate</div>
                            <div class="kpi-value"><?php echo $kpi['team_closing_pct']; ?>%</div>
                            <div class="kpi-trend"><i class="bi bi-bullseye me-1"></i>Close ratio</div>
                        </div>
                        <div class="kpi-icon"><i class="bi bi-bullseye"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <div class="card kpi-card kpi-gold h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Won Count</div>
                            <div class="kpi-value"><?php echo $kpi['won_count']; ?></div>
                            <div class="kpi-trend"><i class="bi bi-check-circle-fill me-1"></i>Deals closed</div>
                        </div>
                        <div class="kpi-icon"><i class="bi bi-check-circle-fill"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg">
                <div class="card kpi-card kpi-red h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Opportunities</div>
                            <div class="kpi-value"><?php echo $kpi['total_opportunities']; ?></div>
                            <div class="kpi-trend"><i class="bi bi-kanban-fill me-1"></i>In pipeline</div>
                        </div>
                        <div class="kpi-icon"><i class="bi bi-kanban-fill"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg">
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
            </div>
            <?php endif; ?>
        </div>

        <!-- Distributor Tracker Summary -->
        <div class="section-title"><i class="bi bi-clipboard-data"></i> Distributor Tracker</div>
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3 col-lg">
                <a href="distributor_tracker.php" class="text-decoration-none">
                    <div class="card kpi-card h-100" style="background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;box-shadow:0 8px 24px rgba(245,158,11,.4);">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Total Meetings</div>
                                <div class="kpi-value"><?php echo $distStats['total']; ?></div>
                                <div class="kpi-trend"><i class="bi bi-clipboard-data me-1"></i>All entries</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-clipboard-data"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-3 col-lg">
                <a href="distributor_tracker.php" class="text-decoration-none">
                    <div class="card kpi-card h-100" style="background:linear-gradient(135deg,#22c55e,#16a34a);color:#fff;box-shadow:0 8px 24px rgba(34,197,94,.4);">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Meetings Done</div>
                                <div class="kpi-value"><?php echo $distStats['done']; ?></div>
                                <div class="kpi-trend"><i class="bi bi-check-circle-fill me-1"></i>Completed</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-check-circle-fill"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-3 col-lg">
                <a href="distributor_tracker.php" class="text-decoration-none">
                    <div class="card kpi-card h-100" style="background:linear-gradient(135deg,#6366f1,#4338ca);color:#fff;box-shadow:0 8px 24px rgba(99,102,241,.4);">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Promising</div>
                                <div class="kpi-value"><?php echo $distStats['promising']; ?></div>
                                <div class="kpi-trend"><i class="bi bi-star-fill me-1"></i>High potential</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-star-fill"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-3 col-lg">
                <a href="distributor_tracker.php" class="text-decoration-none">
                    <div class="card kpi-card h-100" style="background:linear-gradient(135deg,#ec4899,#db2777);color:#fff;box-shadow:0 8px 24px rgba(236,72,153,.4);">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Cases Found</div>
                                <div class="kpi-value"><?php echo $distStats['cases']; ?></div>
                                <div class="kpi-trend"><i class="bi bi-briefcase-fill me-1"></i>Identified</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-briefcase-fill"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-3 col-lg">
                <a href="users.php?tab=distributors" class="text-decoration-none">
                    <div class="card kpi-card h-100" style="background:linear-gradient(135deg,#0ea5e9,#0284c7);color:#fff;box-shadow:0 8px 24px rgba(14,165,233,.4);">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="kpi-label">Active Distributors</div>
                                <div class="kpi-value"><?php echo $distStats['distributors']; ?></div>
                                <div class="kpi-trend"><i class="bi bi-shop me-1"></i>Assigned</div>
                            </div>
                            <div class="kpi-icon"><i class="bi bi-shop"></i></div>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <!-- Revenue Analytics Row -->
        <div class="section-title"><i class="bi bi-bar-chart-line-fill"></i> Revenue Analytics</div>
        <div class="row g-3 mb-4">
            <div class="col-lg-6">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center pt-3 px-3">
                        <div class="fw-bold"><i class="bi bi-bar-chart-fill text-primary me-2"></i>Revenue vs. Target</div>
                        <div class="text-muted small">Total Breakdown</div>
                    </div>
                    <div class="card-body">
                        <div style="height: 250px;">
                            <canvas id="totalBars"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center pt-3 px-3">
                        <div class="fw-bold"><i class="bi bi-people-fill text-info me-2"></i>Rep Performance</div>
                        <div class="text-muted small">Target vs Actual</div>
                    </div>
                    <div class="card-body">
                        <div style="height: 250px;">
                            <canvas id="repBars"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Deep Dive Tables Row -->
        <div class="section-title"><i class="bi bi-star-fill"></i> Top Accounts &amp; Funnel</div>
        <div class="row g-3 mb-4">
            <div class="col-lg-7">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center pt-3 px-3">
                        <div class="fw-bold"><i class="bi bi-star-fill text-warning me-2"></i>Earnings per Account</div>
                        <div class="text-muted small">Top Performing Clients</div>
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
                        <div class="fw-bold"><i class="bi bi-funnel-fill text-danger me-2"></i>Sales Funnel</div>
                        <div class="text-muted small">Stage Conversion</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Stage</th>
                                        <th class="text-end">Count</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $orderedStages = ['Lead', 'Follow up', 'Demo', 'Won', 'Lost', 'Hold'];
                                    foreach ($orderedStages as $st): 
                                        $count = $stageCounts[$st] ?? 0;
                                    ?>
                                        <tr>
                                            <td><?php echo $st; ?></td>
                                            <td class="text-end fw-bold"><?php echo $count; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-lg-4">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center pt-3 px-3">
                        <div class="fw-bold"><i class="bi bi-pie-chart-fill text-primary me-2"></i>Status Distribution</div>
                    </div>
                    <div class="card-body">
                        <div style="height: 250px;">
                            <canvas id="statusChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-8">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center pt-3 px-3">
                        <div class="fw-bold"><i class="bi bi-graph-up-arrow text-success me-2"></i>6-Month Growth</div>
                    </div>
                    <div class="card-body">
                        <div style="height: 250px;">
                            <canvas id="trendChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="section-title mt-2"><i class="bi bi-clock-history"></i> Recent Quotations</div>
        <div class="row mt-2">
            <div class="col-12">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <span class="fw-bold"><i class="bi bi-file-earmark-text-fill text-primary me-2"></i>Recent Quotations</span>
                        <a href="quotations.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Quotation No</th>
                                        <th>Customer</th>
                                        <th>Status</th>
                                        <th>Sales Person</th>
                                        <th>Date</th>
                                        <th>Amount</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recentQuotations)): ?>
                                        <tr>
                                            <td colspan="7" class="text-center py-4 text-muted">No quotations found.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($recentQuotations as $q): ?>
                                            <tr>
                                                <td class="fw-semibold">
                                                    <?php echo $q['quotation_no']; ?>
                                                </td>
                                                <td>
                                                    <?php
                                                    $displayName = ($q['customer_company_name'] ?? '') ?: (($q['partner_name'] ?? '') ?: ($q['customer_name'] ?? ''));
                                                    echo htmlspecialchars($displayName);
                                                    if ($displayName !== ($q['customer_name'] ?? '') && !empty($q['customer_name'])):
                                                    ?>
                                                        <div class="text-muted small"><?php echo htmlspecialchars($q['customer_name']); ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php $st = $q['crm_stage'] ?? ($q['status'] ?? 'New'); ?>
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
                                                    $stClass = $stageClass[$st] ?? dashboard_status_badge_class($st);
                                                    ?>
                                                    <span class="badge <?php echo $stClass; ?>">
                                                        <?php echo htmlspecialchars($st); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if (!empty($q['sales_person_id'])): ?>
                                                        <a href="sales_person_profile.php?sp_id=<?php echo intval($q['sales_person_id']); ?>" class="text-decoration-none">
                                                            <?php echo $q['sales_person_name']; ?>
                                                        </a>
                                                    <?php else: ?>
                                                        <?php echo $q['sales_person_name']; ?>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php echo date('d M Y', strtotime($q['created_at'])); ?>
                                                </td>
                                                <td class="fw-bold">₹
                                                    <?php echo number_format($q['grand_total'], 2); ?>
                                                </td>
                                                <td class="text-nowrap">
                                                    <a href="view_quotation.php?id=<?php echo $q['id']; ?>" class="btn btn-sm btn-outline-info" title="View"><i class="bi bi-eye"></i></a>
                                                    <a href="../sales/view_pdf.php?id=<?php echo $q['id']; ?>" target="_blank" class="btn btn-sm btn-outline-primary" title="View PDF"><i class="bi bi-file-pdf"></i></a>
                                                    <a href="../sales/download_pdf.php?id=<?php echo $q['id']; ?>" class="btn btn-sm btn-primary" title="Download PDF"><i class="bi bi-download"></i></a>
                                                    <button class="btn btn-sm btn-outline-danger" onclick="deleteQuotation(<?php echo $q['id']; ?>, '<?php echo $q['quotation_no']; ?>')" title="Delete"><i class="bi bi-trash"></i></button>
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

        <div class="section-title mt-3"><i class="bi bi-kanban-fill"></i> CRM Pipeline</div>
        <div class="row mt-2">
            <div class="col-12">
                <div class="card shadow-sm border-0" id="crm">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <span class="fw-bold"><i class="bi bi-diagram-3-fill me-2" style="color:#8b5cf6;"></i>Full Pipeline</span>
                        <div class="text-muted small">Pipeline + Editable CRM</div>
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
                                        <th>Creation date</th>
                                        <th>Expected Close Date</th>
                                        <th>Team member</th>
                                        <th>Progress to Won</th>
                                        <th>Last interacted</th>
                                        <th>Next Step</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$hasCrmColumns): ?>
                                        <tr>
                                            <td colspan="14" class="text-center text-muted py-4">CRM columns not available</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php
                                        $pipelineSql = "SELECT q.*, COALESCE(s.name, 'Unassigned') AS sales_person_name\n                                                FROM quotations q\n                                                LEFT JOIN sales_persons s ON q.sales_person_id = s.id\n                                                ORDER BY q.created_at DESC\n                                                LIMIT 200";
                                        $pipelineStmt = $pdo->query($pipelineSql);
                                        $pipelines = $pipelineStmt->fetchAll();
                                        ?>
                                        <?php if (empty($pipelines)): ?>
                                            <tr>
                                                <td colspan="14" class="text-center text-muted py-4">No data</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($pipelines as $p): ?>
                                                <?php
                                                $prob = isset($p['probability']) ? intval($p['probability']) : 0;
                                                if ($prob < 0) {
                                                    $prob = 0;
                                                }
                                                if ($prob > 100) {
                                                    $prob = 100;
                                                }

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
                                                    'Demo' => 'bg-warning text-dark',
                                                    'Follow up' => 'bg-info',
                                                    'Hold' => 'bg-dark text-white'
                                                ];
                                                $badgeClass = $stageClass[$stage] ?? 'bg-secondary';
                                                ?>
                                                <?php
                                                $companyName = '';
                                                if (!empty($p['customer_company_name'])) {
                                                    $companyName = $p['customer_company_name'];
                                                } elseif (!empty($p['partner_name'])) {
                                                    $companyName = $p['partner_name'];
                                                } else {
                                                    $companyName = $p['customer_name'] ?? '';
                                                }
                                                ?>
                                                <tr>
                                                    <td class="fw-semibold">
                                                        <?php echo htmlspecialchars($companyName); ?>
                                                        <?php if ($companyName !== ($p['customer_name'] ?? '') && !empty($p['customer_name'])): ?>
                                                            <div class="text-muted" style="font-size:.7rem;"><?php echo htmlspecialchars($p['customer_name']); ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($p['contact_name'] ?? ''); ?></td>
                                                    <td><?php echo htmlspecialchars($p['contact_email'] ?? ''); ?></td>
                                                    <td><span class="badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars($stage); ?></span></td>
                                                    <td class="text-end">₹ <?php echo number_format($value, 0); ?></td>
                                                    <td class="text-end"><?php echo $prob; ?>%</td>
                                                    <td class="text-end fw-semibold">₹ <?php echo number_format($expected, 0); ?></td>
                                                    <td><?php echo $createdDate; ?></td>
                                                    <td><?php echo $expectedClose; ?></td>
                                                    <td>
                                                        <?php if (!empty($p['sales_person_id'])): ?>
                                                            <a href="sales_person_profile.php?sp_id=<?php echo intval($p['sales_person_id']); ?>" class="text-decoration-none">
                                                                <?php echo htmlspecialchars($p['sales_person_name']); ?>
                                                            </a>
                                                        <?php else: ?>
                                                            <?php echo htmlspecialchars($p['sales_person_name']); ?>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <div class="progress" style="height: 8px; width: 90px;">
                                                            <div class="progress-bar" style="width: <?php echo $prob; ?>%"></div>
                                                        </div>
                                                    </td>
                                                    <td><?php echo $lastInteracted; ?></td>
                                                    <td class="text-muted small"><?php echo htmlspecialchars($p['next_step'] ?? ''); ?></td>
                                                    <td>
                                                        <button type="button"
                                                            class="btn btn-sm btn-outline-primary"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#crmEditModal"
                                                            data-quotation-id="<?php echo intval($p['id']); ?>"
                                                            data-crm-stage="<?php echo htmlspecialchars($stage); ?>"
                                                            data-probability="<?php echo htmlspecialchars($prob); ?>"
                                                            data-expected-close-date="<?php echo htmlspecialchars($p['expected_close_date'] ?? ''); ?>"
                                                            data-last-interacted-at="<?php echo htmlspecialchars($p['last_interacted_at'] ?? ''); ?>"
                                                            data-next-step="<?php echo htmlspecialchars($p['next_step'] ?? ''); ?>"
                                                            data-contact-name="<?php echo htmlspecialchars($p['contact_name'] ?? ''); ?>"
                                                            data-contact-email="<?php echo htmlspecialchars($p['contact_email'] ?? ''); ?>">
                                                            Edit
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>


        <!-- Clients & Partners CRM Section (Restored & Enhanced) -->
        <?php if ($hasCrmClientColumns): ?>
        <div class="row mt-4" id="crm-clients">
            <div class="col-12">
                <div class="card shadow-sm border-0 rounded-4 overflow-hidden">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center border-bottom">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-people-fill text-primary me-2"></i>All Clients &amp; Partners</h5>
                        <div class="d-flex gap-2">
                            <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-3"><?php echo count($allCustomers); ?> Customers</span>
                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3"><?php echo count($allPartners); ?> Partners</span>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <ul class="nav nav-tabs nav-fill bg-light" id="adminCrmClientTabs">
                            <li class="nav-item">
                                <button class="nav-link active py-3 border-0 rounded-0 fw-bold" data-bs-toggle="tab" data-bs-target="#dash-tab-customers">
                                    <i class="bi bi-person-fill me-1"></i> Customers
                                </button>
                            </li>
                            <li class="nav-item">
                                <button class="nav-link py-3 border-0 rounded-0 fw-bold" data-bs-toggle="tab" data-bs-target="#dash-tab-partners">
                                    <i class="bi bi-building me-1"></i> Partners
                                </button>
                            </li>
                        </ul>
                        <div class="tab-content p-4">
                            <div class="tab-pane fade show active" id="dash-tab-customers">
                                <div class="mb-3 d-flex justify-content-between">
                                    <input type="text" class="form-control form-control-sm w-auto" id="dashCustomerSearch" placeholder="Filter customers...">
                                    <a href="clients_partners.php" class="btn btn-sm btn-outline-primary">Manage All <i class="bi bi-arrow-right small ms-1"></i></a>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-hover table-sm align-middle" id="dashCustomerTable">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Name</th>
                                                <th>Company</th>
                                                <th>Contact</th>
                                                <th>Source/Phase</th>
                                                <th>Status</th>
                                                <th class="text-end">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($allCustomers)): ?>
                                                <tr><td colspan="6" class="text-center text-muted py-3">No customers found.</td></tr>
                                            <?php else: ?>
                                                <?php foreach (array_slice($allCustomers, 0, 10) as $c): ?>
                                                    <tr>
                                                        <td class="fw-semibold text-dark"><?php echo htmlspecialchars($c['name']); ?></td>
                                                        <td><?php echo htmlspecialchars($c['company_name'] ?? ''); ?></td>
                                                        <td>
                                                            <div class="small fw-medium"><?php echo htmlspecialchars($c['phone'] ?? ''); ?></div>
                                                            <div class="smallest text-muted"><?php echo htmlspecialchars($c['email'] ?? ''); ?></div>
                                                        </td>
                                                        <td>
                                                            <div class="smallest text-dark-emphasis"><?php echo htmlspecialchars($c['lead_source'] ?? '-'); ?></div>
                                                            <div class="smallest text-info"><?php echo htmlspecialchars($c['product_phase'] ?? '-'); ?></div>
                                                        </td>
                                                        <td>
                                                            <?php $st = $c['status'] ?? ''; if ($st): ?>
                                                                <span class="badge smallest <?php echo $st === 'approved' ? 'bg-success' : ($st === 'rejected' ? 'bg-danger' : ($st === 'followup required' ? 'bg-warning text-dark' : 'bg-secondary')); ?>">
                                                                    <?php echo ucfirst($st); ?>
                                                                </span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-end">
                                                            <button class="btn btn-sm text-danger border-0 p-0 px-2" onclick="deleteCustomer(<?php echo $c['id']; ?>, '<?php echo addslashes($c['name']); ?>')" title="Delete">
                                                                <i class="bi bi-trash"></i>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <?php if(count($allCustomers) > 10): ?>
                                                    <tr><td colspan="6" class="text-center py-2"><a href="clients_partners.php" class="text-decoration-none small fw-bold">View all <?php echo count($allCustomers); ?> customers...</a></td></tr>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="tab-pane fade" id="dash-tab-partners">
                                <div class="mb-3 d-flex justify-content-between">
                                    <input type="text" class="form-control form-control-sm w-auto" id="dashPartnerSearch" placeholder="Filter partners...">
                                    <a href="clients_partners.php" class="btn btn-sm btn-outline-primary">Manage All <i class="bi bi-arrow-right small ms-1"></i></a>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-hover table-sm align-middle" id="dashPartnerTable">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Name</th>
                                                <th>Company</th>
                                                <th>Contact</th>
                                                <th>Source/Phase</th>
                                                <th>Status</th>
                                                <th class="text-end">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($allPartners)): ?>
                                                <tr><td colspan="6" class="text-center text-muted py-3">No partners found.</td></tr>
                                            <?php else: ?>
                                                <?php foreach (array_slice($allPartners, 0, 10) as $p): ?>
                                                    <tr>
                                                        <td class="fw-semibold text-dark"><?php echo htmlspecialchars($p['name']); ?></td>
                                                        <td><?php echo htmlspecialchars($p['company_name'] ?? ''); ?></td>
                                                        <td>
                                                            <div class="small fw-medium"><?php echo htmlspecialchars($p['phone'] ?? ''); ?></div>
                                                            <div class="smallest text-muted"><?php echo htmlspecialchars($p['email'] ?? ''); ?></div>
                                                        </td>
                                                        <td>
                                                            <div class="smallest text-dark-emphasis"><?php echo htmlspecialchars($p['lead_source'] ?? '-'); ?></div>
                                                            <div class="smallest text-info"><?php echo htmlspecialchars($p['product_phase'] ?? '-'); ?></div>
                                                        </td>
                                                        <td>
                                                            <?php $st = $p['status'] ?? ''; if ($st): ?>
                                                                <span class="badge smallest <?php echo $st === 'approved' ? 'bg-success' : ($st === 'rejected' ? 'bg-danger' : ($st === 'followup required' ? 'bg-warning text-dark' : 'bg-secondary')); ?>">
                                                                    <?php echo ucfirst($st); ?>
                                                                </span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-end">
                                                            <button class="btn btn-sm text-danger border-0 p-0 px-2" onclick="deletePartner(<?php echo $p['id']; ?>, '<?php echo addslashes($p['name']); ?>')" title="Delete">
                                                                <i class="bi bi-trash"></i>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <?php if(count($allPartners) > 10): ?>
                                                    <tr><td colspan="6" class="text-center py-2"><a href="clients_partners.php" class="text-decoration-none small fw-bold">View all <?php echo count($allPartners); ?> partners...</a></td></tr>
                                                <?php endif; ?>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
    <script>
        (function () {
            const trendLabels = <?php echo json_encode($trendLabels); ?>;
            const trendCounts = <?php echo json_encode($trendCounts); ?>;
            const trendTotals = <?php echo json_encode($trendTotals); ?>;

            const modal = document.getElementById('crmEditModal');
            if (modal) {
                modal.addEventListener('show.bs.modal', function (event) {
                    const button = event.relatedTarget;
                    if (!button) return;

                    const qid = button.getAttribute('data-quotation-id') || '';
                    const stage = button.getAttribute('data-crm-stage') || 'Lead';
                    const prob = button.getAttribute('data-probability') || '0';
                    const expectedClose = button.getAttribute('data-expected-close-date') || '';
                    const lastInteracted = button.getAttribute('data-last-interacted-at') || '';
                    const nextStep = button.getAttribute('data-next-step') || '';
                    const contactName = button.getAttribute('data-contact-name') || '';
                    const contactEmail = button.getAttribute('data-contact-email') || '';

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

            const ANIMATION = {
                duration: 1200,
                easing: 'easeOutQuart'
            };

            // Analytics Charts Data
            const hasCrmData = <?php echo ($hasCrmColumns && !empty($wonByRep)) ? 'true' : 'false'; ?>;
            if (hasCrmData) {
                // Revenue vs Target Chart
                const totalCtx = document.getElementById('totalBars');
                if (totalCtx) {
                    new Chart(totalCtx, {
                        type: 'bar',
                        data: {
                            labels: ['Expected', 'Won', 'Target'],
                            datasets: [{
                                label: 'Revenue (₹)',
                                data: [
                                    <?php echo json_encode(floatval($kpi['expected'])); ?>,
                                    <?php echo json_encode(floatval($kpi['won'])); ?>,
                                    <?php echo json_encode(array_sum(array_map('floatval', array_values($targetByRep)))); ?>
                                ],
                                backgroundColor: ['#6366f1', '#10b981', '#94a3b8'],
                                borderRadius: 8,
                                barThickness: 40
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            animation: ANIMATION,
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

                // Rep Performance Chart
                const repCtx = document.getElementById('repBars');
                if (repCtx) {
                    new Chart(repCtx, {
                        data: {
                            labels: <?php echo json_encode(array_keys($wonByRep)); ?>,
                            datasets: [
                                {
                                    type: 'bar',
                                    label: 'Won',
                                    data: <?php echo json_encode(array_values($wonByRep)); ?>,
                                    backgroundColor: 'rgba(16, 185, 129, 0.7)',
                                    borderColor: '#10b981',
                                    borderWidth: 2,
                                    borderRadius: 6
                                },
                                {
                                    type: 'bar',
                                    label: 'Expected',
                                    data: <?php echo json_encode(array_values($expectedByRep)); ?>,
                                    backgroundColor: 'rgba(99, 102, 241, 0.5)',
                                    borderColor: '#6366f1',
                                    borderWidth: 2,
                                    borderRadius: 6
                                },
                                {
                                    type: 'line',
                                    label: 'Target',
                                    data: <?php echo json_encode(array_values($targetByRep)); ?>,
                                    borderColor: '#ec4899',
                                    borderWidth: 3,
                                    pointRadius: 4,
                                    tension: 0.4,
                                    fill: false
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            animation: ANIMATION,
                            plugins: { 
                                legend: { 
                                    position: 'top',
                                    labels: { usePointStyle: true, boxWidth: 6 }
                                } 
                            },
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: { callback: v => '₹' + (v >= 1000 ? (v / 1000) + 'K' : v) }
                                }
                            }
                        }
                    });
                }
            }

            let statusChart = null;
            let trendChart = null;
            let motionEnabled = true;
            let lastStatusCountsKey = '';
            let lastTrendKey = '';

            <?php if ($hasCrmColumns || $hasStatusColumn): ?>
            const statusLabels = <?php if ($hasCrmColumns): ?>['Lead', 'Follow up', 'Demo', 'Won', 'Lost', 'Hold']<?php else: ?>['New', 'Follow-up', 'Demo', 'Won', 'Lost', 'On Hold']<?php endif; ?>;
            const statusData = <?php if ($hasCrmColumns): ?>[
                <?php echo intval($stageCounts['Lead'] ?? 0); ?>,
                <?php echo intval($stageCounts['Follow up'] ?? 0); ?>,
                <?php echo intval($stageCounts['Demo'] ?? 0); ?>,
                <?php echo intval($stageCounts['Won'] ?? 0); ?>,
                <?php echo intval($stageCounts['Lost'] ?? 0); ?>,
                <?php echo intval($stageCounts['Hold'] ?? 0); ?>
            ]<?php else: ?>[
                <?php echo intval($counts['New']); ?>,
                <?php echo intval($counts['Follow-up']); ?>,
                <?php echo intval($counts['Demo'] ?? 0); ?>,
                <?php echo intval($counts['Won']); ?>,
                <?php echo intval($counts['Lost']); ?>,
                <?php echo intval($counts['On Hold']); ?>
            ]<?php endif; ?>;

            const statusCtx = document.getElementById('statusChart');
            if (statusCtx) {
                statusChart = new Chart(statusCtx, {
                    type: 'doughnut',
                    data: {
                        labels: statusLabels,
                        datasets: [{
                            data: statusData,
                            backgroundColor: [
                                '#6366f1', // Lead/New - Indigo
                                '#06b6d4', // Follow up - Cyan
                                '#8b5cf6', // Demo - Purple
                                '#10b981', // Won - Emerald
                                '#ef4444', // Lost - Rose
                                '#f59e0b'  // Hold/On Hold - Amber
                            ],
                            hoverOffset: 15,
                            borderRadius: 6,
                            borderWidth: 2,
                            borderColor: document.documentElement.getAttribute('data-theme') === 'dark' ? '#1e293b' : '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: {
                            ...ANIMATION,
                            animateRotate: true,
                            animateScale: true
                        },
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: {
                                    padding: 20,
                                    usePointStyle: true,
                                    boxWidth: 8
                                }
                            }
                        },
                        cutout: '75%'
                    }
                });

                lastStatusCountsKey = JSON.stringify(statusChart.data.datasets[0].data);
            }
            <?php else: ?>
            const statusCtxEl = document.getElementById('statusChart');
            if (statusCtxEl && statusCtxEl.parentElement) {
                statusCtxEl.parentElement.innerHTML = '<div class="d-flex align-items-center justify-content-center h-100 text-muted small">No stage data available yet</div>';
            }
            <?php endif; ?>

            const trendCtx = document.getElementById('trendChart');
            if (trendCtx) {
                trendChart = new Chart(trendCtx, {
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
                        animation: ANIMATION,
                        plugins: {
                            legend: { 
                                position: 'top',
                                align: 'end',
                                labels: {
                                    usePointStyle: true,
                                    boxWidth: 8
                                }
                            }
                        },
                        scales: {
                            y: {
                                position: 'left',
                                ticks: {
                                    callback: function (v) { return '₹ ' + v; }
                                }
                            },
                            y1: {
                                position: 'right',
                                grid: { drawOnChartArea: false },
                                ticks: { precision: 0 }
                            }
                        }
                    }
                });

                lastTrendKey = JSON.stringify({ labels: trendChart.data.labels, totals: trendChart.data.datasets[0].data, counts: trendChart.data.datasets[1].data });
            }

            document.addEventListener('visibilitychange', function () {
                motionEnabled = document.visibilityState === 'visible';
            });

            function startMotionLoop() {
                const liveDate = document.getElementById('live-datetime');
                const start = performance.now();
                (function tick(now) {
                    if (motionEnabled) {
                        const t = (now - start) / 1000;

                        if (statusChart) {
                            const base = -0.5 * Math.PI;
                            statusChart.options.rotation = base + Math.sin(t * 0.9) * 0.08;
                            statusChart.draw();
                        }

                        if (trendChart) {
                            const ds = trendChart.data.datasets[1];
                            ds.pointRadius = (ds.data || []).map(function (_v, i) {
                                return 3 + (Math.sin(t * 2.2 + i * 0.9) + 1) * 0.6;
                            });
                            trendChart.draw();
                        }
                    }

                    // Update clock every second (throttle to 1fps for text)
                    if (liveDate) {
                        const nowMs = Date.now();
                        if (!tick._lastSec || nowMs - tick._lastSec >= 1000) {
                            tick._lastSec = nowMs;
                            const d = new Date();
                            const days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                            let h = d.getHours();
                            const m = d.getMinutes().toString().padStart(2, '0');
                            const s = d.getSeconds().toString().padStart(2, '0');
                            const ampm = h >= 12 ? 'PM' : 'AM';
                            h = h % 12; h = h ? h : 12;
                            const hr = h.toString().padStart(2, '0');
                            liveDate.textContent = `${days[d.getDay()]}, ${d.getDate().toString().padStart(2, '0')} ${months[d.getMonth()]} ${d.getFullYear()} ${hr}:${m}:${s} ${ampm}`;

                            // countdown
                            const cd = document.getElementById('refresh-countdown');
                            if (cd) {
                                const remaining = parseInt(cd.textContent) - 1;
                                cd.textContent = remaining <= 0 ? 0 : remaining;
                                if (remaining <= 0) window.location.reload();
                            }
                        }
                    }

                    requestAnimationFrame(tick);
                })(start);
            }

            async function refreshDashboardCharts() {
                try {
                    const res = await fetch('dashboard_data.php', { cache: 'no-store' });
                    if (!res.ok) return;
                    const payload = await res.json();
                    if (!payload || payload.ok !== true) return;

                    if (statusChart && (payload.stageCounts || (payload.hasStatusColumn && payload.statusCounts))) {
                        const sc = payload.stageCounts;
                        const st = payload.statusCounts;
                        const next = sc ? [
                            Number(sc['Lead'] || 0),
                            Number(sc['Follow up'] || 0),
                            Number(sc['Demo'] || 0),
                            Number(sc['Won'] || 0),
                            Number(sc['Lost'] || 0),
                            Number(sc['Hold'] || 0)
                        ] : [
                            Number(st['New'] || 0),
                            Number(st['Follow-up'] || 0),
                            Number(st['Demo'] || 0),
                            Number(st['Won'] || 0),
                            Number(st['Lost'] || 0),
                            Number(st['On Hold'] || 0)
                        ];

                        const nextKey = JSON.stringify(next);
                        if (nextKey !== lastStatusCountsKey) {
                            statusChart.data.datasets[0].data = next;
                            lastStatusCountsKey = nextKey;
                        }
                        statusChart.update();
                    }

                    if (trendChart && payload.trend) {
                        const labels = Array.isArray(payload.trend.labels) ? payload.trend.labels : [];
                        const totals = Array.isArray(payload.trend.totals) ? payload.trend.totals : [];
                        const counts = Array.isArray(payload.trend.counts) ? payload.trend.counts : [];

                        const nextKey = JSON.stringify({ labels, totals, counts });
                        if (nextKey !== lastTrendKey) {
                            trendChart.data.labels = labels;
                            trendChart.data.datasets[0].data = totals;
                            trendChart.data.datasets[1].data = counts;
                            lastTrendKey = nextKey;
                        }
                        trendChart.update();
                    }
                } catch (_e) {
                    return;
                }
            }

            startMotionLoop();
            refreshDashboardCharts();
            setInterval(refreshDashboardCharts, 5000);
        })();
    </script>
    <script>
        function deleteCustomer(id, name) {
            if (confirm('Are you sure you want to permanently delete customer "' + name + '"?')) {
                window.location.href = 'delete_customer.php?id=' + id;
            }
        }

        function deletePartner(id, name) {
            if (confirm('Are you sure you want to permanently delete partner "' + name + '"?')) {
                window.location.href = 'delete_partner.php?id=' + id;
            }
        }

        function deleteQuotation(id, num) {
            if (confirm('Are you sure you want to delete quotation ' + num + '?')) {
                window.location.href = 'delete_quotation.php?id=' + id;
            }
        }

        (function() {
            function setupFilter(inputId, tableId) {
                const input = document.getElementById(inputId);
                const table = document.getElementById(tableId);
                if (!input || !table) return;
                input.addEventListener('keyup', function() {
                    const q = this.value.toLowerCase();
                    table.querySelectorAll('tbody tr').forEach(row => {
                        if (row.cells.length > 1) {
                            row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
                        }
                    });
                });
            }
            setupFilter('dashCustomerSearch', 'dashCustomerTable');
            setupFilter('dashPartnerSearch', 'dashPartnerTable');
        })();
    </script>
</body>

</html>
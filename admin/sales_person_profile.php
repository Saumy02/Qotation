<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Setting.php';
require_once '../models/SalesPerson.php';
require_once '../models/Quotation.php';
require_login();
require_admin();

$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

$salesPersonModel = new SalesPerson($pdo);
$quotationModel = new Quotation($pdo);

$spId = intval($_GET['sp_id'] ?? 0);
if ($spId <= 0) {
    header('Location: ' . BASE_URL . 'admin/dashboard.php');
    exit;
}

$spStmt = $pdo->prepare('SELECT * FROM sales_persons WHERE id = ? LIMIT 1');
$spStmt->execute([$spId]);
$salesPerson = $spStmt->fetch();

if (!$salesPerson) {
    header('Location: ' . BASE_URL . 'admin/dashboard.php');
    exit;
}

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
    'closing_pct' => 0
];

$stageCounts = [];
$topAccounts = [];
$counts = ['New' => 0, 'Follow-up' => 0, 'Won' => 0, 'Lost' => 0, 'On Hold' => 0];

if ($hasCrmColumns) {
    $stageStmt = $pdo->prepare("SELECT COALESCE(NULLIF(crm_stage, ''), 'Lead') AS st, COUNT(*) AS c FROM quotations WHERE sales_person_id = ? GROUP BY COALESCE(NULLIF(crm_stage, ''), 'Lead')");
    $stageStmt->execute([$spId]);
    foreach ($stageStmt->fetchAll() as $r) {
        $stageCounts[$r['st']] = intval($r['c']);
    }

    $kpiStmt = $pdo->prepare("SELECT SUM(CASE WHEN crm_stage = 'Won' THEN grand_total ELSE 0 END) AS won_amount, SUM(grand_total * (LEAST(GREATEST(COALESCE(probability,0),0),100) / 100)) AS expected_amount, AVG(grand_total) AS avg_value, SUM(CASE WHEN crm_stage = 'Won' THEN 1 ELSE 0 END) AS won_count, COUNT(*) AS total_count, AVG(CASE WHEN crm_stage = 'Won' AND expected_close_date IS NOT NULL THEN DATEDIFF(expected_close_date, DATE(created_at)) ELSE NULL END) AS avg_cycle FROM quotations WHERE sales_person_id = ?");
    $kpiStmt->execute([$spId]);
    $row = $kpiStmt->fetch();

    $kpi['won'] = floatval($row['won_amount'] ?? 0);
    $kpi['expected'] = floatval($row['expected_amount'] ?? 0);
    $kpi['avg_value'] = floatval($row['avg_value'] ?? 0);
    $kpi['won_count'] = intval($row['won_count'] ?? 0);
    $kpi['total_opportunities'] = intval($row['total_count'] ?? 0);
    $kpi['avg_sales_cycle_days'] = intval(round(floatval($row['avg_cycle'] ?? 0)));
    $kpi['closing_pct'] = $kpi['total_opportunities'] > 0 ? round(($kpi['won_count'] / $kpi['total_opportunities']) * 100) : 0;

    $accStmt = $pdo->prepare("SELECT customer_name, SUM(CASE WHEN crm_stage='Won' THEN grand_total ELSE 0 END) AS won_amount FROM quotations WHERE sales_person_id = ? GROUP BY customer_name ORDER BY won_amount DESC LIMIT 10");
    $accStmt->execute([$spId]);
    $topAccounts = $accStmt->fetchAll();
}

if ($hasStatusColumn) {
    $stStmt = $pdo->prepare("SELECT COALESCE(NULLIF(status, ''), 'New') AS st, COUNT(*) AS c FROM quotations WHERE sales_person_id = ? GROUP BY COALESCE(NULLIF(status, ''), 'New')");
    $stStmt->execute([$spId]);
    foreach ($stStmt->fetchAll() as $r) {
        if (isset($counts[$r['st']])) {
            $counts[$r['st']] = intval($r['c']);
        }
    }
}

$recentStmt = $pdo->prepare("SELECT q.* FROM quotations q WHERE q.sales_person_id = ? ORDER BY q.created_at DESC LIMIT 10");
$recentStmt->execute([$spId]);
$recentQuotations = $recentStmt->fetchAll();

$pipeline = [];
if ($hasCrmColumns) {
    $pipelineStmt = $pdo->prepare("SELECT q.* FROM quotations q WHERE q.sales_person_id = ? ORDER BY q.created_at DESC LIMIT 200");
    $pipelineStmt->execute([$spId]);
    $pipeline = $pipelineStmt->fetchAll();
}

function sp_badge_stage($stage)
{
    $stageClass = [
        'Won' => 'bg-success',
        'Lost' => 'bg-danger',
        'Lead' => 'bg-secondary',
        'Contacted' => 'bg-info text-dark',
        'Qualified' => 'bg-primary',
        'Proposal made' => 'bg-warning text-dark',
        'Fridge' => 'bg-light text-dark border'
    ];
    return $stageClass[$stage] ?? 'bg-secondary';
}

$csrf_token = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Person | <?php echo htmlspecialchars($salesPerson['name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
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
            <a class="nav-link" href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a class="nav-link" href="crm_pipeline.php"><i class="bi bi-table"></i> Pipeline</a>
            <a class="nav-link" href="queries.php"><i class="bi bi-chat-left-quote"></i> Queries</a>
            <a class="nav-link active" href="dashboard.php#crm"><i class="bi bi-graph-up"></i> Analytics</a>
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
        <header class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
            <div>
                <div class="text-muted small">Sales Person</div>
                <h2 class="fw-bold mb-1"><?php echo htmlspecialchars($salesPerson['name']); ?></h2>
                <div class="text-muted small">
                    <span class="me-3"><i class="bi bi-envelope me-2"></i><?php echo htmlspecialchars($salesPerson['email'] ?? ''); ?></span>
                    <span><i class="bi bi-telephone me-2"></i><?php echo htmlspecialchars($salesPerson['phone'] ?? ''); ?></span>
                </div>
            </div>
            <div class="d-flex gap-2">
                <a href="sales_persons.php" class="btn btn-outline-secondary btn-sm">Back</a>
            </div>
        </header>

        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="card stat-card bg-stat-1 text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="text-white-50 small">Opportunities</div>
                            <div class="fw-bold fs-4"><?php echo intval($kpi['total_opportunities']); ?></div>
                        </div>
                        <i class="bi bi-folder fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card bg-stat-2 text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="text-white-50 small">Won Deals</div>
                            <div class="fw-bold fs-4"><?php echo intval($kpi['won_count']); ?></div>
                        </div>
                        <i class="bi bi-trophy fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card bg-stat-3 text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="text-white-50 small">Closing %</div>
                            <div class="fw-bold fs-4"><?php echo intval($kpi['closing_pct']); ?>%</div>
                        </div>
                        <i class="bi bi-percent fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card bg-secondary text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="text-white-50 small">Won Revenue</div>
                            <div class="fw-bold fs-6">₹ <?php echo number_format(floatval($kpi['won']), 0); ?></div>
                        </div>
                        <i class="bi bi-currency-rupee fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Status Breakdown</div>
                        <div class="text-muted small">Count</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Status</th>
                                        <th class="text-end">#</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($counts as $st => $c): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($st); ?></td>
                                            <td class="text-end fw-semibold"><?php echo intval($c); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Top Accounts</div>
                        <div class="text-muted small">By won revenue</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Account</th>
                                        <th class="text-end">Won</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($topAccounts)): ?>
                                        <tr><td colspan="2" class="text-center text-muted py-3">No data</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($topAccounts as $acc): ?>
                                            <tr>
                                                <td class="fw-semibold"><?php echo htmlspecialchars($acc['customer_name'] ?? ''); ?></td>
                                                <td class="text-end fw-semibold text-success">₹ <?php echo number_format(floatval($acc['won_amount'] ?? 0), 0); ?></td>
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

        <div class="row g-3 mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Recent Quotations</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle table-sm">
                                <thead class="table-light">
                                    <tr>
                                        <th>Quotation No</th>
                                        <th>Customer</th>
                                        <th>Stage</th>
                                        <th>Date</th>
                                        <th class="text-end">Amount</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recentQuotations)): ?>
                                        <tr><td colspan="6" class="text-center text-muted py-4">No quotations</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($recentQuotations as $q): ?>
                                            <tr>
                                                <td class="fw-semibold"><?php echo htmlspecialchars($q['quotation_no'] ?? ''); ?></td>
                                                <td><?php echo htmlspecialchars($q['customer_name'] ?? ''); ?></td>
                                                <td>
                                                    <?php $st = $q['crm_stage'] ?? ($q['status'] ?? 'Lead'); ?>
                                                    <span class="badge <?php echo sp_badge_stage($st); ?>"><?php echo htmlspecialchars($st); ?></span>
                                                </td>
                                                <td><?php echo !empty($q['created_at']) ? date('d M Y', strtotime($q['created_at'])) : ''; ?></td>
                                                <td class="text-end fw-semibold">₹ <?php echo number_format(floatval($q['grand_total'] ?? 0), 0); ?></td>
                                                <td>
                                                    <a class="btn btn-sm btn-outline-secondary" href="view_quotation.php?id=<?php echo intval($q['id']); ?>">View</a>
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

        <div class="row g-3 mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Pipeline</div>
                        <div class="text-muted small">Sales person opportunities</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle table-sm">
                                <thead class="table-light">
                                    <tr>
                                        <th>Company</th>
                                        <th>Contact</th>
                                        <th>Email</th>
                                        <th>Stage</th>
                                        <th class="text-end">Value</th>
                                        <th class="text-end">Prob</th>
                                        <th class="text-end">Expected</th>
                                        <th>Expected Close</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$hasCrmColumns): ?>
                                        <tr><td colspan="8" class="text-center text-muted py-4">CRM columns not available</td></tr>
                                    <?php elseif (empty($pipeline)): ?>
                                        <tr><td colspan="8" class="text-center text-muted py-4">No data</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($pipeline as $p): ?>
                                            <?php
                                                $prob = isset($p['probability']) ? intval($p['probability']) : 0;
                                                if ($prob < 0) { $prob = 0; }
                                                if ($prob > 100) { $prob = 100; }
                                                $value = floatval($p['grand_total'] ?? 0);
                                                $expected = ($value * $prob) / 100.0;
                                                $stage = $p['crm_stage'] ?? 'Lead';
                                                $expectedClose = $p['expected_close_date'] ?? '';
                                            ?>
                                            <tr>
                                                <td class="fw-semibold"><?php echo htmlspecialchars($p['customer_name'] ?? ''); ?></td>
                                                <td><?php echo htmlspecialchars($p['contact_name'] ?? ''); ?></td>
                                                <td><?php echo htmlspecialchars($p['contact_email'] ?? ''); ?></td>
                                                <td><span class="badge <?php echo sp_badge_stage($stage); ?>"><?php echo htmlspecialchars($stage); ?></span></td>
                                                <td class="text-end">₹ <?php echo number_format($value, 0); ?></td>
                                                <td class="text-end"><?php echo $prob; ?>%</td>
                                                <td class="text-end fw-semibold">₹ <?php echo number_format($expected, 0); ?></td>
                                                <td><?php echo !empty($expectedClose) ? date('d M Y', strtotime($expectedClose)) : ''; ?></td>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
</body>

</html>

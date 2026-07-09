]<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Setting.php';
require_once '../models/Quotation.php';
require_once '../models/SalesPerson.php';
require_login();
require_admin();



$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

$salesPersonModel = new SalesPerson($pdo);
$salesPersons = $salesPersonModel->getAll();

$csrf_token = generate_csrf_token();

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
    'avg_sales_cycle_days' => 0
];

$closingByRep = [];
$expectedByRep = [];
$wonByRep = [];
$targetByRep = [];
$stageCounts = [];

if ($hasCrmColumns) {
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

    // Additional KPI calculations
    $kpi['most_sold_rep'] = '';
    $kpi['team_closing_pct'] = 0;
    
    $mostSoldStmt = $pdo->query(
        "SELECT COALESCE(s.name, 'Unassigned') AS rep, SUM(CASE WHEN q.crm_stage = 'Won' THEN q.grand_total ELSE 0 END) AS won_amount
         FROM quotations q
         LEFT JOIN sales_persons s ON q.sales_person_id = s.id
         GROUP BY COALESCE(s.name, 'Unassigned')
         ORDER BY won_amount DESC
         LIMIT 1"
    );
    $mostSold = $mostSoldStmt->fetch();
    $kpi['most_sold_rep'] = $mostSold ? $mostSold['rep'] : '-';

    // Team closing percentage
    $totalCount = intval($row['total_count'] ?? 0);
    $wonCount = intval($row['won_count'] ?? 0);
    $kpi['team_closing_pct'] = $totalCount > 0 ? round(($wonCount / $totalCount) * 100) : 0;

    $stageStmt = $pdo->query("SELECT COALESCE(NULLIF(crm_stage, ''), 'Lead') AS st, COUNT(*) AS c FROM quotations GROUP BY COALESCE(NULLIF(crm_stage, ''), 'Lead')");
    foreach ($stageStmt->fetchAll() as $r) {
        $stageCounts[$r['st']] = intval($r['c']);
    }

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
        ORDER BY rep ASC"
    );

    foreach ($repStmt->fetchAll() as $r) {
        $rep = $r['rep'];
        $total = max(0, intval($r['total'] ?? 0));
        $wonCount = max(0, intval($r['won_count'] ?? 0));
        $closing = $total > 0 ? round(($wonCount / $total) * 100) : 0;

        $closingByRep[$rep] = $closing;
        $expectedByRep[$rep] = floatval($r['expected_amount'] ?? 0);
        $wonByRep[$rep] = floatval($r['won_amount'] ?? 0);
        $targetByRep[$rep] = floatval($r['target_amount'] ?? 0);
    }
}

function stage_order_key($stage)
{
    $map = [
        'Lead' => 1,
        'Contacted' => 2,
        'Qualified' => 3,
        'Proposal made' => 4,
        'Won' => 5,
        'Lost' => 6,
        'Fridge' => 7
    ];
    return $map[$stage] ?? 99;
}

uksort($stageCounts, function ($a, $b) {
    return stage_order_key($a) <=> stage_order_key($b);
});
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CRM Analytics | <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .kpi-value {
            font-size: 1.6rem;
            font-weight: 800;
        }
        .kpi-label {
            color: rgba(100, 116, 139, 0.9);
            font-size: 0.9rem;
        }
        [data-theme="dark"] .kpi-label {
            color: rgba(226, 232, 240, 0.85);
        }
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
            <a class="nav-link" href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a class="nav-link" href="crm_pipeline.php"><i class="bi bi-table"></i> Pipeline</a>
            <a class="nav-link" href="queries.php"><i class="bi bi-chat-left-quote"></i> Queries</a>
            <a class="nav-link active" href="crm_analytics.php"><i class="bi bi-graph-up"></i> Analytics</a>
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
                <h2 class="fw-bold mb-1">CRM Analytics</h2>
                <div class="text-muted">Expected vs Won revenue, closing performance and stage conversion</div>
            </div>
        </header>

        <?php if (!$hasCrmColumns): ?>
            <div class="alert alert-warning">
                CRM fields are not enabled in your database yet. Please run <strong>database/migrations/migration_add_crm_fields.sql</strong>.
            </div>
        <?php endif; ?>

        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3 col-lg-2">
                <div class="card stat-card bg-stat-1 text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="kpi-label text-white-50">Won</div>
                            <div class="kpi-value">₹ <?php echo number_format($kpi['won'], 0); ?></div>
                        </div>
                        <i class="bi bi-trophy fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <div class="card stat-card bg-stat-2 text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="kpi-label text-white-50">Expected</div>
                            <div class="kpi-value">₹ <?php echo number_format($kpi['expected'], 0); ?></div>
                        </div>
                        <i class="bi bi-graph-up-arrow fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <div class="card stat-card bg-stat-3 text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="kpi-label text-white-50">Avg value</div>
                            <div class="kpi-value">₹ <?php echo number_format($kpi['avg_value'], 0); ?></div>
                        </div>
                        <i class="bi bi-cash-stack fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <div class="card stat-card bg-primary text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="kpi-label text-white-50"># won opportunities</div>
                            <div class="kpi-value"><?php echo intval($kpi['won_count']); ?></div>
                        </div>
                        <i class="bi bi-check2-circle fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <div class="card stat-card bg-info text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="kpi-label text-white-50">Most sold rep</div>
                            <div class="kpi-value" style="font-size: 1rem;"><?php echo htmlspecialchars($kpi['most_sold_rep']); ?></div>
                        </div>
                        <i class="bi bi-person-award fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <div class="card stat-card bg-success text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="kpi-label text-white-50">Team closing %</div>
                            <div class="kpi-value"><?php echo $kpi['team_closing_pct']; ?>%</div>
                        </div>
                        <i class="bi bi-percent fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <div class="card stat-card bg-warning text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="kpi-label text-white-50">Avg sales cycle</div>
                            <div class="kpi-value"><?php echo $kpi['avg_sales_cycle_days']; ?>d</div>
                        </div>
                        <i class="bi bi-calendar-event fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <div class="card stat-card bg-danger text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="kpi-label text-white-50">Total opportunities</div>
                            <div class="kpi-value"><?php echo $kpi['total_opportunities']; ?></div>
                        </div>
                        <i class="bi bi-folder fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pipeline Opportunities Table -->
        <div class="row g-3 mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Pipeline Opportunities</div>
                        <div class="text-muted small">All CRM data with edit access</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle table-sm">
                                <thead class="table-light">
                                    <tr>
                                        <th>Company</th>
                                        <th>Contact</th>
                                        <th>Contact Email</th>
                                        <th>Stage</th>
                                        <th class="text-end">Value</th>
                                        <th class="text-end">Probability</th>
                                        <th class="text-end">Expected Revenue</th>
                                        <th>Creation Date</th>
                                        <th>Expected Close</th>
                                        <th>Team Member</th>
                                        <th>Progress</th>
                                        <th>Last Interacted</th>
                                        <th>Next Step</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$hasCrmColumns): ?>
                                        <tr><td colspan="14" class="text-center text-muted py-4">CRM columns not available</td></tr>
                                    <?php else: ?>
                                        <?php
                                            $pipelineStmt = $pdo->query(
                                                "SELECT q.*, COALESCE(s.name, 'Unassigned') AS sales_person_name
                                                 FROM quotations q
                                                 LEFT JOIN sales_persons s ON q.sales_person_id = s.id
                                                 ORDER BY q.created_at DESC
                                                 LIMIT 100"
                                            );
                                            $pipelines = $pipelineStmt->fetchAll();
                                        ?>
                                        <?php if (empty($pipelines)): ?>
                                            <tr><td colspan="14" class="text-center text-muted py-4">No data</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($pipelines as $p): ?>
                                                <?php
                                                    $prob = isset($p['probability']) ? intval($p['probability']) : 0;
                                                    if ($prob < 0) { $prob = 0; }
                                                    if ($prob > 100) { $prob = 100; }
                                                    $value = floatval($p['grand_total'] ?? 0);
                                                    $expected = ($value * $prob) / 100.0;
                                                    $createdDate = !empty($p['created_at']) ? date('d-M-Y', strtotime($p['created_at'])) : '';
                                                    $expectedClose = !empty($p['expected_close_date']) ? date('d-M-Y', strtotime($p['expected_close_date'])) : '';
                                                    $lastInteracted = !empty($p['last_interacted_at']) ? date('d-M-Y', strtotime($p['last_interacted_at'])) : '';
                                                ?>
                                                <tr>
                                                    <td class="fw-semibold"><?php echo htmlspecialchars($p['customer_name'] ?? ''); ?></td>
                                                    <td><?php echo htmlspecialchars($p['contact_name'] ?? ''); ?></td>
                                                    <td><?php echo htmlspecialchars($p['contact_email'] ?? ''); ?></td>
                                                    <td>
                                                        <span class="badge <?php 
                                                            $stageClass = ['Won'=>'bg-success', 'Lost'=>'bg-danger', 'Lead'=>'bg-secondary', 'Contacted'=>'bg-info', 'Qualified'=>'bg-primary', 'Proposal made'=>'bg-warning text-dark', 'Fridge'=>'bg-light text-dark border'];
                                                            echo $stageClass[$p['crm_stage'] ?? 'Lead'] ?? 'bg-secondary';
                                                        ?>"><?php echo htmlspecialchars($p['crm_stage'] ?? 'Lead'); ?></span>
                                                    </td>
                                                    <td class="text-end">₹ <?php echo number_format($value, 0); ?></td>
                                                    <td class="text-end"><?php echo $prob; ?>%</td>
                                                    <td class="text-end fw-semibold">₹ <?php echo number_format($expected, 0); ?></td>
                                                    <td><?php echo $createdDate; ?></td>
                                                    <td><?php echo $expectedClose; ?></td>
                                                    <td><?php echo htmlspecialchars($p['sales_person_name']); ?></td>
                                                    <td>
                                                        <div class="progress" style="height: 8px; width: 60px;">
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
                                                            data-crm-stage="<?php echo htmlspecialchars($p['crm_stage'] ?? 'Lead'); ?>"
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
                                        <option value="Contacted">Contacted</option>
                                        <option value="Qualified">Qualified</option>
                                        <option value="Proposal made">Proposal made</option>
                                        <option value="Won">Won</option>
                                        <option value="Lost">Lost</option>
                                        <option value="Fridge">Fridge</option>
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

        <div class="row g-3 mb-4">
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Expected and Won revenue vs. Target</div>
                        <div class="text-muted small">Totals</div>
                    </div>
                    <div class="card-body">
                        <canvas id="totalBars" height="210"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Expected Revenue vs. Target per rep</div>
                        <div class="text-muted small">By rep</div>
                    </div>
                    <div class="card-body">
                        <canvas id="repBars" height="210"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Closing %</div>
                        <div class="text-muted small">By rep</div>
                    </div>
                    <div class="card-body">
                        <canvas id="closingChart" height="220"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Earnings per account</div>
                        <div class="text-muted small">Top</div>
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
                                    <?php if (!$hasCrmColumns): ?>
                                        <tr><td colspan="2" class="text-center text-muted py-3">No data</td></tr>
                                    <?php else: ?>
                                        <?php
                                            $accStmt = $pdo->query("SELECT customer_name, SUM(CASE WHEN crm_stage='Won' THEN grand_total ELSE 0 END) AS won_amount FROM quotations GROUP BY customer_name ORDER BY won_amount DESC LIMIT 10");
                                            $accRows = $accStmt->fetchAll();
                                        ?>
                                        <?php if (empty($accRows)): ?>
                                            <tr><td colspan="2" class="text-center text-muted py-3">No data</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($accRows as $r): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($r['customer_name']); ?></td>
                                                    <td class="text-end fw-semibold">₹ <?php echo number_format(floatval($r['won_amount'] ?? 0), 0); ?></td>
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
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Stage</div>
                        <div class="text-muted small">Opportunities</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Stage</th>
                                        <th class="text-end">#</th>
                                        <th class="text-end">Conversion to next stage</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($stageCounts)): ?>
                                        <tr><td colspan="3" class="text-center text-muted py-3">No data</td></tr>
                                    <?php else: ?>
                                        <?php
                                            $stages = array_keys($stageCounts);
                                            $orderedStages = $stages;
                                            usort($orderedStages, function ($a, $b) { return stage_order_key($a) <=> stage_order_key($b); });

                                            $nextMap = [];
                                            for ($i = 0; $i < count($orderedStages); $i++) {
                                                $nextMap[$orderedStages[$i]] = $orderedStages[$i + 1] ?? null;
                                            }
                                        ?>
                                        <?php foreach ($orderedStages as $st): ?>
                                            <?php
                                                $count = intval($stageCounts[$st] ?? 0);
                                                $next = $nextMap[$st];
                                                $nextCount = $next ? intval($stageCounts[$next] ?? 0) : 0;
                                                $conversion = ($count > 0 && $next) ? round(($nextCount / $count) * 100) : 0;
                                            ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($st); ?></td>
                                                <td class="text-end fw-semibold"><?php echo $count; ?></td>
                                                <td class="text-end"><?php echo $next ? ($conversion . '%') : '-'; ?></td>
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

        <div class="row g-3">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Team</div>
                        <div class="text-muted small">Target / Won / Expected</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Team</th>
                                        <th class="text-end">Target</th>
                                        <th class="text-end">Won</th>
                                        <th class="text-end">Expected</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($expectedByRep) && empty($wonByRep) && empty($targetByRep)): ?>
                                        <tr><td colspan="4" class="text-center text-muted py-3">No data</td></tr>
                                    <?php else: ?>
                                        <?php
                                            $reps = array_unique(array_merge(array_keys($expectedByRep), array_keys($wonByRep), array_keys($targetByRep)));
                                            sort($reps);
                                        ?>
                                        <?php foreach ($reps as $rep): ?>
                                            <tr>
                                                <td class="fw-semibold"><?php echo htmlspecialchars($rep); ?></td>
                                                <td class="text-end">₹ <?php echo number_format(floatval($targetByRep[$rep] ?? 0), 0); ?></td>
                                                <td class="text-end fw-semibold">₹ <?php echo number_format(floatval($wonByRep[$rep] ?? 0), 0); ?></td>
                                                <td class="text-end">₹ <?php echo number_format(floatval($expectedByRep[$rep] ?? 0), 0); ?></td>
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
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
    <script>
        (function () {
            const hasData = <?php echo $hasCrmColumns ? 'true' : 'false'; ?>;

            const expectedTotal = <?php echo json_encode(floatval($kpi['expected'] ?? 0)); ?>;
            const wonTotal = <?php echo json_encode(floatval($kpi['won'] ?? 0)); ?>;
            const targetTotal = <?php echo json_encode(array_sum(array_map('floatval', array_values($targetByRep)))); ?>;

            const reps = <?php echo json_encode(array_values(array_keys($expectedByRep))); ?>;
            const expectedByRep = <?php echo json_encode(array_values($expectedByRep)); ?>;
            const wonByRep = <?php echo json_encode(array_values($wonByRep)); ?>;
            const targetByRep = <?php echo json_encode(array_values($targetByRep)); ?>;

            const closingLabels = <?php echo json_encode(array_values(array_keys($closingByRep))); ?>;
            const closingData = <?php echo json_encode(array_values($closingByRep)); ?>;

            if (hasData) {
                const totalCtx = document.getElementById('totalBars');
                if (totalCtx) {
                    new Chart(totalCtx, {
                        type: 'bar',
                        data: {
                            labels: ['Expected', 'Won', 'Target'],
                            datasets: [{
                                label: 'Revenue',
                                data: [expectedTotal, wonTotal, targetTotal],
                                backgroundColor: [
                                    'rgba(99, 102, 241, 0.55)',
                                    'rgba(25, 135, 84, 0.55)',
                                    'rgba(148, 163, 184, 0.55)'
                                ],
                                borderColor: [
                                    'rgba(99, 102, 241, 0.95)',
                                    'rgba(25, 135, 84, 0.95)',
                                    'rgba(148, 163, 184, 0.95)'
                                ],
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            plugins: { legend: { display: false } },
                            scales: {
                                y: {
                                    ticks: {
                                        callback: function (v) { return '₹ ' + v; }
                                    }
                                }
                            }
                        }
                    });
                }

                const repCtx = document.getElementById('repBars');
                if (repCtx) {
                    new Chart(repCtx, {
                        data: {
                            labels: reps,
                            datasets: [
                                {
                                    type: 'bar',
                                    label: 'Expected',
                                    data: expectedByRep,
                                    backgroundColor: 'rgba(99, 102, 241, 0.45)',
                                    borderColor: 'rgba(99, 102, 241, 0.9)',
                                    borderWidth: 1
                                },
                                {
                                    type: 'bar',
                                    label: 'Won',
                                    data: wonByRep,
                                    backgroundColor: 'rgba(25, 135, 84, 0.35)',
                                    borderColor: 'rgba(25, 135, 84, 0.9)',
                                    borderWidth: 1
                                },
                                {
                                    type: 'line',
                                    label: 'Target',
                                    data: targetByRep,
                                    borderColor: 'rgba(236, 72, 153, 0.9)',
                                    backgroundColor: 'rgba(236, 72, 153, 0.15)',
                                    tension: 0.35,
                                    fill: false,
                                    pointRadius: 3
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            plugins: { legend: { position: 'bottom' } },
                            scales: {
                                y: {
                                    ticks: {
                                        callback: function (v) { return '₹ ' + v; }
                                    }
                                }
                            }
                        }
                    });
                }

                const closeCtx = document.getElementById('closingChart');
                if (closeCtx) {
                    new Chart(closeCtx, {
                        type: 'bar',
                        data: {
                            labels: closingLabels,
                            datasets: [{
                                label: 'Closing %',
                                data: closingData,
                                backgroundColor: 'rgba(13, 202, 240, 0.35)',
                                borderColor: 'rgba(13, 202, 240, 0.9)',
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            plugins: { legend: { display: false } },
                            scales: {
                                y: {
                                    min: 0,
                                    max: 100,
                                    ticks: {
                                        callback: function (v) { return v + '%'; }
                                    }
                                }
                            }
                        }
                    });
                }
            }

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

                    document.getElementById('crmQuotationId').value = qid;
                    document.getElementById('crmStage').value = stage;
                    document.getElementById('crmProbability').value = prob;
                    document.getElementById('crmExpectedCloseDate').value = expectedClose;
                    document.getElementById('crmLastInteractedAt').value = toDatetimeLocal(lastInteracted);
                    document.getElementById('crmNextStep').value = nextStep;
                    document.getElementById('crmContactName').value = contactName;
                    document.getElementById('crmContactEmail').value = contactEmail;
                });
            }
        })();
    </script>
</body>

</html>

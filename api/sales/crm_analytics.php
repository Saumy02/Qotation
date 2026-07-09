<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Setting.php';
require_once '../models/Quotation.php';
require_once '../helpers/auth.php';
require_login();

if (has_role('admin')) {
    header('Location: ' . BASE_URL . 'admin/crm_analytics.php');
    exit;
}

// Redirect to dashboard CRM section
header('Location: ' . BASE_URL . 'sales/dashboard.php#crm');
exit;

$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

$quotationModel = new Quotation($pdo);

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
    'avg_sales_cycle_days' => 0,
    'my_closing_pct' => 0
];

$stageCounts = [];

if ($hasCrmColumns) {
    $kpiStmt = $pdo->prepare(
        "SELECT 
            SUM(CASE WHEN crm_stage = 'Won' THEN grand_total ELSE 0 END) AS won_amount,
            SUM(grand_total * (LEAST(GREATEST(COALESCE(probability,0),0),100) / 100)) AS expected_amount,
            AVG(grand_total) AS avg_value,
            SUM(CASE WHEN crm_stage = 'Won' THEN 1 ELSE 0 END) AS won_count,
            COUNT(*) AS total_count,
            AVG(CASE WHEN crm_stage = 'Won' AND expected_close_date IS NOT NULL THEN DATEDIFF(expected_close_date, DATE(created_at)) ELSE NULL END) AS avg_cycle
        FROM quotations
        WHERE user_id = ?"
    );
    $kpiStmt->execute([$_SESSION['user_id']]);
    $row = $kpiStmt->fetch();

    $kpi['won'] = floatval($row['won_amount'] ?? 0);
    $kpi['expected'] = floatval($row['expected_amount'] ?? 0);
    $kpi['avg_value'] = floatval($row['avg_value'] ?? 0);
    $kpi['won_count'] = intval($row['won_count'] ?? 0);
    $kpi['total_opportunities'] = intval($row['total_count'] ?? 0);
    $kpi['avg_sales_cycle_days'] = intval(round(floatval($row['avg_cycle'] ?? 0)));
    
    $totalCount = intval($row['total_count'] ?? 0);
    $wonCount = intval($row['won_count'] ?? 0);
    $kpi['my_closing_pct'] = $totalCount > 0 ? round(($wonCount / $totalCount) * 100) : 0;

    $stageStmt = $pdo->prepare("SELECT COALESCE(NULLIF(crm_stage, ''), 'Lead') AS st, COUNT(*) AS c FROM quotations WHERE user_id = ? GROUP BY COALESCE(NULLIF(crm_stage, ''), 'Lead')");
    $stageStmt->execute([$_SESSION['user_id']]);
    foreach ($stageStmt->fetchAll() as $r) {
        $stageCounts[$r['st']] = intval($r['c']);
    }
}

function stage_order_key_sales($stage)
{
    $map = [
        'Lead' => 1,
        'Contacted' => 2,
        'Qualified' => 3,
        'Proposal made' => 4,
        'Demo' => 5,
        'Won' => 6,
        'Lost' => 7,
        'Fridge' => 8
    ];
    return $map[$stage] ?? 99;
}

uksort($stageCounts, function ($a, $b) {
    return stage_order_key_sales($a) <=> stage_order_key_sales($b);
});
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CRM Dashboard | <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        /* Force dark mode text visibility - align with sales theme */
        [data-theme="dark"] .stat-card,
        [data-theme="dark"] .stat-card * {
            color: #ffffff !important;
        }
        [data-theme="dark"] table thead th {
            background-color: #1e293b !important;
            color: #ffffff !important;
        }
        [data-theme="dark"] table tbody td {
            color: #f1f5f9 !important;
        }
        .kpi-label {
            color: rgba(100, 116, 139, 0.9);
            font-size: 0.9rem;
        }
        [data-theme="dark"] .kpi-label {
            color: rgba(226, 232, 240, 0.85);
        }
        .progress-bar {
            transition: width 0.3s ease;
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
            <a class="nav-link" href="pipeline.php"><i class="bi bi-plus-circle"></i> Pipeline</a>
            <a class="nav-link active" href="crm.php"><i class="bi bi-graph-up"></i> Analytics</a>
            <a class="nav-link" href="demos.php"><i class="bi bi-laptop"></i> Demos</a>
            <a class="nav-link" href="history.php"><i class="bi bi-file-earmark-text"></i> Quotation</a>
            <a class="nav-link" href="clients.php"><i class="bi bi-people"></i> Clients & Partners</a>
            <a class="nav-link" href="settings.php"><i class="bi bi-gear"></i> Settings</a>
            <div class="nav-divider"></div>
            <a class="nav-link nav-logout" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>

    <div class="main-content">
        <header class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
            <div>
                <h2 class="fw-bold mb-1">CRM Analytics</h2>
                <p class="text-muted mb-0">Your expected vs won revenue</p>
            </div>
            <div class="user-info text-end">
                <span class="d-block fw-semibold"><?php echo $_SESSION['user_name']; ?></span>
                <small class="badge bg-success">Sales Representative</small>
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
                            <div class="kpi-label text-white-50"># won</div>
                            <div class="kpi-value"><?php echo intval($kpi['won_count']); ?></div>
                        </div>
                        <i class="bi bi-check2-circle fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <div class="card stat-card bg-success text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="kpi-label text-white-50">My closing %</div>
                            <div class="kpi-value"><?php echo $kpi['my_closing_pct']; ?>%</div>
                        </div>
                        <i class="bi bi-percent fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <div class="card stat-card bg-warning text-white h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="kpi-label text-white-50">Avg cycle</div>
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
                            <div class="kpi-label text-white-50">Opportunities</div>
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
                        <div class="fw-bold">My Pipeline</div>
                        <div class="text-muted small">Edit your CRM data</div>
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
                                        <th class="text-end">Expected</th>
                                        <th>Created</th>
                                        <th>Expected Close</th>
                                        <th>Progress</th>
                                        <th>Last Interacted</th>
                                        <th>Next Step</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$hasCrmColumns): ?>
                                        <tr><td colspan="13" class="text-center text-muted py-4">CRM columns not available</td></tr>
                                    <?php else: ?>
                                        <?php
                                            $pipelineStmt = $pdo->prepare(
                                                "SELECT q.*, COALESCE(s.name, 'Me') AS sales_person_name
                                                 FROM quotations q
                                                 LEFT JOIN sales_persons s ON q.sales_person_id = s.id
                                                 WHERE q.user_id = ?
                                                 ORDER BY q.created_at DESC
                                                 LIMIT 100"
                                            );
                                            $pipelineStmt->execute([$_SESSION['user_id']]);
                                            $pipelines = $pipelineStmt->fetchAll();
                                        ?>
                                        <?php if (empty($pipelines)): ?>
                                            <tr><td colspan="13" class="text-center text-muted py-4">No data</td></tr>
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
                                                            $stageClass = ['Won'=>'bg-success', 'Lost'=>'bg-danger', 'Lead'=>'bg-secondary', 'Contacted'=>'bg-info', 'Qualified'=>'bg-primary', 'Proposal made'=>'bg-warning text-dark', 'Demo'=>'bg-purple text-white', 'Fridge'=>'bg-light text-dark border'];
                                                            echo $stageClass[$p['crm_stage'] ?? 'Lead'] ?? 'bg-secondary';
                                                        ?>"><?php echo htmlspecialchars($p['crm_stage'] ?? 'Lead'); ?></span>
                                                    </td>
                                                    <td class="text-end">₹ <?php echo number_format($value, 0); ?></td>
                                                    <td class="text-end"><?php echo $prob; ?>%</td>
                                                    <td class="text-end fw-semibold">₹ <?php echo number_format($expected, 0); ?></td>
                                                    <td><?php echo $createdDate; ?></td>
                                                    <td><?php echo $expectedClose; ?></td>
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
                                                            CRM
                                                        </button>
                                                        <a href="edit_quotation.php?id=<?php echo $p['id']; ?>" class="btn btn-sm btn-outline-secondary">
                                                            Edit
                                                        </a>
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
                                        <option value="Demo">Demo</option>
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

        <!-- Charts and Tables Row -->
        <div class="row g-3 mb-4">
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div class="fw-bold">My Performance</div>
                        <div class="text-muted small">Expected vs Won</div>
                    </div>
                    <div class="card-body">
                        <?php if (!$hasCrmColumns): ?>
                            <div class="text-muted">CRM data not available</div>
                        <?php else: ?>
                            <canvas id="myRevChart" height="200"></canvas>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Stage Distribution</div>
                        <div class="text-muted small">Opportunities</div>
                    </div>
                    <div class="card-body">
                        <?php if (!$hasCrmColumns): ?>
                            <div class="text-muted">CRM data not available</div>
                        <?php else: ?>
                            <canvas id="stageChart" height="200"></canvas>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div class="fw-bold">Stage Breakdown</div>
                        <div class="text-muted small">Count</div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Stage</th>
                                        <th class="text-end">#</th>
                                        <th class="text-end">Conv %</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($stageCounts)): ?>
                                        <tr><td colspan="3" class="text-center text-muted py-3">No data</td></tr>
                                    <?php else: ?>
                                        <?php
                                            $stages = array_keys($stageCounts);
                                            $orderedStages = $stages;
                                            usort($orderedStages, function ($a, $b) { return stage_order_key_sales($a) <=> stage_order_key_sales($b); });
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

    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
    <script>
        (function () {
            const hasData = <?php echo $hasCrmColumns ? 'true' : 'false'; ?>;
            if (!hasData) return;

            const expected = <?php echo json_encode(floatval($kpi['expected'] ?? 0)); ?>;
            const won = <?php echo json_encode(floatval($kpi['won'] ?? 0)); ?>;

            // Revenue chart
            const revCtx = document.getElementById('myRevChart');
            if (revCtx) {
                new Chart(revCtx, {
                    type: 'bar',
                    data: {
                        labels: ['Expected', 'Won'],
                        datasets: [{
                            label: 'Revenue',
                            data: [expected, won],
                            backgroundColor: [
                                'rgba(99, 102, 241, 0.55)',
                                'rgba(25, 135, 84, 0.55)'
                            ],
                            borderColor: [
                                'rgba(99, 102, 241, 0.95)',
                                'rgba(25, 135, 84, 0.95)'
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

            // Stage doughnut chart
            const stageCtx = document.getElementById('stageChart');
            if (stageCtx) {
                const stageLabels = <?php echo json_encode(array_values(array_keys($stageCounts))); ?>;
                const stageData = <?php echo json_encode(array_values($stageCounts)); ?>;
                
                new Chart(stageCtx, {
                    type: 'doughnut',
                    data: {
                        labels: stageLabels,
                        datasets: [{
                            data: stageData,
                            backgroundColor: [
                                'rgba(13, 110, 253, 0.75)',
                                'rgba(13, 202, 240, 0.75)',
                                'rgba(99, 102, 241, 0.75)',
                                'rgba(255, 193, 7, 0.75)',
                                'rgba(139, 92, 246, 0.75)', // Demo color
                                'rgba(25, 135, 84, 0.75)',
                                'rgba(220, 53, 69, 0.75)',
                                'rgba(108, 117, 125, 0.75)'
                            ],
                            borderWidth: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: { legend: { position: 'bottom' } },
                        cutout: '70%'
                    }
                });
            }

            // Modal handling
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

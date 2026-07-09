<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_once '../models/SalesPerson.php';
require_once '../models/Setting.php';
require_login();
require_admin();

$quotationModel = new Quotation($pdo);
$salesPersonModel = new SalesPerson($pdo);
$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

$csrf_token = generate_csrf_token();

$filters = [
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'sales_person_id' => $_GET['sales_person_id'] ?? '',
    'crm_stage' => $_GET['crm_stage'] ?? ''
];

$allowedStages = ['', 'Lead', 'Contacted', 'Qualified', 'Proposal made', 'Demo', 'Won', 'Lost', 'Fridge'];
if (!in_array($filters['crm_stage'], $allowedStages, true)) {
    $filters['crm_stage'] = '';
}

try {
    $quotations = $quotationModel->getAll($filters);
    $salesPersons = $salesPersonModel->getAll();
} catch (Exception $e) {
    error_log('Error in crm_pipeline: ' . $e->getMessage());
    $quotations = [];
    $salesPersons = [];
}

function crm_stage_badge_class($stage)
{
    switch ($stage) {
        case 'Won':
            return 'bg-success';
        case 'Lost':
            return 'bg-danger';
        case 'Qualified':
            return 'bg-primary';
        case 'Contacted':
            return 'bg-info text-dark';
        case 'Proposal made':
            return 'bg-warning text-dark';
        case 'Demo':
            return 'bg-purple text-white';
        case 'Fridge':
            return 'bg-secondary';
        case 'Lead':
        default:
            return 'bg-dark';
    }
}

function crm_progress_percent($stage)
{
    switch ($stage) {
        case 'Lead':
            return 10;
        case 'Contacted':
            return 30;
        case 'Qualified':
            return 55;
        case 'Proposal made':
            return 75;
        case 'Demo':
            return 85;
        case 'Won':
            return 100;
        case 'Lost':
            return 100;
        case 'Fridge':
            return 5;
        default:
            return 0;
    }
}

function crm_progress_bar_class($stage)
{
    switch ($stage) {
        case 'Won':
            return 'bg-success';
        case 'Lost':
            return 'bg-danger';
        case 'Proposal made':
            return 'bg-warning';
        case 'Demo':
            return 'bg-purple';
        case 'Qualified':
            return 'bg-primary';
        case 'Contacted':
            return 'bg-info';
        case 'Fridge':
            return 'bg-secondary';
        case 'Lead':
        default:
            return 'bg-dark';
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CRM Pipeline | <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .crm-progress-wrap {
            width: 140px;
        }
        .crm-progress-wrap .progress {
            height: 10px;
            border-radius: 999px;
            background: rgba(100, 116, 139, 0.18);
        }
        [data-theme="dark"] .crm-progress-wrap .progress {
            background: rgba(148, 163, 184, 0.22);
        }
        .table thead th {
            white-space: nowrap;
        }
        .text-small {
            font-size: 0.85rem;
        }
        .value-cell {
            white-space: nowrap;
        }
        .date-cell {
            white-space: nowrap;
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
            <a class="nav-link active" href="crm_pipeline.php"><i class="bi bi-table"></i> Pipeline</a>
            <a class="nav-link" href="queries.php"><i class="bi bi-chat-left-quote"></i> Queries</a>
            <a class="nav-link" href="dashboard.php#crm"><i class="bi bi-graph-up"></i> Analytics</a>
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
                <h2 class="fw-bold mb-1">CRM Pipeline</h2>
                <div class="text-muted">Opportunity-style view for quotations</div>
            </div>
        </header>

        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label small">From Date</label>
                        <input type="date" name="date_from" class="form-control" value="<?php echo htmlspecialchars($filters['date_from']); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">To Date</label>
                        <input type="date" name="date_to" class="form-control" value="<?php echo htmlspecialchars($filters['date_to']); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Sales Person</label>
                        <select name="sales_person_id" class="form-select">
                            <option value="">All Persons</option>
                            <?php foreach ($salesPersons as $sp): ?>
                                <option value="<?php echo $sp['id']; ?>" <?php echo ($filters['sales_person_id'] == $sp['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($sp['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Stage</label>
                        <select name="crm_stage" class="form-select">
                            <option value="" <?php echo ($filters['crm_stage'] === '') ? 'selected' : ''; ?>>All Stages</option>
                            <option value="Lead" <?php echo ($filters['crm_stage'] === 'Lead') ? 'selected' : ''; ?>>Lead</option>
                            <option value="Contacted" <?php echo ($filters['crm_stage'] === 'Contacted') ? 'selected' : ''; ?>>Contacted</option>
                            <option value="Qualified" <?php echo ($filters['crm_stage'] === 'Qualified') ? 'selected' : ''; ?>>Qualified</option>
                            <option value="Proposal made" <?php echo ($filters['crm_stage'] === 'Proposal made') ? 'selected' : ''; ?>>Proposal made</option>
                            <option value="Demo" <?php echo ($filters['crm_stage'] === 'Demo') ? 'selected' : ''; ?>>Demo</option>
                            <option value="Won" <?php echo ($filters['crm_stage'] === 'Won') ? 'selected' : ''; ?>>Won</option>
                            <option value="Lost" <?php echo ($filters['crm_stage'] === 'Lost') ? 'selected' : ''; ?>>Lost</option>
                            <option value="Fridge" <?php echo ($filters['crm_stage'] === 'Fridge') ? 'selected' : ''; ?>>Fridge</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end gap-2">
                        <button type="submit" class="btn btn-primary w-100">Filter</button>
                        <a href="crm_pipeline.php" class="btn btn-outline-secondary w-100">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle crm-table">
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
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($quotations)): ?>
                                <tr>
                                    <td colspan="13" class="text-center py-4">
                                        <div class="text-muted">
                                            <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                                            No records found
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($quotations as $q): ?>
                                    <?php
                                        $stage = $q['crm_stage'] ?? 'Lead';
                                        $prob = isset($q['probability']) ? intval($q['probability']) : 0;
                                        if ($prob < 0) { $prob = 0; }
                                        if ($prob > 100) { $prob = 100; }

                                        $value = floatval($q['grand_total'] ?? 0);
                                        $expectedRevenue = ($value * $prob) / 100.0;

                                        $expectedClose = $q['expected_close_date'] ?? null;
                                        $lastInteracted = $q['last_interacted_at'] ?? null;

                                        $progress = crm_progress_percent($stage);
                                        $progressClass = crm_progress_bar_class($stage);
                                    ?>
                                    <tr>
                                        <td class="fw-semibold"><?php echo htmlspecialchars($q['customer_name'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($q['contact_name'] ?? ''); ?></td>
                                        <td class="text-small"><?php echo htmlspecialchars($q['contact_email'] ?? ''); ?></td>
                                        <td>
                                            <span class="badge <?php echo crm_stage_badge_class($stage); ?>">
                                                <?php echo htmlspecialchars($stage); ?>
                                            </span>
                                        </td>
                                        <td class="text-end fw-bold value-cell">₹ <?php echo number_format($value, 2); ?></td>
                                        <td class="text-end value-cell"><?php echo $prob; ?>%</td>
                                        <td class="text-end fw-semibold value-cell">₹ <?php echo number_format($expectedRevenue, 2); ?></td>
                                        <td class="date-cell"><?php echo !empty($q['created_at']) ? date('d-M-Y', strtotime($q['created_at'])) : ''; ?></td>
                                        <td class="date-cell" style="color:#dc3545;">
                                            <?php echo !empty($expectedClose) ? date('d-M-Y', strtotime($expectedClose)) : ''; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($q['sales_person_id'])): ?>
                                                <a href="sales_person_profile.php?sp_id=<?php echo intval($q['sales_person_id']); ?>" class="text-decoration-none">
                                                    <?php echo htmlspecialchars($q['sales_person_name'] ?? ''); ?>
                                                </a>
                                            <?php else: ?>
                                                <?php echo htmlspecialchars($q['sales_person_name'] ?? ''); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="crm-progress-wrap">
                                                <div class="progress" role="progressbar" aria-valuenow="<?php echo $progress; ?>" aria-valuemin="0" aria-valuemax="100">
                                                    <div class="progress-bar <?php echo $progressClass; ?>" style="width: <?php echo $progress; ?>%"></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="date-cell">
                                            <?php echo !empty($lastInteracted) ? date('n/j/Y', strtotime($lastInteracted)) : ''; ?>
                                        </td>
                                        <td class="text-small"><?php echo htmlspecialchars($q['next_step'] ?? ''); ?></td>
                                        <td>
                                            <button type="button"
                                                class="btn btn-sm btn-outline-secondary"
                                                data-bs-toggle="modal"
                                                data-bs-target="#crmEditModal"
                                                data-quotation-id="<?php echo intval($q['id']); ?>"
                                                data-crm-stage="<?php echo htmlspecialchars($stage); ?>"
                                                data-probability="<?php echo htmlspecialchars($prob); ?>"
                                                data-expected-close-date="<?php echo htmlspecialchars($expectedClose ?? ''); ?>"
                                                data-last-interacted-at="<?php echo htmlspecialchars($lastInteracted ?? ''); ?>"
                                                data-next-step="<?php echo htmlspecialchars($q['next_step'] ?? ''); ?>"
                                                data-contact-name="<?php echo htmlspecialchars($q['contact_name'] ?? ''); ?>"
                                                data-contact-email="<?php echo htmlspecialchars($q['contact_email'] ?? ''); ?>">
                                                Edit
                                            </button>
                                            <a href="../sales/edit_quotation.php?id=<?php echo $q['id']; ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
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

    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
    <script>
        (function () {
            const modal = document.getElementById('crmEditModal');
            if (!modal) return;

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
        })();
    </script>
</body>

</html>

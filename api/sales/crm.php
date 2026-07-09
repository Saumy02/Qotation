<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_once '../models/Setting.php';
require_login();

$status = $_GET['status'] ?? '';
$allowedStatuses = ['', 'New', 'Follow-up', 'Won', 'Lost', 'On Hold'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

$quotationModel = new Quotation($pdo);
$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

$statusFilter = $_GET['status'] ?? '';
$allowedStatuses = ['', 'New', 'Follow-up', 'Won', 'Lost', 'On Hold'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

// Get quotations for current sales person only
$salesPersonId = $_SESSION['sales_person_id'] ?? null;
$userId = $_SESSION['user_id'] ?? null;

$quotations = $quotationModel->getAll();

// Filter by sales person
if ($salesPersonId) {
    $quotations = array_values(array_filter($quotations, function ($q) use ($salesPersonId) {
        return intval($q['sales_person_id'] ?? 0) === intval($salesPersonId);
    }));
} elseif ($userId) {
    $quotations = array_values(array_filter($quotations, function ($q) use ($userId) {
        return intval($q['user_id'] ?? 0) === intval($userId);
    }));
}

// Apply status filter
if ($statusFilter !== '') {
    $quotations = array_values(array_filter($quotations, function ($q) use ($statusFilter) {
        return ($q['status'] ?? 'New') === $statusFilter;
    }));
}

function crm_status_badge_class($status)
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
        case 'New':
        default:
            return 'bg-primary';
    }
}

$counts = [
    'New' => 0,
    'Follow-up' => 0,
    'Won' => 0,
    'Lost' => 0,
    'On Hold' => 0
];

foreach ($quotations as $q) {
    $st = $q['status'] ?? 'New';
    if (isset($counts[$st])) {
        $counts[$st]++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CRM | <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <?php require_once '../helpers/user_theme.php'; ?>
    <style>
        .crm-hero {
            background: linear-gradient(135deg, rgba(99, 102, 241, 0.12), rgba(168, 85, 247, 0.10));
            border: 1px solid rgba(99, 102, 241, 0.15);
        }
        [data-theme="dark"] .crm-hero {
            background: linear-gradient(135deg, rgba(99, 102, 241, 0.18), rgba(236, 72, 153, 0.10));
            border-color: rgba(255, 255, 255, 0.08);
        }
        .filter-pill {
            border-radius: 999px;
        }
        .filter-pill.active {
            border-color: rgba(99, 102, 241, 0.6) !important;
            box-shadow: 0 6px 18px rgba(99, 102, 241, 0.18);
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
        <div class="card crm-hero mb-4">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <div class="text-muted small">My Pipeline Overview</div>
                        <h2 class="fw-bold mb-1">My CRM Dashboard</h2>
                        <div class="text-muted">Track my quotation status and pipeline movement</div>
                    </div>
                    <form method="GET" class="d-flex align-items-center gap-2">
                        <label class="small text-muted">Status</label>
                        <select class="form-select form-select-sm" name="status" onchange="this.form.submit()">
                            <option value="" <?php echo ($statusFilter === '') ? 'selected' : ''; ?>>All</option>
                            <option value="New" <?php echo ($statusFilter === 'New') ? 'selected' : ''; ?>>New</option>
                            <option value="Follow-up" <?php echo ($statusFilter === 'Follow-up') ? 'selected' : ''; ?>>Follow-up</option>
                            <option value="Won" <?php echo ($statusFilter === 'Won') ? 'selected' : ''; ?>>Won</option>
                            <option value="Lost" <?php echo ($statusFilter === 'Lost') ? 'selected' : ''; ?>>Lost</option>
                            <option value="On Hold" <?php echo ($statusFilter === 'On Hold') ? 'selected' : ''; ?>>On Hold</option>
                        </select>
                        <a class="btn btn-outline-secondary btn-sm" href="crm.php">Reset</a>
                    </form>
                </div>

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <a class="btn btn-sm btn-outline-primary filter-pill <?php echo ($statusFilter === '') ? 'active' : ''; ?>" href="crm.php">All</a>
                    <a class="btn btn-sm btn-outline-primary filter-pill <?php echo ($statusFilter === 'New') ? 'active' : ''; ?>" href="crm.php?status=New">New</a>
                    <a class="btn btn-sm btn-outline-primary filter-pill <?php echo ($statusFilter === 'Follow-up') ? 'active' : ''; ?>" href="crm.php?status=Follow-up">Follow-up</a>
                    <a class="btn btn-sm btn-outline-primary filter-pill <?php echo ($statusFilter === 'Won') ? 'active' : ''; ?>" href="crm.php?status=Won">Won</a>
                    <a class="btn btn-sm btn-outline-primary filter-pill <?php echo ($statusFilter === 'Lost') ? 'active' : ''; ?>" href="crm.php?status=Lost">Lost</a>
                    <a class="btn btn-sm btn-outline-primary filter-pill <?php echo ($statusFilter === 'On Hold') ? 'active' : ''; ?>" href="crm.php?status=On%20Hold">On Hold</a>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-2">
                <div class="card stat-card bg-stat-1 text-white">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="text-white-50 small">New</div>
                            <div class="fw-bold fs-4"><?php echo intval($counts['New']); ?></div>
                        </div>
                        <i class="bi bi-plus-circle fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stat-card bg-stat-2 text-white">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="text-white-50 small">Follow-up</div>
                            <div class="fw-bold fs-4"><?php echo intval($counts['Follow-up']); ?></div>
                        </div>
                        <i class="bi bi-telephone fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stat-card bg-stat-3 text-white">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="text-white-50 small">Won</div>
                            <div class="fw-bold fs-4"><?php echo intval($counts['Won']); ?></div>
                        </div>
                        <i class="bi bi-trophy fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stat-card bg-danger text-white">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="text-white-50 small">Lost</div>
                            <div class="fw-bold fs-4"><?php echo intval($counts['Lost']); ?></div>
                        </div>
                        <i class="bi bi-x-circle fs-2 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stat-card bg-warning text-dark">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="text-dark small" style="opacity:0.7;">On Hold</div>
                            <div class="fw-bold fs-4"><?php echo intval($counts['On Hold']); ?></div>
                        </div>
                        <i class="bi bi-pause-circle fs-2" style="opacity:0.5;"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Quotation No</th>
                                <th>Customer</th>
                                <th>Partner</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th class="text-end">Amount</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($quotations)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                                        No quotations found
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($quotations as $q): ?>
                                    <tr>
                                        <td class="fw-semibold"><?php echo $q['quotation_no']; ?></td>
                                        <td>
                                            <?php if (!empty($q['customer_company_name'])): ?>
                                            <div class="fw-semibold text-primary"><?php echo htmlspecialchars($q['customer_company_name']); ?></div>
                                            <?php endif; ?>
                                            <div class="fw-semibold"><?php echo $q['customer_name']; ?></div>
                                        </td>
                                        <td>
                                            <?php if (!empty($q['partner_name'])): ?>
                                            <?php if (!empty($q['partner_company_name'])): ?>
                                            <div class="fw-semibold text-info"><?php echo htmlspecialchars($q['partner_company_name']); ?></div>
                                            <?php endif; ?>
                                            <div class="fw-semibold"><?php echo $q['partner_name']; ?></div>
                                            <?php else: ?>
                                            <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php $st = $q['status'] ?? 'New'; ?>
                                            <span class="badge <?php echo crm_status_badge_class($st); ?>">
                                                <?php echo htmlspecialchars($st); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('d M Y', strtotime($q['created_at'])); ?></td>
                                        <td class="text-end fw-bold">₹ <?php echo number_format($q['grand_total'], 2); ?></td>
                                        <td>
                                            <a class="btn btn-sm btn-outline-secondary" href="view_quotation.php?id=<?php echo $q['id']; ?>">View</a>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
</body>

</html>

<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_once '../models/Setting.php';
require_login();

// Redirect admin to admin dashboard if they land here
if (has_role('admin')) {
    header('Location: ' . BASE_URL . 'admin/dashboard.php');
    exit;
}

$quotationModel = new Quotation($pdo);
$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

// Get sales person ID for current user
$salesPersonStmt = $pdo->prepare("SELECT id FROM sales_persons WHERE email = ? LIMIT 1");
$salesPersonStmt->execute([$_SESSION['user_email'] ?? '']);
$salesPerson = $salesPersonStmt->fetch();
$salesPersonId = $salesPerson ? intval($salesPerson['id']) : null;

// Check for CRM columns
$hasCrmColumns = false;
try {
    $checkCrm = $pdo->query("SHOW COLUMNS FROM quotations LIKE 'crm_stage'");
    $hasCrmColumns = $checkCrm && $checkCrm->rowCount() > 0;
} catch (Exception $e) { $hasCrmColumns = false; }

$myQuotations = $quotationModel->getByUserId($_SESSION['user_id'], $salesPersonId);

// Date filter
$fromDate = isset($_GET['from_date']) ? $_GET['from_date'] : '';
$toDate = isset($_GET['to_date']) ? $_GET['to_date'] : '';

// Filter quotations by date range if provided
if (!empty($fromDate) || !empty($toDate)) {
    $filteredQuotations = [];
    foreach ($myQuotations as $q) {
        $qDate = date('Y-m-d', strtotime($q['created_at']));
        $include = true;
        if (!empty($fromDate) && $qDate < $fromDate) {
            $include = false;
        }
        if (!empty($toDate) && $qDate > $toDate) {
            $include = false;
        }
        if ($include) {
            $filteredQuotations[] = $q;
        }
    }
    $myQuotations = $filteredQuotations;
}

// Handle Excel Export
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="quotations_' . date('Y-m-d') . '.xls"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    echo "Quotation No\tCustomer\tPartner\tDate\tSubtotal\tGST Amount\tGrand Total\tStatus\tRemark\n";
    
    foreach ($myQuotations as $q) {
        echo $q['quotation_no'] . "\t";
        echo str_replace("\t", " ", $q['customer_name']) . "\t";
        echo str_replace("\t", " ", ($q['partner_name'] ?? '')) . "\t";
        echo date('d M Y', strtotime($q['created_at'])) . "\t";
        echo number_format($q['subtotal'], 2) . "\t";
        echo number_format($q['gst_amount'], 2) . "\t";
        echo number_format($q['grand_total'], 2) . "\t";
        echo ($q['status'] ?? 'New') . "\t";
        echo str_replace(["\t", "\n", "\r"], " ", ($q['remark'] ?? '')) . "\n";
    }
    exit;
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_remark') {
    verify_csrf_token($_POST['csrf_token']);

    $quotationId = intval($_POST['quotation_id'] ?? 0);
    $remark = $_POST['remark'] ?? '';
    $remark = is_string($remark) ? trim($remark) : '';

    if (strlen($remark) > 1000) {
        $message = '<div class="alert alert-warning">Remark is too long.</div>';
    } else {
        $ok = $quotationModel->updateRemarkBySalesUser($quotationId, $_SESSION['user_id'], ($remark === '' ? null : $remark), $salesPersonId);
        if ($ok) {
            $message = '<div class="alert alert-success">Remark updated.</div>';
        } else {
            $message = '<div class="alert alert-danger">Failed to update remark.</div>';
        }
    }

    $myQuotations = $quotationModel->getByUserId($_SESSION['user_id'], $salesPersonId);
}

// Basic stats for sales user
$totalQuotations = count($myQuotations);
$totalAmount = array_sum(array_column($myQuotations, 'grand_total'));
$csrf_token = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quotation History |
        <?php echo APP_NAME; ?>
    </title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <?php require_once '../helpers/user_theme.php'; ?>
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
            <a class="nav-link" href="crm.php"><i class="bi bi-graph-up"></i> Analytics</a>
            <a class="nav-link" href="demos.php"><i class="bi bi-laptop"></i> Demos</a>
            <a class="nav-link active" href="history.php"><i class="bi bi-file-earmark-text"></i> Quotation</a>
            <a class="nav-link" href="clients.php"><i class="bi bi-people"></i> Clients & Partners</a>
            <a class="nav-link" href="settings.php"><i class="bi bi-gear"></i> Settings</a>
            <div class="nav-divider"></div>
            <a class="nav-link nav-logout" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>

    <div class="main-content">
        <header class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
            <h2 class="fw-bold">Quotation History</h2>
            <div class="user-info">
                <span class="text-muted">Welcome, </span>
                <span class="fw-semibold">
                    <?php echo $_SESSION['user_name']; ?>
                </span>
            </div>
        </header>

        <?php echo $message; ?>

        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card stat-card bg-stat-1 text-white">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-white-50">Total Quotations</h6>
                            <h2 class="mb-0 fw-bold">
                                <?php echo $totalQuotations; ?>
                            </h2>
                        </div>
                        <i class="bi bi-file-earmark-text fs-1 opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card stat-card bg-stat-2 text-white">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="text-white-50">Total Amount</h6>
                            <h2 class="mb-0 fw-bold">₹
                                <?php echo number_format($totalAmount, 2); ?>
                            </h2>
                        </div>
                        <i class="bi bi-currency-rupee fs-1 opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0 fw-bold"><i class="bi bi-funnel"></i> Filter & Export</h5>
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">From Date</label>
                        <input type="date" name="from_date" class="form-control" value="<?php echo htmlspecialchars($fromDate); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">To Date</label>
                        <input type="date" name="to_date" class="form-control" value="<?php echo htmlspecialchars($toDate); ?>">
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-funnel"></i> Apply Filter
                        </button>
                        <?php if (!empty($fromDate) || !empty($toDate)): ?>
                            <a href="history.php" class="btn btn-outline-secondary">
                                <i class="bi bi-x-circle"></i> Clear
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-3 text-end">
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['export' => 'excel'])); ?>" class="btn btn-success">
                            <i class="bi bi-file-earmark-excel"></i> Export to Excel
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold">My Quotations</h5>
                <a href="create_quotation.php" class="btn btn-primary">
                    <i class="bi bi-plus-circle me-2"></i>Create New
                </a>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Quotation No</th>
                                <th>Company Name</th>
                                <th>Remark</th>
                                <th>Date</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($myQuotations)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        <i class="bi bi-inbox fs-1 d-block mb-3"></i>
                                        No quotations found. <a href="create_quotation.php">Create your first quotation</a>.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($myQuotations as $q): ?>
                                    <tr>
                                        <td class="fw-semibold">
                                            <?php echo $q['quotation_no']; ?>
                                        </td>
                                        <td>
                                            <?php 
                                            $display_company = $q['customer_company_name'] ?: ($q['partner_name'] ?: $q['customer_name']);
                                            echo htmlspecialchars($display_company); 
                                            ?>
                                            <?php if ($q['customer_company_name'] || $q['partner_name']): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($q['customer_name']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <form method="POST" class="d-flex flex-nowrap align-items-start gap-2">
                                                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                                <input type="hidden" name="action" value="update_remark">
                                                <input type="hidden" name="quotation_id" value="<?php echo $q['id']; ?>">
                                                <textarea name="remark" class="form-control form-control-sm" rows="2" style="min-width: 200px;" placeholder="Add remark..."><?php
                                                    $remark = $q['remark'] ?? '';
                                                    $remark = is_string($remark) ? trim($remark) : '';
                                                    echo htmlspecialchars($remark);
                                                ?></textarea>
                                                <button type="submit" class="btn btn-sm btn-outline-secondary">Save</button>
                                            </form>
                                        </td>
                                        <td>
                                            <?php echo date('d M Y', strtotime($q['created_at'])); ?>
                                        </td>
                                        <td class="fw-bold">₹
                                            <?php echo number_format($q['grand_total'], 2); ?>
                                        </td>
                                        <td>
                                             <form method="POST" action="update_crm.php" class="d-flex flex-nowrap align-items-center gap-2">
                                                 <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                                 <input type="hidden" name="quotation_id" value="<?php echo $q['id']; ?>">
                                                 <select name="crm_stage" class="form-select form-select-sm" style="min-width: 140px;" onchange="this.form.submit()">
                                                     <?php
                                                     $curr = $q['crm_stage'] ?? 'New';
                                                     $stages = ['New', 'Lead', 'Follow up', 'Demo', 'Won', 'Lost', 'Hold'];
                                                     foreach ($stages as $st):
                                                     ?>
                                                         <option value="<?php echo $st; ?>" <?php echo ($curr === $st) ? 'selected' : ''; ?>>
                                                             <?php echo $st; ?>
                                                         </option>
                                                     <?php endforeach; ?>
                                                 </select>
                                             </form>
                                         </td>
                                        <td class="text-nowrap">
                                            <a href="view_pdf.php?id=<?php echo $q['id']; ?>"
                                                class="btn btn-action btn-outline-primary btn-sm" target="_blank">
                                                <i class="bi bi-eye"></i> View
                                            </a>
                                            <a href="view_pdf.php?id=<?php echo $q['id']; ?>&autoprint=1"
                                                class="btn btn-action btn-primary btn-sm" target="_blank">
                                                <i class="bi bi-download"></i> Download
                                            </a>
                                            <a href="edit_quotation.php?id=<?php echo $q['id']; ?>"
                                                class="btn btn-action btn-outline-success btn-sm">
                                                <i class="bi bi-pencil-square"></i> Edit
                                            </a>
                                            <a href="create_quotation.php?revise_id=<?php echo $q['id']; ?>"
                                                class="btn btn-action btn-outline-warning btn-sm">
                                                <i class="bi bi-files"></i> Revise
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
    </div>

    <?php if ($hasCrmColumns): ?>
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

    <script>
        // CRM Edit Modal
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
    </script>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
</body>

</html>

<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Setting.php';
require_once '../helpers/auth.php';

require_login();
if (has_role('admin')) {
    header('Location: ' . BASE_URL . 'admin/dashboard.php');
    exit;
}

$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();
$csrf_token = generate_csrf_token();

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$hasCrmColumns = false;
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM quotations LIKE 'crm_stage'");
    $hasCrmColumns = (bool) $colStmt->fetch();
} catch (Exception $e) {
    $hasCrmColumns = false;
}

$salesPersonStmt = $pdo->prepare("SELECT id FROM sales_persons WHERE email = ? LIMIT 1");
$salesPersonStmt->execute([$_SESSION['user_email'] ?? '']);
$salesPerson = $salesPersonStmt->fetch();
$salesPersonId = $salesPerson ? intval($salesPerson['id']) : null;

$myPipelines = [];
if ($hasCrmColumns) {
    // Show only Follow-up status quotations in pipeline
    $pipelineStatuses = ['Follow-up', 'Contacted', 'New', 'Lead'];
    $statusPlaceholders = implode(',', array_fill(0, count($pipelineStatuses), '?'));
    
    if ($salesPersonId) {
        $stmt = $pdo->prepare("SELECT q.* FROM quotations q WHERE (q.user_id = ? OR q.sales_person_id = ?) AND q.status IN ($statusPlaceholders) ORDER BY q.created_at DESC LIMIT 200");
        $stmt->execute(array_merge([$_SESSION['user_id'], $salesPersonId], $pipelineStatuses));
        $myPipelines = $stmt->fetchAll();
    } else {
        $stmt = $pdo->prepare("SELECT q.* FROM quotations q WHERE q.user_id = ? AND q.status IN ($statusPlaceholders) ORDER BY q.created_at DESC LIMIT 200");
        $stmt->execute(array_merge([$_SESSION['user_id']], $pipelineStatuses));
        $myPipelines = $stmt->fetchAll();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pipeline | <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css?v=2">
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
        <a class="nav-link active" href="pipeline.php"><i class="bi bi-plus-circle"></i> Pipeline</a>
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
    <header class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
        <h2 class="fw-bold"><i class="bi bi-plus-circle me-2"></i>Pipeline</h2>
        <div class="d-flex gap-2">
            <a href="create_quotation.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> New Quotation</a>
            <a href="dashboard.php" class="btn btn-outline-secondary">Back</a>
        </div>
    </header>

    <?php if ($flashSuccess): ?><div class="alert alert-success"><?php echo htmlspecialchars($flashSuccess); ?></div><?php endif; ?>
    <?php if ($flashError): ?><div class="alert alert-danger"><?php echo htmlspecialchars($flashError); ?></div><?php endif; ?>

    <?php if (!$hasCrmColumns): ?>
        <div class="alert alert-warning">Pipeline CRM fields are not enabled in database.</div>
    <?php else: ?>
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold">Follow-up Pipeline</h5>
                <span class="badge bg-info"><?php echo count($myPipelines); ?> Active</span>
            </div>
            <div class="card-body">
                <?php if (empty($myPipelines)): ?>
                    <div class="text-center py-4 text-muted">
                        <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                        No follow-up quotations found.<br>
                        <small class="text-muted">Quotations with "Follow-up", "New", or "Lead" status will appear here.</small>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Quotation</th>
                                    <th>Company Name</th>
                                    <th>Status</th>
                                    <th>Follow-up Date</th>
                                    <th>Next Action</th>
                                    <th>Last Contacted</th>
                                    <th>Save</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($myPipelines as $p): ?>
                                <?php
                                    $crmStage = $p['crm_stage'] ?? 'Lead';
                                    $prob = isset($p['probability']) ? intval($p['probability']) : 0;
                                    $formId = 'pipeline-form-' . intval($p['id']);
                                ?>
                                <!-- Hidden form outside table cells — inputs linked via form= attribute -->
                                <form id="<?php echo $formId; ?>" method="POST" action="update_crm.php" style="display:none">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                    <input type="hidden" name="quotation_id" value="<?php echo intval($p['id']); ?>">
                                    <input type="hidden" name="crm_stage" value="<?php echo htmlspecialchars($crmStage); ?>">
                                    <input type="hidden" name="probability" value="<?php echo $prob; ?>">
                                    <input type="hidden" name="contact_name" value="<?php echo htmlspecialchars($p['contact_name'] ?? ''); ?>">
                                    <input type="hidden" name="contact_email" value="<?php echo htmlspecialchars($p['contact_email'] ?? ''); ?>">
                                </form>
                                <tr>
                                    <td class="fw-semibold"><?php echo htmlspecialchars($p['quotation_no'] ?? ''); ?></td>
                                    <td>
                                        <?php
                                        $display_company = ($p['customer_company_name'] ?? '') ?: (($p['partner_name'] ?? '') ?: ($p['customer_name'] ?? ''));
                                        echo htmlspecialchars($display_company);
                                        ?>
                                        <?php if (($p['customer_company_name'] ?? '') || ($p['partner_name'] ?? '')): ?>
                                            <br><small class="text-muted"><?php echo htmlspecialchars($p['customer_name'] ?? ''); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $status = $p['status'] ?? 'New';
                                        $badgeClass = 'bg-primary';
                                        if ($status === 'Follow-up') $badgeClass = 'bg-info';
                                        elseif ($status === 'New') $badgeClass = 'bg-primary';
                                        elseif ($status === 'Won') $badgeClass = 'bg-success';
                                        elseif ($status === 'Lost') $badgeClass = 'bg-danger';
                                        elseif ($status === 'Demo') $badgeClass = 'bg-warning text-dark';
                                        elseif ($status === 'On Hold') $badgeClass = 'bg-secondary';
                                        ?>
                                        <span class="badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars($status); ?></span>
                                    </td>
                                    <td><input type="date" name="expected_close_date" class="form-control" form="<?php echo $formId; ?>" value="<?php echo htmlspecialchars($p['expected_close_date'] ?? ''); ?>"></td>
                                    <td><input type="text" name="next_step" class="form-control" form="<?php echo $formId; ?>" value="<?php echo htmlspecialchars($p['next_step'] ?? ''); ?>"></td>
                                    <td><input type="date" name="last_interacted_at" class="form-control" form="<?php echo $formId; ?>" value="<?php echo htmlspecialchars($p['last_interacted_at'] ?? ''); ?>"></td>
                                    <td><button type="submit" class="btn btn-sm btn-primary" form="<?php echo $formId; ?>"><i class="bi bi-save"></i></button></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/theme-toggle.js"></script>
</body>
</html>

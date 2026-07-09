<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_once '../models/Setting.php';
require_once '../helpers/auth.php';

require_login();

if (has_role('admin')) {
    header('Location: ' . BASE_URL . 'admin/view_quotation.php?id=' . intval($_GET['id'] ?? 0));
    exit;
}

$quotationModel = new Quotation($pdo);
$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$q = $quotationModel->getDetails($id);

if (!$q) {
    die('Quotation not found.');
}

// Security: Sales users can only view their own quotations (or assigned ones)
$salesPersonStmt = $pdo->prepare("SELECT id FROM sales_persons WHERE email = ? LIMIT 1");
$salesPersonStmt->execute([$_SESSION['user_email'] ?? '']);
$salesPerson = $salesPersonStmt->fetch();
$salesPersonId = $salesPerson ? intval($salesPerson['id']) : null;

$allowed = false;
if (isset($q['user_id']) && intval($q['user_id']) === intval($_SESSION['user_id'])) {
    $allowed = true;
}
if (!$allowed && $salesPersonId && isset($q['sales_person_id']) && intval($q['sales_person_id']) === $salesPersonId) {
    $allowed = true;
}

if (!$allowed) {
    die('Unauthorized access.');
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Quotation | <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <?php require_once '../helpers/user_theme.php'; ?>
    <style>
        .action-bar {
            background: linear-gradient(135deg, rgba(99, 102, 241, 0.08), rgba(168, 85, 247, 0.06));
            border: 1px solid rgba(99, 102, 241, 0.12);
            border-radius: 12px;
            padding: 16px 20px;
            margin-bottom: 20px;
        }
        [data-theme="dark"] .action-bar {
            background: linear-gradient(135deg, rgba(99, 102, 241, 0.15), rgba(168, 85, 247, 0.10));
            border-color: rgba(255,255,255,0.08);
        }
        .quotation-info-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        .quotation-no-badge {
            background: rgba(99, 102, 241, 0.12);
            color: #6366f1;
            border: 1px solid rgba(99, 102, 241, 0.2);
        }
        [data-theme="dark"] .quotation-no-badge {
            background: rgba(99, 102, 241, 0.2);
            color: #a5b4fc;
        }
        .status-badge-lg {
            font-size: 0.8rem;
            padding: 6px 14px;
            border-radius: 8px;
        }
        .action-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.85rem;
            transition: all 0.2s ease;
            text-decoration: none;
        }
        .action-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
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
        <!-- Action Bar -->
        <div class="action-bar">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <a href="history.php" class="btn btn-outline-secondary btn-sm d-flex align-items-center gap-1">
                        <i class="bi bi-arrow-left"></i> Back
                    </a>
                    <div>
                        <h4 class="fw-bold mb-1">Quotation Details</h4>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="quotation-info-badge quotation-no-badge">
                                <i class="bi bi-hash"></i> <?php echo htmlspecialchars($q['quotation_no'] ?? ''); ?>
                            </span>
                            <?php
                            $status = $q['crm_stage'] ?? ($q['status'] ?? 'New');
                            $statusColors = [
                                'Won' => 'bg-success', 'Lost' => 'bg-danger', 'Lead' => 'bg-secondary',
                                'New' => 'bg-primary', 'Demo' => 'bg-warning text-dark',
                                'Follow up' => 'bg-info', 'Hold' => 'bg-dark text-white',
                                'On Hold' => 'bg-warning text-dark', 'Follow-up' => 'bg-info text-dark'
                            ];
                            $badgeClass = $statusColors[$status] ?? 'bg-secondary';
                            ?>
                            <span class="badge <?php echo $badgeClass; ?> status-badge-lg"><?php echo htmlspecialchars($status); ?></span>
                            <span class="text-muted small"><i class="bi bi-calendar3"></i> <?php echo date('d M Y', strtotime($q['created_at'])); ?></span>
                        </div>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="edit_quotation.php?id=<?php echo intval($q['id']); ?>" class="action-btn btn btn-outline-success">
                        <i class="bi bi-pencil-square"></i> Edit Quotation
                    </a>
                    <a href="view_pdf.php?id=<?php echo intval($q['id']); ?>" target="_blank" class="action-btn btn btn-outline-primary">
                        <i class="bi bi-file-pdf"></i> View PDF
                    </a>
                    <a href="view_pdf.php?id=<?php echo intval($q['id']); ?>&autoprint=1" target="_blank" class="action-btn btn btn-primary">
                        <i class="bi bi-download"></i> Download PDF
                    </a>
                    <a href="create_quotation.php?revise_id=<?php echo intval($q['id']); ?>" class="action-btn btn btn-outline-warning">
                        <i class="bi bi-files"></i> Revise
                    </a>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body" style="overflow:auto;">
                <?php
                $_GET['id'] = $q['id'];
                include __DIR__ . '/get_quotation_details.php';
                ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
</body>

</html>

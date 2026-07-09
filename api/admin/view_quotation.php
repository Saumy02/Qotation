<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_once '../models/Setting.php';
require_login();
require_admin();

$quotationModel = new Quotation($pdo);
$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$q = $quotationModel->getDetails($id);

if (!$q) {
    die('Quotation not found.');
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
                <h2 class="fw-bold mb-0">Quotation</h2>
                <div class="text-muted"><?php echo $q['quotation_no']; ?></div>
            </div>
            <div class="d-flex gap-2">
                <a href="quotations.php" class="btn btn-outline-secondary btn-sm">Back</a>
                <a href="../sales/edit_quotation.php?id=<?php echo intval($q['id']); ?>" class="btn btn-outline-success btn-sm"><i class="bi bi-pencil-square"></i> Edit</a>
                <a href="../sales/view_pdf.php?id=<?php echo intval($q['id']); ?>" target="_blank" class="btn btn-outline-primary btn-sm"><i class="bi bi-file-pdf"></i> View PDF</a>
                <a href="../sales/download_pdf.php?id=<?php echo intval($q['id']); ?>" class="btn btn-primary btn-sm"><i class="bi bi-download"></i> Download</a>
            </div>
        </header>

        <div class="card">
            <div class="card-body" style="overflow:auto;">
                <?php
                // Reuse existing modal/detail renderer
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

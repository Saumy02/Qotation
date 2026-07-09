<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/WebsiteQuery.php';
require_once '../models/Setting.php';
require_once '../models/User.php';
require_login();
require_admin();

$queryModel = new WebsiteQuery($pdo);
$settingModel = new Setting($pdo);
$userModel = new User($pdo);

$settings = $settingModel->getSettings();
$salesPersons = $userModel->getSalesUsers(); // Assuming this exists or using a generic getAll

// Handle Status Update
if (isset($_POST['update_status'])) {
    verify_csrf_token($_POST['csrf_token']);
    $queryId = intval($_POST['query_id']);
    $newStatus = $_POST['status'];
    $queryModel->updateStatus($queryId, $newStatus);
    $_SESSION['flash_success'] = "Query status updated!";
    header("Location: queries.php");
    exit;
}

// Handle Assignment
if (isset($_POST['assign_to'])) {
    verify_csrf_token($_POST['csrf_token']);
    $queryId = intval($_POST['query_id']);
    $userId = intval($_POST['user_id']);
    $queryModel->assignTo($queryId, $userId);
    $_SESSION['flash_success'] = "Query assigned successfully!";
    header("Location: queries.php");
    exit;
}

$filters = [
    'status' => $_GET['status'] ?? '',
    'search' => $_GET['search'] ?? ''
];

$queries = $queryModel->getAll($filters);
$csrf_token = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Website Queries | <?php echo APP_NAME; ?></title>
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
            <a class="nav-link active" href="queries.php"><i class="bi bi-chat-left-quote"></i> Queries</a>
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
            <h2 class="fw-bold">Website Queries</h2>
        </header>

        <div class="card border-0 shadow-sm text-center py-5">
            <div class="card-body">
                <i class="bi bi-cone-striped fs-1 text-warning mb-3"></i>
                <h3 class="fw-bold text-muted">Coming Soon</h3>
                <p class="text-muted">This feature is under construction. Please check back later.</p>
                <a href="dashboard.php" class="btn btn-primary"><i class="bi bi-arrow-left me-2"></i>Back to Dashboard</a>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
</body>
</html>

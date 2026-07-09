<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/TechnicalPerson.php';
require_once '../models/Product.php';
require_once '../models/Setting.php';
require_once '../helpers/auth.php';

if (isset($_GET['ping']) && $_GET['ping'] === '1') {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'OK';
    exit;
}

// Prevent browser caching to ensure fresh data
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");

require_login();

$technicalPersonModel = new TechnicalPerson($pdo);
$productModel = new Product($pdo);
$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();
$technicalPersons = $technicalPersonModel->getAll();
$products = $productModel->getAll();

// Auto-add product_name column if missing
try {
    $checkCol = $pdo->query("SHOW COLUMNS FROM demos LIKE 'product_name'");
    if ($checkCol && $checkCol->rowCount() === 0) {
        $pdo->exec("ALTER TABLE demos ADD COLUMN product_name VARCHAR(255) DEFAULT NULL AFTER end_user_name");
    }
} catch (Exception $e) { /* column might already exist */ }

$message = '';

// Handle Add Demo
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_demo') {
    verify_csrf_token($_POST['csrf_token']);
    
    $data = [
        'partner_company' => clean($_POST['partner_company'] ?? ''),
        'end_user_name' => clean($_POST['end_user_name'] ?? ''),
        'product_name' => clean($_POST['product_name'] ?? ''),
        'technical_person' => clean($_POST['technical_person'] ?? ''),
        'demo_date' => !empty($_POST['demo_date']) ? clean($_POST['demo_date']) : null,
        'status' => clean($_POST['status'] ?? 'Lead'),
        'follow_up_date' => !empty($_POST['follow_up_date']) ? clean($_POST['follow_up_date']) : null,
        'last_interaction_status' => clean($_POST['last_interaction_status'] ?? ''),
        'remark' => $_POST['remark'] ?? '',
        'next_expected_interaction' => clean($_POST['next_expected_interaction'] ?? ''),
        'user_id' => $_SESSION['user_id']
    ];
    
    $stmt = $pdo->prepare("INSERT INTO demos (partner_company, end_user_name, product_name, technical_person, demo_date, status, follow_up_date, last_interaction_status, remark, next_expected_interaction, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    
    try {
        if ($stmt->execute([$data['partner_company'], $data['end_user_name'], $data['product_name'], $data['technical_person'], $data['demo_date'], $data['status'], $data['follow_up_date'], $data['last_interaction_status'], $data['remark'], $data['next_expected_interaction'], $data['user_id']])) {
            $message = '<div class="alert alert-success">Demo added successfully!</div>';
        } else {
            $errorInfo = $stmt->errorInfo();
            $message = '<div class="alert alert-danger">Failed to add demo. Error: ' . htmlspecialchars($errorInfo[2]) . '</div>';
        }
    } catch (PDOException $e) {
        $message = '<div class="alert alert-danger">Database error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    }
}

// Handle Update Demo
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_demo') {
    verify_csrf_token($_POST['csrf_token']);
    
    $demoId = intval($_POST['demo_id'] ?? 0);
    
    $data = [
        'partner_company' => clean($_POST['partner_company'] ?? ''),
        'end_user_name' => clean($_POST['end_user_name'] ?? ''),
        'product_name' => clean($_POST['product_name'] ?? ''),
        'technical_person' => clean($_POST['technical_person'] ?? ''),
        'demo_date' => !empty($_POST['demo_date']) ? clean($_POST['demo_date']) : null,
        'status' => clean($_POST['status'] ?? 'Lead'),
        'follow_up_date' => !empty($_POST['follow_up_date']) ? clean($_POST['follow_up_date']) : null,
        'last_interaction_status' => clean($_POST['last_interaction_status'] ?? ''),
        'remark' => $_POST['remark'] ?? '',
        'next_expected_interaction' => clean($_POST['next_expected_interaction'] ?? '')
    ];
    
    $stmt = $pdo->prepare("UPDATE demos SET partner_company = ?, end_user_name = ?, product_name = ?, technical_person = ?, demo_date = ?, status = ?, follow_up_date = ?, last_interaction_status = ?, remark = ?, next_expected_interaction = ? WHERE id = ? AND user_id = ?");
    
    try {
        if ($stmt->execute([$data['partner_company'], $data['end_user_name'], $data['product_name'], $data['technical_person'], $data['demo_date'], $data['status'], $data['follow_up_date'], $data['last_interaction_status'], $data['remark'], $data['next_expected_interaction'], $demoId, $_SESSION['user_id']])) {
            $message = '<div class="alert alert-success">Demo updated successfully!</div>';
        } else {
            $errorInfo = $stmt->errorInfo();
            $message = '<div class="alert alert-danger">Failed to update demo. Error: ' . htmlspecialchars($errorInfo[2]) . '</div>';
        }
    } catch (PDOException $e) {
        $message = '<div class="alert alert-danger">Database error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    }
}

// Handle Delete Demo
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_demo') {
    verify_csrf_token($_POST['csrf_token']);
    
    $demoId = intval($_POST['demo_id'] ?? 0);
    
    $stmt = $pdo->prepare("DELETE FROM demos WHERE id = ? AND user_id = ?");
    
    try {
        if ($stmt->execute([$demoId, $_SESSION['user_id']])) {
            $message = '<div class="alert alert-success">Demo deleted successfully!</div>';
        } else {
            $message = '<div class="alert alert-danger">Failed to delete demo.</div>';
        }
    } catch (PDOException $e) {
        $message = '<div class="alert alert-danger">Database error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    }
    
    // Add timestamp to prevent browser caching
    $current_url = $_SERVER['REQUEST_URI'];
    $current_url .= (strpos($current_url, '?') !== false ? '&' : '?') . '_t=' . time();
    header("Location: " . $current_url);
    exit();
}

// Fetch all demos for current user
$demosStmt = $pdo->prepare("SELECT * FROM demos WHERE user_id = ? ORDER BY created_at DESC");
$demosStmt->execute([$_SESSION['user_id']]);
$demos = $demosStmt->fetchAll();

// Fetch quotations with Demo status
$demoQuotationsStmt = $pdo->prepare("SELECT q.*, sp.name as sales_person_name FROM quotations q LEFT JOIN sales_persons sp ON q.sales_person_id = sp.id WHERE q.user_id = ? AND q.status = 'Demo' ORDER BY q.created_at DESC");
$demoQuotationsStmt->execute([$_SESSION['user_id']]);
$demoQuotations = $demoQuotationsStmt->fetchAll();

$csrf_token = generate_csrf_token();

// Status options
$statusOptions = ['Lead', 'Follow up', 'Demo', 'Won', 'Lost', 'Hold'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demo Management | <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css?v=2">
    <?php require_once '../helpers/user_theme.php'; ?>
    <style>
        .demo-card {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }
        .demo-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }
        .status-badge {
            font-size: 0.75rem;
            padding: 4px 8px;
            border-radius: 4px;
        }
        [data-theme="dark"] .demo-card {
            background: rgba(30, 41, 59, 0.6);
            border-color: rgba(71, 85, 105, 0.5);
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
            <a class="nav-link active" href="demos.php"><i class="bi bi-laptop"></i> Demos</a>
            <a class="nav-link" href="history.php"><i class="bi bi-file-earmark-text"></i> Quotation</a>
            <a class="nav-link" href="clients.php"><i class="bi bi-people"></i> Clients & Partners</a>
            <a class="nav-link" href="settings.php"><i class="bi bi-gear"></i> Settings</a>
            <div class="nav-divider"></div>
            <a class="nav-link nav-logout" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>

    <div class="main-content">
        <header class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
            <h2 class="fw-bold"><i class="bi bi-laptop me-2"></i>Demo Management</h2>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addDemoModal">
                    <i class="bi bi-plus-lg"></i> Add New Demo
                </button>
                <a href="dashboard.php" class="btn btn-outline-secondary">Back to Dashboard</a>
            </div>
        </header>

        <?php echo $message; ?>

        <!-- Demo List -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0 fw-bold"><i class="bi bi-list-ul me-2"></i>All Demos</h5>
            </div>
            <div class="card-body">
                <?php if (empty($demos) && empty($demoQuotations)): ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-laptop fs-1 mb-3 d-block"></i>
                        <p>No demos found. Click "Add New Demo" to create one.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Type</th>
                                    <th>Partner / Company</th>
                                    <th>Product</th>
                                    <th>Technical Person</th>
                                    <th>Demo Date</th>
                                    <th>Status</th>
                                    <th>Customer</th>
                                    <th>Remark</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($demoQuotations as $dq): ?>
                                    <tr class="table-info">
                                        <td><span class="badge bg-info">Quotation</span></td>
                                        <td class="fw-semibold">
                                            <?php echo htmlspecialchars($dq['quotation_no']); ?><br>
                                            <small class="text-muted"><?php echo htmlspecialchars($dq['customer_name']); ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($dq['product_name'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($dq['technical_person'] ?: '-'); ?></td>
                                        <td><?php echo !empty($dq['expected_close_date']) ? date('d M Y', strtotime($dq['expected_close_date'])) : '-'; ?></td>
                                        <td>
                                            <span class="badge bg-warning text-dark">Demo</span>
                                        </td>
                                        <td><?php echo htmlspecialchars($dq['customer_name']); ?></td>
                                        <td><?php echo htmlspecialchars($dq['remark'] ?: '-'); ?></td>
                                        <td>
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editDemoModal<?php echo $dq['id']; ?>">
                                                <i class="bi bi-pencil"></i> Edit
                                            </button>
                                            <a href="view_quotation.php?id=<?php echo $dq['id']; ?>" class="btn btn-sm btn-outline-info" target="_blank">
                                                <i class="bi bi-eye"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php foreach ($demos as $demo): ?>
                                    <tr>
                                        <td><span class="badge bg-secondary">Manual</span></td>
                                        <td class="fw-semibold">
                                            <?php echo htmlspecialchars($demo['partner_company'] ?? '-'); ?><br>
                                            <small class="text-muted"><?php echo htmlspecialchars($demo['end_user_name'] ?? ''); ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($demo['product_name'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($demo['technical_person']); ?></td>
                                        <td><?php echo !empty($demo['demo_date']) ? date('d M Y', strtotime($demo['demo_date'])) : '-'; ?></td>
                                        <td>
                                            <span class="badge 
                                                <?php 
                                                switch($demo['status']) {
                                                    case 'Lead': echo 'bg-primary'; break;
                                                    case 'Demo': echo 'bg-warning text-dark'; break;
                                                    case 'Follow up': echo 'bg-warning text-dark'; break;
                                                    case 'Won': echo 'bg-success'; break;
                                                    case 'Lost': echo 'bg-danger'; break;
                                                    case 'Hold': echo 'bg-secondary'; break;
                                                    default: echo 'bg-secondary';
                                                }
                                                ?>">
                                                <?php echo htmlspecialchars($demo['status']); ?>
                                            </span>
                                        </td>
                                        <td>-</td>
                                        <td><?php echo htmlspecialchars($demo['remark'] ?: '-'); ?></td>
                                        <td>
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editDemoModal<?php echo $demo['id']; ?>">
                                                <i class="bi bi-pencil"></i> Edit
                                            </button>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this demo?');">
                                                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                                <input type="hidden" name="action" value="delete_demo">
                                                <input type="hidden" name="demo_id" value="<?php echo $demo['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Add Demo Modal -->
    <div class="modal fade" id="addDemoModal" tabindex="-1" aria-labelledby="addDemoModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="addDemoModalLabel"><i class="bi bi-plus-lg me-2"></i>Add New Demo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action" value="add_demo">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Partner / Company Name <span class="text-danger">*</span></label>
                                <input type="text" name="partner_company" class="form-control" required placeholder="Enter company name">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">End User Name <span class="text-danger">*</span></label>
                                <input type="text" name="end_user_name" class="form-control" required placeholder="Enter end user name">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Product Name</label>
                                <input type="text" name="product_name" class="form-control" placeholder="Enter product name (optional)" list="product_list_add">
                                <datalist id="product_list_add">
                                    <?php foreach ($products as $p): ?>
                                        <option value="<?php echo htmlspecialchars($p['code']); ?>">
                                    <?php endforeach; ?>
                                </datalist>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Technical Person <span class="text-danger">*</span></label>
                                <select name="technical_person" class="form-select" required>
                                    <option value="">Select Technical Person</option>
                                    <?php foreach ($technicalPersons as $tp): ?>
                                        <option value="<?php echo htmlspecialchars($tp['name']); ?>">
                                            <?php echo htmlspecialchars($tp['name']); ?> (<?php echo htmlspecialchars($tp['phone'] ?? 'N/A'); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Demo Date</label>
                                <input type="date" name="demo_date" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Status <span class="text-danger">*</span></label>
                                <select name="status" class="form-select" required>
                                    <?php foreach ($statusOptions as $status): ?>
                                        <option value="<?php echo $status; ?>" <?php echo $status === 'Lead' ? 'selected' : ''; ?>>
                                            <?php echo $status; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Follow-up Date</label>
                                <input type="date" name="follow_up_date" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Last Interaction Status</label>
                                <input type="text" name="last_interaction_status" class="form-control" placeholder="e.g., Called, Emailed">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Next Expected Interaction</label>
                                <input type="text" name="next_expected_interaction" class="form-control" placeholder="e.g., Follow-up call">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Remark</label>
                                <textarea name="remark" class="form-control" rows="3" placeholder="Enter any remarks or notes"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-2"></i>Save Demo</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Demo Modals -->
    <?php foreach ($demos as $demo): ?>
    <div class="modal fade" id="editDemoModal<?php echo $demo['id']; ?>" tabindex="-1" aria-labelledby="editDemoModalLabel<?php echo $demo['id']; ?>" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="editDemoModalLabel<?php echo $demo['id']; ?>"><i class="bi bi-pencil me-2"></i>Edit Demo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action" value="update_demo">
                        <input type="hidden" name="demo_id" value="<?php echo $demo['id']; ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Partner / Company Name <span class="text-danger">*</span></label>
                                <input type="text" name="partner_company" class="form-control" required value="<?php echo htmlspecialchars($demo['partner_company'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">End User Name <span class="text-danger">*</span></label>
                                <input type="text" name="end_user_name" class="form-control" required value="<?php echo htmlspecialchars($demo['end_user_name'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Product Name</label>
                                <input type="text" name="product_name" class="form-control" value="<?php echo htmlspecialchars($demo['product_name'] ?? ''); ?>" placeholder="Enter product name (optional)" list="product_list_edit_<?php echo $demo['id']; ?>">
                                <datalist id="product_list_edit_<?php echo $demo['id']; ?>">
                                    <?php foreach ($products as $p): ?>
                                        <option value="<?php echo htmlspecialchars($p['code']); ?>">
                                    <?php endforeach; ?>
                                </datalist>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Technical Person <span class="text-danger">*</span></label>
                                <select name="technical_person" class="form-select" required>
                                    <option value="">Select Technical Person</option>
                                    <?php foreach ($technicalPersons as $tp): ?>
                                        <option value="<?php echo htmlspecialchars($tp['name']); ?>" <?php echo ($demo['technical_person'] ?? '') === $tp['name'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($tp['name']); ?> (<?php echo htmlspecialchars($tp['phone'] ?? 'N/A'); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Demo Date</label>
                                <input type="date" name="demo_date" class="form-control" value="<?php echo $demo['demo_date']; ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Status <span class="text-danger">*</span></label>
                                <select name="status" class="form-select" required>
                                    <?php foreach ($statusOptions as $status): ?>
                                        <option value="<?php echo $status; ?>" <?php echo $demo['status'] === $status ? 'selected' : ''; ?>>
                                            <?php echo $status; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Follow-up Date</label>
                                <input type="date" name="follow_up_date" class="form-control" value="<?php echo $demo['follow_up_date']; ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Last Interaction Status</label>
                                <input type="text" name="last_interaction_status" class="form-control" value="<?php echo htmlspecialchars($demo['last_interaction_status']); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Next Expected Interaction</label>
                                <input type="text" name="next_expected_interaction" class="form-control" value="<?php echo htmlspecialchars($demo['next_expected_interaction']); ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Remark</label>
                                <textarea name="remark" class="form-control" rows="3"><?php echo htmlspecialchars($demo['remark']); ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-2"></i>Update Demo</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    <!-- Edit Demo Modals for Demo Quotations -->
    <?php foreach ($demoQuotations as $dq): ?>
    <div class="modal fade" id="editDemoModal<?php echo $dq['id']; ?>" tabindex="-1" aria-labelledby="editDemoModalLabel<?php echo $dq['id']; ?>" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="editDemoModalLabel<?php echo $dq['id']; ?>"><i class="bi bi-pencil me-2"></i>Edit Demo - <?php echo htmlspecialchars($dq['quotation_no']); ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="update_crm.php">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="quotation_id" value="<?php echo $dq['id']; ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Customer Name</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($dq['customer_name']); ?>" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Technical Person <span class="text-danger">*</span></label>
                                <select name="technical_person" class="form-select" required>
                                    <option value="">Select Technical Person</option>
                                    <?php foreach ($technicalPersons as $tp): ?>
                                        <option value="<?php echo htmlspecialchars($tp['name']); ?>" <?php echo ($dq['technical_person'] ?? '') === $tp['name'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($tp['name']); ?> (<?php echo htmlspecialchars($tp['phone'] ?? 'N/A'); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">CRM Stage</label>
                                <select name="crm_stage" class="form-select">
                                    <option value="Demo Scheduled" <?php echo ($dq['crm_stage'] ?? '') === 'Demo Scheduled' ? 'selected' : ''; ?>>Demo Scheduled</option>
                                    <option value="Demo Completed" <?php echo ($dq['crm_stage'] ?? '') === 'Demo Completed' ? 'selected' : ''; ?>>Demo Completed</option>
                                    <option value="Demo Cancelled" <?php echo ($dq['crm_stage'] ?? '') === 'Demo Cancelled' ? 'selected' : ''; ?>>Demo Cancelled</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Status <span class="text-danger">*</span></label>
                                <select name="status" class="form-select" required>
                                    <?php foreach ($statusOptions as $status): ?>
                                        <option value="<?php echo $status; ?>" <?php echo ($dq['status'] ?? 'Demo') === $status ? 'selected' : ''; ?>>
                                            <?php echo $status; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Expected Close Date</label>
                                <input type="date" name="expected_close_date" class="form-control" value="<?php echo $dq['expected_close_date'] ?? ''; ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Next Step</label>
                                <input type="text" name="next_step" class="form-control" value="<?php echo htmlspecialchars($dq['next_step'] ?? ''); ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Remark</label>
                                <textarea name="remark" class="form-control" rows="3"><?php echo htmlspecialchars($dq['remark'] ?? ''); ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-2"></i>Update Demo</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
</body>

</html>

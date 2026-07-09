<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Customer.php';
require_once '../models/Partner.php';
require_once '../models/Setting.php';
require_once '../helpers/auth.php';
require_login();

if (has_role('admin')) {
    header('Location: ' . BASE_URL . 'admin/dashboard.php');
    exit;
}

$customerModel = new Customer($pdo);
$partnerModel = new Partner($pdo);
$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

$userId = $_SESSION['user_id'];
$activeTab = $_GET['tab'] ?? 'customers';
$isCustomerTab = $activeTab !== 'partners';

$message = '';

// Handle Customer CRUD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['entity_type']) && $_POST['entity_type'] === 'customer') {
    verify_csrf_token($_POST['csrf_token']);
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $data = [
            'name' => clean($_POST['name'] ?? ''),
            'company_name' => clean($_POST['company_name'] ?? ''),
            'address' => $_POST['address'] ?? '',
            'phone' => clean($_POST['phone'] ?? ''),
            'alt_phone' => clean($_POST['alt_phone'] ?? ''),
            'email' => clean($_POST['email'] ?? ''),
            'gstin' => clean($_POST['gstin'] ?? ''),
            'status' => clean($_POST['status'] ?? 'pending'),
            'lead_source' => clean($_POST['lead_source'] ?? ''),
            'product_phase' => clean($_POST['product_phase'] ?? ''),
            'follow_up_date' => !empty($_POST['follow_up_date']) ? clean($_POST['follow_up_date']) : null,
            'next_action' => clean($_POST['next_action'] ?? ''),
            'last_contacted_date' => !empty($_POST['last_contacted_date']) ? clean($_POST['last_contacted_date']) : null,
            'notes' => $_POST['notes'] ?? ''
        ];

        if ($action === 'add') {
            $data['user_id'] = $userId;
            if ($customerModel->create($data)) {
                $message = '<div class="alert alert-success">Customer added successfully!</div>';
            } else {
                $message = '<div class="alert alert-danger">Failed to add customer.</div>';
            }
        } else {
            $id = intval($_POST['id']);
            if ($customerModel->update($id, $data, $userId)) {
                $message = '<div class="alert alert-success">Customer updated successfully!</div>';
            } else {
                $message = '<div class="alert alert-danger">Failed to update customer.</div>';
            }
        }
    } elseif ($action === 'delete') {
        $id = intval($_POST['id']);
        if ($customerModel->delete($id, $userId)) {
            $message = '<div class="alert alert-success">Customer deleted successfully!</div>';
        } else {
            $message = '<div class="alert alert-danger">Failed to delete customer.</div>';
        }
    }
}

// Handle Partner CRUD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['entity_type']) && $_POST['entity_type'] === 'partner') {
    verify_csrf_token($_POST['csrf_token']);
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $data = [
            'name' => clean($_POST['name'] ?? ''),
            'company_name' => clean($_POST['company_name'] ?? ''),
            'address' => $_POST['address'] ?? '',
            'phone' => clean($_POST['phone'] ?? ''),
            'alt_phone' => clean($_POST['alt_phone'] ?? ''),
            'email' => clean($_POST['email'] ?? ''),
            'gstin' => clean($_POST['gstin'] ?? ''),
            'status' => clean($_POST['status'] ?? 'pending'),
            'lead_source' => clean($_POST['lead_source'] ?? ''),
            'product_phase' => clean($_POST['product_phase'] ?? ''),
            'follow_up_date' => !empty($_POST['follow_up_date']) ? clean($_POST['follow_up_date']) : null,
            'next_action' => clean($_POST['next_action'] ?? ''),
            'last_contacted_date' => !empty($_POST['last_contacted_date']) ? clean($_POST['last_contacted_date']) : null,
            'notes' => $_POST['notes'] ?? ''
        ];

        if ($action === 'add') {
            $data['user_id'] = $userId;
            if ($partnerModel->create($data)) {
                $message = '<div class="alert alert-success">Partner added successfully!</div>';
            } else {
                $message = '<div class="alert alert-danger">Failed to add partner.</div>';
            }
        } else {
            $id = intval($_POST['id']);
            if ($partnerModel->update($id, $data, $userId)) {
                $message = '<div class="alert alert-success">Partner updated successfully!</div>';
            } else {
                $message = '<div class="alert alert-danger">Failed to update partner.</div>';
            }
        }
    } elseif ($action === 'delete') {
        $id = intval($_POST['id']);
        if ($partnerModel->delete($id, $userId)) {
            $message = '<div class="alert alert-success">Partner deleted successfully!</div>';
        } else {
            $message = '<div class="alert alert-danger">Failed to delete partner.</div>';
        }
    }
}

// Fetch data
$searchQuery = $_GET['search'] ?? '';
$statusFilter = $_GET['status'] ?? '';

$customers = $customerModel->getAll($userId, true);
$partners = $partnerModel->getAll($userId, true);

// Filter by search if provided
if (!empty($searchQuery)) {
    $customers = $customerModel->search($searchQuery, $userId);
    $partners = $partnerModel->search($searchQuery, $userId);
}

$csrf_token = generate_csrf_token();

function getStatusBadgeClass($status) {
    switch ($status) {
        case 'approved': return 'bg-success';
        case 'rejected': return 'bg-danger';
        case 'followup required': return 'bg-warning text-dark';
        case 'pending': return 'bg-info';
        default: return 'bg-secondary';
    }
}

function getStatusLabel($status) {
    switch ($status) {
        case 'approved': return 'Approved';
        case 'rejected': return 'Rejected';
        case 'followup required': return 'Follow-up Required';
        case 'pending': return 'Pending';
        default: return ucfirst($status);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Customers & Partners | <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <?php require_once '../helpers/user_theme.php'; ?>
    <style>
        .entity-tabs {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .entity-tab {
            padding: 10px 25px;
            border-radius: 6px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            border: none;
            background: transparent;
        }
        .entity-tab.active {
            background: #0d6efd;
            color: white;
        }
        .entity-tab:hover:not(.active) {
            background: #e9ecef;
        }
        .table-compact th, .table-compact td {
            font-size: 0.85rem;
            vertical-align: middle;
        }
        .table-compact th {
            background: #e3f2fd !important;
            font-weight: 600;
            white-space: nowrap;
        }
        .address-cell {
            max-width: 200px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .notes-cell {
            max-width: 150px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .status-badge {
            font-size: 0.75rem;
            padding: 4px 8px;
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
            <a class="nav-link active" href="clients.php"><i class="bi bi-people"></i> Clients & Partners</a>
            <a class="nav-link" href="settings.php"><i class="bi bi-gear"></i> Settings</a>
            <div class="nav-divider"></div>
            <a class="nav-link nav-logout" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>

    <div class="main-content">
        <header class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
            <h2 class="fw-bold">Manage Customers & Partners</h2>
        </header>

        <?php echo $message; ?>

        <!-- Tab Toggle -->
        <div class="entity-tabs d-flex gap-2">
            <a href="?tab=customers" class="entity-tab <?php echo $isCustomerTab ? 'active' : ''; ?>">
                <i class="bi bi-people me-2"></i> Customers (<?php echo count($customers); ?>)
            </a>
            <a href="?tab=partners" class="entity-tab <?php echo !$isCustomerTab ? 'active' : ''; ?>">
                <i class="bi bi-building me-2"></i> Partners (<?php echo count($partners); ?>)
            </a>
        </div>

        <!-- Search & Filter -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <input type="hidden" name="tab" value="<?php echo $activeTab; ?>">
                    <div class="col-md-5">
                        <label class="form-label">Search</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="text" name="search" class="form-control" placeholder="Name, email, phone, GSTIN..." value="<?php echo htmlspecialchars($searchQuery); ?>">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Status Filter</label>
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo $statusFilter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="followup required" <?php echo $statusFilter === 'followup required' ? 'selected' : ''; ?>>Follow-up Required</option>
                            <option value="rejected" <?php echo $statusFilter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-primary">Filter</button>
                        <a href="?tab=<?php echo $activeTab; ?>" class="btn btn-outline-secondary">Clear</a>
                        <button type="button" class="btn btn-success float-end" data-bs-toggle="modal" data-bs-target="#addModal">
                            <i class="bi bi-plus-lg me-1"></i> Add <?php echo $isCustomerTab ? 'Customer' : 'Partner'; ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Data Table -->
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-compact mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Address</th>
                                <th>Phone</th>
                                <th>Email</th>
                                <th>GSTIN</th>
                                <th>Notes</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($isCustomerTab): ?>
                                <?php if (empty($customers)): ?>
                                    <tr><td colspan="10" class="text-center py-4 text-muted">No customers found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($customers as $c): 
                                        if (!empty($statusFilter) && $c['status'] !== $statusFilter) continue;
                                    ?>
                                        <tr>
                                            <td><?php echo $c['id']; ?></td>
                                            <td class="fw-semibold"><?php echo htmlspecialchars($c['name']); ?></td>
                                            <td class="address-cell" title="<?php echo htmlspecialchars($c['address']); ?>">
                                                <?php echo htmlspecialchars($c['address'] ?: '-'); ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($c['phone'] ?: '-'); ?></td>
                                            <td><?php echo htmlspecialchars($c['email'] ?: '-'); ?></td>
                                            <td><?php echo htmlspecialchars($c['gstin'] ?: '-'); ?></td>
                                            <td class="notes-cell" title="<?php echo htmlspecialchars($c['notes']); ?>">
                                                <?php echo htmlspecialchars($c['notes'] ?: '-'); ?>
                                            </td>
                                            <td>
                                                <span class="badge status-badge <?php echo getStatusBadgeClass($c['status']); ?>">
                                                    <?php echo getStatusLabel($c['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('d M Y', strtotime($c['created_at'])); ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary edit-btn" data-bs-toggle="modal" data-bs-target="#editModal"
                                                    data-type="customer"
                                                    data-id="<?php echo $c['id']; ?>"
                                                    data-name="<?php echo htmlspecialchars($c['name']); ?>"
                                                    data-company_name="<?php echo htmlspecialchars($c['company_name'] ?? ''); ?>"
                                                    data-address="<?php echo htmlspecialchars($c['address']); ?>"
                                                    data-phone="<?php echo htmlspecialchars($c['phone']); ?>"
                                                    data-alt_phone="<?php echo htmlspecialchars($c['alt_phone'] ?? ''); ?>"
                                                    data-email="<?php echo htmlspecialchars($c['email']); ?>"
                                                    data-gstin="<?php echo htmlspecialchars($c['gstin']); ?>"
                                                    data-lead_source="<?php echo htmlspecialchars($c['lead_source'] ?? ''); ?>"
                                                    data-product_phase="<?php echo htmlspecialchars($c['product_phase'] ?? ''); ?>"
                                                    data-status="<?php echo $c['status']; ?>"
                                                    data-follow_up_date="<?php echo $c['follow_up_date'] ?? ''; ?>"
                                                    data-next_action="<?php echo htmlspecialchars($c['next_action'] ?? ''); ?>"
                                                    data-last_contacted_date="<?php echo $c['last_contacted_date'] ?? ''; ?>"
                                                    data-notes="<?php echo htmlspecialchars($c['notes']); ?>">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger delete-btn"
                                                    data-type="customer"
                                                    data-id="<?php echo $c['id']; ?>"
                                                    data-name="<?php echo htmlspecialchars($c['name']); ?>">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if (empty($partners)): ?>
                                    <tr><td colspan="10" class="text-center py-4 text-muted">No partners found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($partners as $p): 
                                        if (!empty($statusFilter) && $p['status'] !== $statusFilter) continue;
                                    ?>
                                        <tr>
                                            <td><?php echo $p['id']; ?></td>
                                            <td class="fw-semibold"><?php echo htmlspecialchars($p['name']); ?></td>
                                            <td class="address-cell" title="<?php echo htmlspecialchars($p['address']); ?>">
                                                <?php echo htmlspecialchars($p['address'] ?: '-'); ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($p['phone'] ?: '-'); ?></td>
                                            <td><?php echo htmlspecialchars($p['email'] ?: '-'); ?></td>
                                            <td><?php echo htmlspecialchars($p['gstin'] ?: '-'); ?></td>
                                            <td class="notes-cell" title="<?php echo htmlspecialchars($p['notes']); ?>">
                                                <?php echo htmlspecialchars($p['notes'] ?: '-'); ?>
                                            </td>
                                            <td>
                                                <span class="badge status-badge <?php echo getStatusBadgeClass($p['status']); ?>">
                                                    <?php echo getStatusLabel($p['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('d M Y', strtotime($p['created_at'])); ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary edit-btn" data-bs-toggle="modal" data-bs-target="#editModal"
                                                    data-type="partner"
                                                    data-id="<?php echo $p['id']; ?>"
                                                    data-name="<?php echo htmlspecialchars($p['name']); ?>"
                                                    data-company_name="<?php echo htmlspecialchars($p['company_name'] ?? ''); ?>"
                                                    data-address="<?php echo htmlspecialchars($p['address']); ?>"
                                                    data-phone="<?php echo htmlspecialchars($p['phone']); ?>"
                                                    data-alt_phone="<?php echo htmlspecialchars($p['alt_phone'] ?? ''); ?>"
                                                    data-email="<?php echo htmlspecialchars($p['email']); ?>"
                                                    data-gstin="<?php echo htmlspecialchars($p['gstin']); ?>"
                                                    data-lead_source="<?php echo htmlspecialchars($p['lead_source'] ?? ''); ?>"
                                                    data-product_phase="<?php echo htmlspecialchars($p['product_phase'] ?? ''); ?>"
                                                    data-status="<?php echo $p['status']; ?>"
                                                    data-follow_up_date="<?php echo $p['follow_up_date'] ?? ''; ?>"
                                                    data-next_action="<?php echo htmlspecialchars($p['next_action'] ?? ''); ?>"
                                                    data-last_contacted_date="<?php echo $p['last_contacted_date'] ?? ''; ?>"
                                                    data-notes="<?php echo htmlspecialchars($p['notes']); ?>">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger delete-btn"
                                                    data-type="partner"
                                                    data-id="<?php echo $p['id']; ?>"
                                                    data-name="<?php echo htmlspecialchars($p['name']); ?>">
                                                    <i class="bi bi-trash"></i>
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

    <!-- Add Modal -->
    <div class="modal fade" id="addModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="entity_type" value="<?php echo $isCustomerTab ? 'customer' : 'partner'; ?>">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-header">
                        <h5 class="modal-title">Add New <?php echo $isCustomerTab ? 'Customer' : 'Partner'; ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Contact Name *</label>
                                <input type="text" name="name" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Company Name</label>
                                <input type="text" name="company_name" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Alt Phone</label>
                                <input type="text" name="alt_phone" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">GSTIN</label>
                                <input type="text" name="gstin" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Lead Source</label>
                                <input type="text" name="lead_source" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Product Phase</label>
                                <input type="text" name="product_phase" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Address</label>
                                <textarea name="address" class="form-control" rows="2"></textarea>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select">
                                    <option value="pending">Pending</option>
                                    <option value="approved">Approved</option>
                                    <option value="followup required">Follow up</option>
                                    <option value="rejected">Rejected</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Follow-up Date</label>
                                <input type="date" name="follow_up_date" class="form-control">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Last Contacted</label>
                                <input type="date" name="last_contacted_date" class="form-control">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Next Action</label>
                                <input type="text" name="next_action" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" class="form-control" rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="entity_type" id="edit_entity_type">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">
                    <div class="modal-header text-primary">
                        <h5 class="modal-title">Edit <span id="edit_entity_label"></span></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Contact Name *</label>
                                <input type="text" name="name" id="edit_name" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Company Name</label>
                                <input type="text" name="company_name" id="edit_company_name" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" id="edit_phone" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Alt Phone</label>
                                <input type="text" name="alt_phone" id="edit_alt_phone" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" id="edit_email" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">GSTIN</label>
                                <input type="text" name="gstin" id="edit_gstin" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Lead Source</label>
                                <input type="text" name="lead_source" id="edit_lead_source" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Product Phase</label>
                                <input type="text" name="product_phase" id="edit_product_phase" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Address</label>
                                <textarea name="address" id="edit_address" class="form-control" rows="2"></textarea>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Status</label>
                                <select name="status" id="edit_status" class="form-select">
                                    <option value="pending">Pending</option>
                                    <option value="approved">Approved</option>
                                    <option value="followup required">Follow up</option>
                                    <option value="rejected">Rejected</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Follow-up Date</label>
                                <input type="date" name="follow_up_date" id="edit_follow_up_date" class="form-control">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Last Contacted</label>
                                <input type="date" name="last_contacted_date" id="edit_last_contacted_date" class="form-control">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Next Action</label>
                                <input type="text" name="next_action" id="edit_next_action" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" id="edit_notes" class="form-control" rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Form -->
    <form id="deleteForm" method="POST" style="display:none;">
        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
        <input type="hidden" name="entity_type" id="delete_entity_type">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="delete_id">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
    <script>
        // Edit button handler
        document.querySelectorAll('.edit-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                document.getElementById('edit_entity_type').value = this.dataset.type;
                document.getElementById('edit_entity_label').textContent = this.dataset.type === 'customer' ? 'Customer' : 'Partner';
                document.getElementById('edit_id').value = this.dataset.id;
                document.getElementById('edit_name').value = this.dataset.name;
                document.getElementById('edit_company_name').value = this.dataset.company_name;
                document.getElementById('edit_address').value = this.dataset.address;
                document.getElementById('edit_phone').value = this.dataset.phone;
                document.getElementById('edit_alt_phone').value = this.dataset.alt_phone;
                document.getElementById('edit_email').value = this.dataset.email;
                document.getElementById('edit_gstin').value = this.dataset.gstin;
                document.getElementById('edit_lead_source').value = this.dataset.lead_source;
                document.getElementById('edit_product_phase').value = this.dataset.product_phase;
                document.getElementById('edit_status').value = this.dataset.status;
                document.getElementById('edit_follow_up_date').value = this.dataset.follow_up_date;
                document.getElementById('edit_next_action').value = this.dataset.next_action;
                document.getElementById('edit_last_contacted_date').value = this.dataset.last_contacted_date;
                document.getElementById('edit_notes').value = this.dataset.notes;
            });
        });

        // Delete button handler
        document.querySelectorAll('.delete-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const typeLabel = this.dataset.type === 'customer' ? 'customer' : 'partner';
                if (confirm('Are you sure you want to delete ' + typeLabel + ' "' + this.dataset.name + '"?')) {
                    document.getElementById('delete_entity_type').value = this.dataset.type;
                    document.getElementById('delete_id').value = this.dataset.id;
                    document.getElementById('deleteForm').submit();
                }
            });
        });
    </script>
</body>
</html>

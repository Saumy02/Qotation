<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Customer.php';
require_once '../models/Setting.php';
require_once '../helpers/auth.php';
require_login();

if (has_role('admin')) {
    header('Location: ' . BASE_URL . 'admin/dashboard.php');
    exit;
}

$customerModel = new Customer($pdo);
$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

$isAdmin = has_role('admin');
$userId = $isAdmin ? null : $_SESSION['user_id'];

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token($_POST['csrf_token']);
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $data = [
            'name' => clean($_POST['name'] ?? ''),
            'address' => $_POST['address'] ?? '',
            'phone' => clean($_POST['phone'] ?? ''),
            'email' => clean($_POST['email'] ?? ''),
            'gstin' => clean($_POST['gstin'] ?? ''),
            'status' => clean($_POST['status'] ?? 'active'),
            'notes' => $_POST['notes'] ?? ''
        ];

        if ($action === 'add') {
            $data['user_id'] = $_SESSION['user_id'];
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

$searchQuery = $_GET['search'] ?? '';
if (!empty($searchQuery)) {
    $customers = $customerModel->search($searchQuery, $userId);
} else {
    $customers = $customerModel->getAll($userId, true);
}

$csrf_token = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Customers | <?php echo APP_NAME; ?></title>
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
            <h2 class="fw-bold">Manage Customers</h2>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCustomerModal">
                <i class="bi bi-plus-lg me-2"></i> Add Customer
            </button>
        </header>

        <?php echo $message; ?>

        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-6">
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="text" name="search" class="form-control" placeholder="Search by name, email, phone, GSTIN..." value="<?php echo htmlspecialchars($searchQuery); ?>">
                            <button type="submit" class="btn btn-outline-primary">Search</button>
                            <?php if (!empty($searchQuery)): ?>
                                <a href="customers.php" class="btn btn-outline-secondary">Clear</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Name</th>
                                <th>Contact</th>
                                <th>GSTIN</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($customers)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">No customers found. Add your first customer!</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($customers as $c): ?>
                                    <tr>
                                        <td class="fw-semibold">
                                            <?php echo htmlspecialchars($c['name']); ?>
                                            <?php if (!empty($c['address'])): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars(substr($c['address'], 0, 50)) . (strlen($c['address']) > 50 ? '...' : ''); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($c['phone'])): ?>
                                                <div><i class="bi bi-telephone me-1"></i> <?php echo htmlspecialchars($c['phone']); ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($c['email'])): ?>
                                                <div><i class="bi bi-envelope me-1"></i> <?php echo htmlspecialchars($c['email']); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($c['gstin'] ?? '-'); ?></td>
                                        <td>
                                            <span class="badge <?php echo $c['status'] === 'active' ? 'bg-success' : 'bg-secondary'; ?>">
                                                <?php echo ucfirst($c['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-outline-primary btn-action edit-btn"
                                                data-bs-toggle="modal" data-bs-target="#editCustomerModal"
                                                data-id="<?php echo $c['id']; ?>"
                                                data-name="<?php echo htmlspecialchars($c['name']); ?>"
                                                data-address="<?php echo htmlspecialchars($c['address']); ?>"
                                                data-phone="<?php echo htmlspecialchars($c['phone']); ?>"
                                                data-email="<?php echo htmlspecialchars($c['email']); ?>"
                                                data-gstin="<?php echo htmlspecialchars($c['gstin']); ?>"
                                                data-status="<?php echo $c['status']; ?>"
                                                data-notes="<?php echo htmlspecialchars($c['notes']); ?>">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-danger btn-action delete-btn"
                                                data-id="<?php echo $c['id']; ?>"
                                                data-name="<?php echo htmlspecialchars($c['name']); ?>">
                                                <i class="bi bi-trash"></i>
                                            </button>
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

    <div class="modal fade" id="addCustomerModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-header">
                        <h5 class="modal-title">Add New Customer</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-12">
                                <label class="form-label">Customer/Company Name *</label>
                                <input type="text" name="name" class="form-control" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Address</label>
                                <textarea name="address" class="form-control" rows="3"></textarea>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">GSTIN</label>
                                <input type="text" name="gstin" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" class="form-control" rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Customer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editCustomerModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">
                    <div class="modal-header text-primary">
                        <h5 class="modal-title">Edit Customer</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-12">
                                <label class="form-label">Customer/Company Name *</label>
                                <input type="text" name="name" id="edit_name" class="form-control" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Address</label>
                                <textarea name="address" id="edit_address" class="form-control" rows="3"></textarea>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" id="edit_phone" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" id="edit_email" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">GSTIN</label>
                                <input type="text" name="gstin" id="edit_gstin" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Status</label>
                                <select name="status" id="edit_status" class="form-select">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" id="edit_notes" class="form-control" rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Customer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <form id="deleteForm" method="POST" style="display:none;">
        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="delete_id">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
    <script>
        document.querySelectorAll('.edit-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                document.getElementById('edit_id').value = this.dataset.id;
                document.getElementById('edit_name').value = this.dataset.name;
                document.getElementById('edit_address').value = this.dataset.address;
                document.getElementById('edit_phone').value = this.dataset.phone;
                document.getElementById('edit_email').value = this.dataset.email;
                document.getElementById('edit_gstin').value = this.dataset.gstin;
                document.getElementById('edit_status').value = this.dataset.status;
                document.getElementById('edit_notes').value = this.dataset.notes;
            });
        });

        document.querySelectorAll('.delete-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                if (confirm('Are you sure you want to delete customer "' + this.dataset.name + '"?')) {
                    document.getElementById('delete_id').value = this.dataset.id;
                    document.getElementById('deleteForm').submit();
                }
            });
        });
    </script>
</body>
</html>

<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Product.php';
require_once '../models/Setting.php';
require_login();
require_admin();

$productModel = new Product($pdo);
$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();
$message = '';

// Handle CRUD Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token($_POST['csrf_token']);

    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'add' || $_POST['action'] === 'edit') {
            $data = [
                'code' => clean($_POST['code'] ?? ''),
                'hsn' => clean($_POST['hsn'] ?? ''),
                'description' => $_POST['description'] ?? '', // keep html or formatting if needed
                'price' => floatval($_POST['price'] ?? 0),
                'type' => clean($_POST['type'] ?? 'Hardware'),
                'warranty' => clean($_POST['warranty'] ?? ''),
                'suggested_users' => clean($_POST['suggested_users'] ?? ''),
                'default_notes' => $_POST['default_notes'] ?? ''
            ];
        }

        if ($_POST['action'] === 'add') {
            if ($productModel->create($data)) {
                $message = '<div class="alert alert-success">Product added successfully!</div>';
            }
        } elseif ($_POST['action'] === 'edit') {
            $id = intval($_POST['id']);
            if ($productModel->update($id, $data)) {
                $message = '<div class="alert alert-success">Product updated successfully!</div>';
            }
        } elseif ($_POST['action'] === 'delete') {
            $id = intval($_POST['id']);
            try {
                if ($productModel->delete($id)) {
                    $message = '<div class="alert alert-success">Product deleted successfully!</div>';
                }
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $message = '<div class="alert alert-danger">Cannot delete product because it is used in one or more quotations.</div>';
                } else {
                    $message = '<div class="alert alert-danger">An error occurred: ' . htmlspecialchars($e->getMessage()) . '</div>';
                }
            }
        }
    }
}

$products = $productModel->getAll();
$csrf_token = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Products |
        <?php echo APP_NAME; ?>
    </title>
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
            <a class="nav-link" href="dashboard.php#crm"><i class="bi bi-graph-up"></i> Analytics</a>
            <a class="nav-link active" href="products.php"><i class="bi bi-box-seam"></i> Products</a>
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
            <h2 class="fw-bold">Manage Products</h2>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addProductModal">
                <i class="bi bi-plus-lg me-2"></i> Add Product
            </button>
        </header>

        <?php echo $message; ?>

        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Code</th>
                                <th>Description</th>
                                <th>Type</th>
                                <th>HSN</th>
                                <th>Price</th>
                                <th>Warranty</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $p): ?>
                                <tr>
                                    <td class="fw-semibold">
                                        <?php echo $p['code']; ?>
                                    </td>
                                    <td style="max-width: 300px;" class="text-truncate">
                                        <?php echo $p['description']; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-info"><?php echo $p['type'] ?? 'Hardware'; ?></span>
                                    </td>
                                    <td>
                                        <?php echo $p['hsn']; ?>
                                    </td>
                                    <td>₹
                                        <?php echo number_format($p['price'], 2); ?>
                                    </td>
                                    <td>
                                        <?php echo $p['warranty']; ?>
                                    </td>
                                    <td>
                                        <button class="btn btn-sm btn-outline-primary btn-action edit-btn"
                                            data-bs-toggle="modal" data-bs-target="#editProductModal"
                                            data-id="<?php echo $p['id']; ?>" data-code="<?php echo $p['code']; ?>"
                                            data-hsn="<?php echo $p['hsn']; ?>"
                                            data-type="<?php echo $p['type'] ?? 'Hardware'; ?>"
                                            data-description="<?php echo htmlspecialchars($p['description']); ?>"
                                            data-price="<?php echo $p['price']; ?>"
                                            data-warranty="<?php echo $p['warranty']; ?>"
                                            data-suggested="<?php echo $p['suggested_users']; ?>"
                                            data-notes="<?php echo htmlspecialchars($p['default_notes']); ?>">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button class="btn btn-sm btn-outline-danger btn-action delete-btn"
                                            data-id="<?php echo $p['id']; ?>" data-code="<?php echo $p['code']; ?>">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Product Modal -->
    <div class="modal fade" id="addProductModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-header">
                        <h5 class="modal-title">Add New Product</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Product Code</label>
                                <input type="text" name="code" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">HSN/SAC</label>
                                <input type="text" name="hsn" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Product Type</label>
                                <select name="type" class="form-select" required>
                                    <option value="Hardware">Hardware</option>
                                    <option value="Service">Service</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Description</label>
                                <textarea name="description" class="form-control" rows="3" required></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Unit Price (₹)</label>
                                <input type="number" name="price" step="0.01" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Warranty Details</label>
                                <input type="text" name="warranty" class="form-control">
                            </div>
                            <div class="col-md-12">
                                <label class="form-label">Suggested Users</label>
                                <input type="text" name="suggested_users" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Default Notes</label>
                                <textarea name="default_notes" class="form-control" rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Product</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Product Modal -->
    <div class="modal fade" id="editProductModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">
                    <div class="modal-header text-primary">
                        <h5 class="modal-title">Edit Product</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Product Code</label>
                                <input type="text" name="code" id="edit_code" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">HSN/SAC</label>
                                <input type="text" name="hsn" id="edit_hsn" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Product Type</label>
                                <select name="type" id="edit_type" class="form-select" required>
                                    <option value="Hardware">Hardware</option>
                                    <option value="Service">Service</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Description</label>
                                <textarea name="description" id="edit_description" class="form-control" rows="3"
                                    required></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Unit Price (₹)</label>
                                <input type="number" name="price" id="edit_price" step="0.01" class="form-control"
                                    required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Warranty Details</label>
                                <input type="text" name="warranty" id="edit_warranty" class="form-control">
                            </div>
                            <div class="col-md-12">
                                <label class="form-label">Suggested Users</label>
                                <input type="text" name="suggested_users" id="edit_suggested" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Default Notes</label>
                                <textarea name="default_notes" id="edit_notes" class="form-control" rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Product</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Form (Hidden) -->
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
                document.getElementById('edit_code').value = this.dataset.code;
                document.getElementById('edit_hsn').value = this.dataset.hsn;
                document.getElementById('edit_type').value = this.dataset.type;
                document.getElementById('edit_description').value = this.dataset.description;
                document.getElementById('edit_price').value = this.dataset.price;
                document.getElementById('edit_warranty').value = this.dataset.warranty;
                document.getElementById('edit_suggested').value = this.dataset.suggested;
                document.getElementById('edit_notes').value = this.dataset.notes;
            });
        });

        document.querySelectorAll('.delete-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                if (confirm('Are you sure you want to delete product ' + this.dataset.code + '?')) {
                    document.getElementById('delete_id').value = this.dataset.id;
                    document.getElementById('deleteForm').submit();
                }
            });
        });
    </script>
</body>

</html>
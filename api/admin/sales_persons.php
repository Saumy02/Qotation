<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/SalesPerson.php';
require_once '../models/Setting.php';
require_login();
require_admin();

$salesPersonModel = new SalesPerson($pdo);
$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token($_POST['csrf_token']);

    if (isset($_POST['action'])) {
        $data = [
            'name' => clean($_POST['name']),
            'email' => clean($_POST['email']),
            'phone' => clean($_POST['phone'])
        ];

        if ($_POST['action'] === 'add') {
            if ($salesPersonModel->create($data)) {
                $message = '<div class="alert alert-success">Sales person added!</div>';
            }
        } elseif ($_POST['action'] === 'edit') {
            $id = intval($_POST['id']);
            if ($salesPersonModel->update($id, $data)) {
                $message = '<div class="alert alert-success">Sales person updated!</div>';
            }
        } elseif ($_POST['action'] === 'delete') {
            $id = intval($_POST['id']);
            if ($salesPersonModel->delete($id)) {
                $message = '<div class="alert alert-success">Sales person deleted!</div>';
            }
        }
    }
}

$persons = $salesPersonModel->getAll();
$csrf_token = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Sales Persons |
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
            <h2 class="fw-bold">Sales Persons</h2>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPersonModal">
                <i class="bi bi-plus-lg me-2"></i> Add Person
            </button>
        </header>

        <?php echo $message; ?>

        <div class="row">
            <?php foreach ($persons as $p): ?>
                <div class="col-md-4">
                    <div class="card p-3">
                        <div class="d-flex align-items-center mb-2">
                            <div class="bg-primary bg-opacity-10 text-primary rounded-circle p-3 me-3">
                                <i class="bi bi-person fs-3"></i>
                            </div>
                            <div>
                                <h5 class="mb-0 fw-bold">
                                    <a href="sales_person_profile.php?sp_id=<?php echo intval($p['id']); ?>" class="text-decoration-none">
                                        <?php echo $p['name']; ?>
                                    </a>
                                </h5>
                                <small class="text-muted">ID: #
                                    <?php echo $p['id']; ?>
                                </small>
                            </div>
                        </div>
                        <div class="mb-3">
                            <div class="small"><i class="bi bi-envelope me-2 text-primary"></i>
                                <?php echo $p['email']; ?>
                            </div>
                            <div class="small"><i class="bi bi-phone me-2 text-primary"></i>
                                <?php echo $p['phone']; ?>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end gap-2">
                            <button class="btn btn-sm btn-outline-primary edit-btn" data-bs-toggle="modal"
                                data-bs-target="#editPersonModal" data-id="<?php echo $p['id']; ?>"
                                data-name="<?php echo $p['name']; ?>" data-email="<?php echo $p['email']; ?>"
                                data-phone="<?php echo $p['phone']; ?>">Edit</button>
                            <button class="btn btn-sm btn-outline-danger delete-btn" data-id="<?php echo $p['id']; ?>"
                                data-name="<?php echo $p['name']; ?>">Delete</button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Modals for Add/Edit Person (Similar structure to products) -->
    <div class="modal fade" id="addPersonModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-header">
                        <h5 class="modal-title">Add Sales Person</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Name</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Person</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editPersonModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">
                    <div class="modal-header">
                        <h5 class="modal-title">Edit Sales Person</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Name</label>
                            <input type="text" name="name" id="edit_name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" id="edit_email" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" id="edit_phone" class="form-control" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Person</button>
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
                document.getElementById('edit_email').value = this.dataset.email;
                document.getElementById('edit_phone').value = this.dataset.phone;
            });
        });

        document.querySelectorAll('.delete-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                if (confirm('Delete ' + this.dataset.name + '?')) {
                    document.getElementById('delete_id').value = this.dataset.id;
                    document.getElementById('deleteForm').submit();
                }
            });
        });
    </script>
</body>

</html>
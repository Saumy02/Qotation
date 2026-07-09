<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/User.php';
require_once '../models/SalesPerson.php';
require_once '../models/TechnicalPerson.php';
require_once '../models/Setting.php';
require_login();
require_admin();

// ── Auto-migrate ──────────────────────────────────────────────────────────────
try {
    $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('admin','sales','distributor') NOT NULL DEFAULT 'sales'");
} catch (Exception $e) {}

$colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='distributor_company'")->fetchColumn();
if (!$colCheck) {
    try { $pdo->exec("ALTER TABLE users ADD COLUMN distributor_company VARCHAR(255) DEFAULT NULL"); } catch (Exception $e) {}
}

$colCheck2 = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='distributor_meetings' AND COLUMN_NAME='distributor_user_id'")->fetchColumn();
if (!$colCheck2) {
    try { $pdo->exec("ALTER TABLE distributor_meetings ADD COLUMN distributor_user_id INT DEFAULT NULL"); } catch (Exception $e) {}
}

$userModel            = new User($pdo);
$salesPersonModel     = new SalesPerson($pdo);
$technicalPersonModel = new TechnicalPerson($pdo);
$settingModel         = new Setting($pdo);
$settings             = $settingModel->getSettings();
$message              = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token($_POST['csrf_token']);
    $action = $_POST['action'] ?? '';

    // ── Login User CRUD ───────────────────────────────────────────────────────
    if ($action === 'user_add') {
        $name     = clean($_POST['name'] ?? '');
        $email    = clean($_POST['email'] ?? '');
        $password = password_hash($_POST['password'] ?? '', PASSWORD_DEFAULT);
        $role     = in_array($_POST['role'] ?? '', ['sales','distributor']) ? $_POST['role'] : 'sales';
        $company  = clean($_POST['distributor_company'] ?? '');
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, distributor_company) VALUES (?, ?, ?, ?, ?)");
        if ($stmt->execute([$name, $email, $password, $role, $role === 'distributor' ? $company : null])) {
            $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>' . ucfirst($role) . ' user created! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        }
    } elseif ($action === 'user_edit') {
        $id      = intval($_POST['id'] ?? 0);
        $name    = clean($_POST['name'] ?? '');
        $email   = clean($_POST['email'] ?? '');
        $role    = in_array($_POST['role'] ?? '', ['sales','distributor']) ? $_POST['role'] : 'sales';
        $company = clean($_POST['distributor_company'] ?? '');
        $sql     = "UPDATE users SET name=?, email=?, role=?, distributor_company=?";
        $params  = [$name, $email, $role, $role === 'distributor' ? $company : null];
        if (!empty($_POST['password'])) { $sql .= ", password=?"; $params[] = password_hash($_POST['password'], PASSWORD_DEFAULT); }
        $sql .= " WHERE id=? AND role != 'admin'"; $params[] = $id;
        if ($pdo->prepare($sql)->execute($params)) {
            $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>User updated! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        }
    } elseif ($action === 'user_delete') {
        $id = intval($_POST['id'] ?? 0);
        if ($pdo->prepare("DELETE FROM users WHERE id=? AND role != 'admin'")->execute([$id])) {
            $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>User deleted! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        }
    }

    // ── Sales Person CRUD ─────────────────────────────────────────────────────
    elseif ($action === 'sales_person_add') {
        $d = ['name' => clean($_POST['person_name'] ?? ''), 'email' => clean($_POST['person_email'] ?? ''), 'phone' => clean($_POST['person_phone'] ?? '')];
        if ($d['name'] && $d['email'] && $d['phone']) { $salesPersonModel->create($d); $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Sales person added! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>'; }
    } elseif ($action === 'sales_person_edit') {
        $pid = intval($_POST['person_id'] ?? 0);
        $d   = ['name' => clean($_POST['person_name'] ?? ''), 'email' => clean($_POST['person_email'] ?? ''), 'phone' => clean($_POST['person_phone'] ?? '')];
        if ($pid && $d['name'] && $d['email'] && $d['phone']) { $salesPersonModel->update($pid, $d); $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Sales person updated! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>'; }
    } elseif ($action === 'sales_person_delete') {
        $pid = intval($_POST['person_id'] ?? 0);
        if ($pid) { $salesPersonModel->delete($pid); $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Sales person deleted! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>'; }
    }

    // ── Technical Person CRUD ─────────────────────────────────────────────────
    elseif ($action === 'tech_person_add') {
        $d = ['name' => clean($_POST['tech_name'] ?? ''), 'email' => clean($_POST['tech_email'] ?? ''), 'phone' => clean($_POST['tech_phone'] ?? '')];
        if ($d['name'] && $d['email'] && $d['phone']) { $technicalPersonModel->create($d); $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Technical person added! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>'; }
    } elseif ($action === 'tech_person_edit') {
        $tid = intval($_POST['tech_id'] ?? 0);
        $d   = ['name' => clean($_POST['tech_name'] ?? ''), 'email' => clean($_POST['tech_email'] ?? ''), 'phone' => clean($_POST['tech_phone'] ?? '')];
        if ($tid && $d['name'] && $d['email'] && $d['phone']) { $technicalPersonModel->update($tid, $d); $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Technical person updated! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>'; }
    } elseif ($action === 'tech_person_delete') {
        $tid = intval($_POST['tech_id'] ?? 0);
        if ($tid) { $technicalPersonModel->delete($tid); $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Technical person deleted! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>'; }
    }
}

// ── Fetch data ────────────────────────────────────────────────────────────────
$salesUsers       = $userModel->getSalesUsers();
$distributorUsers = $userModel->getDistributorUsers();
$salesPersons     = $salesPersonModel->getAll();
$techPersons      = $technicalPersonModel->getAll();
$csrf_token       = generate_csrf_token();
$activeTab        = $_GET['tab'] ?? 'sales-persons';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users | <?php echo APP_NAME; ?></title>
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
        <a class="nav-link" href="crm_pipeline.php"><i class="bi bi-table"></i> Pipeline</a>
        <a class="nav-link" href="crm_analytics.php"><i class="bi bi-graph-up"></i> Analytics</a>
        <a class="nav-link" href="products.php"><i class="bi bi-box-seam"></i> Products</a>
        <a class="nav-link" href="quotations.php"><i class="bi bi-file-earmark-text"></i> Sales</a>
        <a class="nav-link active" href="users.php"><i class="bi bi-people-fill"></i> Users</a>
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
            <h2 class="fw-bold mb-1">Users</h2>
            <div class="text-muted">Manage all login accounts and CRM persons</div>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-info" id="btnAddTech" data-bs-toggle="modal" data-bs-target="#addTechModal" style="display:none!important;">
                <i class="bi bi-person-gear me-1"></i>Add Technical Person
            </button>
            <button class="btn btn-outline-primary" id="btnAddSalesPerson" data-bs-toggle="modal" data-bs-target="#addPersonModal" style="display:none!important;">
                <i class="bi bi-person-badge me-1"></i>Add Sales Person
            </button>
            <button class="btn btn-primary" id="btnAddUser" data-bs-toggle="modal" data-bs-target="#addUserModal" style="display:none!important;">
                <i class="bi bi-person-plus me-1"></i>Add User
            </button>
        </div>
    </header>

    <?php echo $message; ?>

    <!-- Tabs -->
    <div class="card mb-4">
        <div class="card-body pb-0">
            <ul class="nav nav-pills mb-3" id="usersTab" role="tablist">
                <li class="nav-item">
                    <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#panel-sales-persons" type="button" id="tab-sp">
                        <i class="bi bi-person-badge me-1"></i>Sales Persons
                        <span class="badge bg-secondary ms-1"><?php echo count($salesPersons); ?></span>
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" data-bs-toggle="pill" data-bs-target="#panel-tech-persons" type="button" id="tab-tp">
                        <i class="bi bi-person-gear me-1"></i>Technical Persons
                        <span class="badge bg-secondary ms-1"><?php echo count($techPersons); ?></span>
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" data-bs-toggle="pill" data-bs-target="#panel-sales-users" type="button" id="tab-su">
                        <i class="bi bi-people me-1"></i>Sales Users
                        <span class="badge bg-info text-dark ms-1"><?php echo count($salesUsers); ?></span>
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" data-bs-toggle="pill" data-bs-target="#panel-distributor-users" type="button" id="tab-du">
                        <i class="bi bi-shop me-1"></i>Distributor Users
                        <span class="badge bg-warning text-dark ms-1"><?php echo count($distributorUsers); ?></span>
                    </button>
                </li>
            </ul>
            <div class="row g-3 mb-3">
                <div class="col-md-5">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control" id="usersSearch" placeholder="Search by name, email…">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="tab-content" id="usersTabContent">

        <!-- ── Sales Persons ─────────────────────────────────────────────── -->
        <div class="tab-pane fade show active" id="panel-sales-persons" role="tabpanel">
            <div class="row g-3" id="salesPersonsGrid">
                <?php foreach ($salesPersons as $p): ?>
                <div class="col-md-4 users-item"
                    data-name="<?php echo htmlspecialchars(strtolower($p['name'] ?? '')); ?>"
                    data-email="<?php echo htmlspecialchars(strtolower($p['email'] ?? '')); ?>"
                    data-phone="<?php echo htmlspecialchars(strtolower($p['phone'] ?? '')); ?>">
                    <div class="card p-3 h-100">
                        <div class="d-flex align-items-center justify-content-between gap-3">
                            <div class="d-flex align-items-center gap-3">
                                <div class="bg-primary bg-opacity-10 text-primary rounded-circle p-3">
                                    <i class="bi bi-person-badge fs-4"></i>
                                </div>
                                <div>
                                    <div class="fw-bold">
                                        <a href="sales_person_profile.php?sp_id=<?php echo intval($p['id']); ?>" class="text-decoration-none">
                                            <?php echo htmlspecialchars($p['name']); ?>
                                        </a>
                                    </div>
                                    <div class="text-muted small">CRM Sales Person</div>
                                </div>
                            </div>
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown">Action</button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li><button class="dropdown-item person-edit-btn" type="button"
                                        data-bs-toggle="modal" data-bs-target="#editPersonModal"
                                        data-id="<?php echo intval($p['id']); ?>"
                                        data-name="<?php echo htmlspecialchars($p['name']); ?>"
                                        data-email="<?php echo htmlspecialchars($p['email']); ?>"
                                        data-phone="<?php echo htmlspecialchars($p['phone']); ?>">Edit</button></li>
                                    <li><button class="dropdown-item text-danger person-delete-btn"
                                        data-id="<?php echo intval($p['id']); ?>"
                                        data-name="<?php echo htmlspecialchars($p['name']); ?>">Delete</button></li>
                                </ul>
                            </div>
                        </div>
                        <div class="mt-3">
                            <div class="small text-muted"><i class="bi bi-envelope me-2"></i><?php echo htmlspecialchars($p['email'] ?? ''); ?></div>
                            <div class="small text-muted"><i class="bi bi-phone me-2"></i><?php echo htmlspecialchars($p['phone'] ?? ''); ?></div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($salesPersons)): ?>
                <div class="col-12 text-center text-muted py-4"><i class="bi bi-person-badge fs-1 d-block mb-2"></i>No sales persons yet.</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ── Technical Persons ─────────────────────────────────────────── -->
        <div class="tab-pane fade" id="panel-tech-persons" role="tabpanel">
            <div class="row g-3" id="techPersonsGrid">
                <?php foreach ($techPersons as $p): ?>
                <div class="col-md-4 users-item"
                    data-name="<?php echo htmlspecialchars(strtolower($p['name'] ?? '')); ?>"
                    data-email="<?php echo htmlspecialchars(strtolower($p['email'] ?? '')); ?>"
                    data-phone="<?php echo htmlspecialchars(strtolower($p['phone'] ?? '')); ?>">
                    <div class="card p-3 h-100">
                        <div class="d-flex align-items-center justify-content-between gap-3">
                            <div class="d-flex align-items-center gap-3">
                                <div class="bg-info bg-opacity-10 text-info rounded-circle p-3">
                                    <i class="bi bi-person-gear fs-4"></i>
                                </div>
                                <div>
                                    <div class="fw-bold"><?php echo htmlspecialchars($p['name']); ?></div>
                                    <div class="text-muted small">Technical Person</div>
                                </div>
                            </div>
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown">Action</button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li><button class="dropdown-item tech-edit-btn" type="button"
                                        data-bs-toggle="modal" data-bs-target="#editTechModal"
                                        data-id="<?php echo intval($p['id']); ?>"
                                        data-name="<?php echo htmlspecialchars($p['name']); ?>"
                                        data-email="<?php echo htmlspecialchars($p['email']); ?>"
                                        data-phone="<?php echo htmlspecialchars($p['phone']); ?>">Edit</button></li>
                                    <li><button class="dropdown-item text-danger tech-delete-btn"
                                        data-id="<?php echo intval($p['id']); ?>"
                                        data-name="<?php echo htmlspecialchars($p['name']); ?>">Delete</button></li>
                                </ul>
                            </div>
                        </div>
                        <div class="mt-3">
                            <div class="small text-muted"><i class="bi bi-envelope me-2"></i><?php echo htmlspecialchars($p['email'] ?? ''); ?></div>
                            <div class="small text-muted"><i class="bi bi-phone me-2"></i><?php echo htmlspecialchars($p['phone'] ?? ''); ?></div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($techPersons)): ?>
                <div class="col-12 text-center text-muted py-4"><i class="bi bi-person-gear fs-1 d-block mb-2"></i>No technical persons yet.</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ── Sales Login Users ──────────────────────────────────────────── -->
        <div class="tab-pane fade" id="panel-sales-users" role="tabpanel">
            <div class="card">
                <div class="card-body">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr><th>Name</th><th>Email</th><th>Role</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($salesUsers as $u): ?>
                            <tr class="users-item"
                                data-name="<?php echo htmlspecialchars(strtolower($u['name'] ?? '')); ?>"
                                data-email="<?php echo htmlspecialchars(strtolower($u['email'] ?? '')); ?>"
                                data-phone="">
                                <td class="fw-semibold"><?php echo htmlspecialchars($u['name']); ?></td>
                                <td><?php echo htmlspecialchars($u['email']); ?></td>
                                <td><span class="badge bg-info text-dark">Sales</span></td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary edit-user-btn"
                                        data-bs-toggle="modal" data-bs-target="#editUserModal"
                                        data-id="<?php echo $u['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($u['name']); ?>"
                                        data-email="<?php echo htmlspecialchars($u['email']); ?>"
                                        data-role="sales" data-company="">Edit</button>
                                    <button class="btn btn-sm btn-outline-danger delete-user-btn"
                                        data-id="<?php echo $u['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($u['name']); ?>">Delete</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($salesUsers)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">No sales users yet.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ── Distributor Login Users ────────────────────────────────────── -->
        <div class="tab-pane fade" id="panel-distributor-users" role="tabpanel">
            <div class="card">
                <div class="card-body">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr><th>Name</th><th>Email</th><th>Company / Distributor</th><th>Role</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($distributorUsers as $u): ?>
                            <tr class="users-item"
                                data-name="<?php echo htmlspecialchars(strtolower($u['name'] ?? '')); ?>"
                                data-email="<?php echo htmlspecialchars(strtolower($u['email'] ?? '')); ?>"
                                data-phone="<?php echo htmlspecialchars(strtolower($u['distributor_company'] ?? '')); ?>">
                                <td class="fw-semibold"><?php echo htmlspecialchars($u['name']); ?></td>
                                <td><?php echo htmlspecialchars($u['email']); ?></td>
                                <td>
                                    <?php if (!empty($u['distributor_company'])): ?>
                                    <span class="badge bg-warning text-dark"><?php echo htmlspecialchars($u['distributor_company']); ?></span>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                                <td><span class="badge bg-warning text-dark"><i class="bi bi-shop me-1"></i>Distributor</span></td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary edit-user-btn"
                                        data-bs-toggle="modal" data-bs-target="#editUserModal"
                                        data-id="<?php echo $u['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($u['name']); ?>"
                                        data-email="<?php echo htmlspecialchars($u['email']); ?>"
                                        data-role="distributor"
                                        data-company="<?php echo htmlspecialchars($u['distributor_company'] ?? ''); ?>">Edit</button>
                                    <button class="btn btn-sm btn-outline-danger delete-user-btn"
                                        data-id="<?php echo $u['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($u['name']); ?>">Delete</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($distributorUsers)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">
                                <i class="bi bi-shop fs-1 d-block mb-2"></i>
                                No distributor users yet. Click <strong>Add User</strong> and select <em>Distributor</em>.
                            </td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div><!-- /tab-content -->
</div><!-- /main-content -->

<!-- ══ ADD USER MODAL ══════════════════════════════════════════════════════════ -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <input type="hidden" name="action"     value="user_add">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="bi bi-person-plus me-2"></i>Add Login User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Role <span class="text-danger">*</span></label>
                        <div class="d-flex gap-3">
                            <div class="form-check">
                                <input class="form-check-input role-radio" type="radio" name="role" id="role_sales" value="sales" checked>
                                <label class="form-check-label" for="role_sales"><span class="badge bg-info text-dark">Sales User</span></label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input role-radio" type="radio" name="role" id="role_distributor" value="distributor">
                                <label class="form-check-label" for="role_distributor"><span class="badge bg-warning text-dark">Distributor</span></label>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3"><label class="form-label">Name <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" required placeholder="Full name"></div>
                    <div class="mb-3"><label class="form-label">Email <span class="text-danger">*</span></label><input type="email" name="email" class="form-control" required placeholder="email@example.com"></div>
                    <div class="mb-3"><label class="form-label">Password <span class="text-danger">*</span></label><input type="password" name="password" class="form-control" required placeholder="Min 6 characters"></div>
                    <div class="mb-3" id="add_company_wrap" style="display:none;">
                        <label class="form-label fw-semibold">Company / Distributor Name <span class="text-danger">*</span></label>
                        <input type="text" name="distributor_company" id="add_company" class="form-control" placeholder="e.g. Texonic Instruments">
                        <div class="form-text">Links their login to Distributor Tracker records.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Create User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ══ EDIT USER MODAL ════════════════════════════════════════════════════════ -->
<div class="modal fade" id="editUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <input type="hidden" name="action"     value="user_edit">
                <input type="hidden" name="id"         id="edit_id">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil me-2"></i>Edit User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Role</label>
                        <div class="d-flex gap-3">
                            <div class="form-check">
                                <input class="form-check-input edit-role-radio" type="radio" name="role" id="edit_role_sales" value="sales">
                                <label class="form-check-label" for="edit_role_sales"><span class="badge bg-info text-dark">Sales User</span></label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input edit-role-radio" type="radio" name="role" id="edit_role_distributor" value="distributor">
                                <label class="form-check-label" for="edit_role_distributor"><span class="badge bg-warning text-dark">Distributor</span></label>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3"><label class="form-label">Name</label><input type="text" name="name" id="edit_name" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" id="edit_email" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">New Password <span class="text-muted fw-normal">(leave blank to keep)</span></label><input type="password" name="password" class="form-control"></div>
                    <div class="mb-3" id="edit_company_wrap" style="display:none;">
                        <label class="form-label fw-semibold">Company / Distributor Name</label>
                        <input type="text" name="distributor_company" id="edit_company" class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ══ ADD SALES PERSON MODAL ════════════════════════════════════════════════ -->
<div class="modal fade" id="addPersonModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <input type="hidden" name="action"     value="sales_person_add">
                <div class="modal-header"><h5 class="modal-title fw-bold"><i class="bi bi-person-badge me-2"></i>Add Sales Person</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Name <span class="text-danger">*</span></label><input type="text" name="person_name" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Email <span class="text-danger">*</span></label><input type="email" name="person_email" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Phone <span class="text-danger">*</span></label><input type="text" name="person_phone" class="form-control" required></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save</button></div>
            </form>
        </div>
    </div>
</div>

<!-- ══ EDIT SALES PERSON MODAL ═══════════════════════════════════════════════ -->
<div class="modal fade" id="editPersonModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <input type="hidden" name="action"     value="sales_person_edit">
                <input type="hidden" name="person_id"  id="person_edit_id">
                <div class="modal-header"><h5 class="modal-title fw-bold"><i class="bi bi-pencil me-2"></i>Edit Sales Person</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Name</label><input type="text" name="person_name" id="person_edit_name" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Email</label><input type="email" name="person_email" id="person_edit_email" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Phone</label><input type="text" name="person_phone" id="person_edit_phone" class="form-control" required></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Update</button></div>
            </form>
        </div>
    </div>
</div>

<!-- ══ ADD TECHNICAL PERSON MODAL ════════════════════════════════════════════ -->
<div class="modal fade" id="addTechModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <input type="hidden" name="action"     value="tech_person_add">
                <div class="modal-header"><h5 class="modal-title fw-bold"><i class="bi bi-person-gear me-2"></i>Add Technical Person</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Name <span class="text-danger">*</span></label><input type="text" name="tech_name" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Email <span class="text-danger">*</span></label><input type="email" name="tech_email" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Phone <span class="text-danger">*</span></label><input type="text" name="tech_phone" class="form-control" required></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-info text-white"><i class="bi bi-save me-1"></i>Save</button></div>
            </form>
        </div>
    </div>
</div>

<!-- ══ EDIT TECHNICAL PERSON MODAL ═══════════════════════════════════════════ -->
<div class="modal fade" id="editTechModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <input type="hidden" name="action"     value="tech_person_edit">
                <input type="hidden" name="tech_id"    id="tech_edit_id">
                <div class="modal-header"><h5 class="modal-title fw-bold"><i class="bi bi-pencil me-2"></i>Edit Technical Person</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Name</label><input type="text" name="tech_name" id="tech_edit_name" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Email</label><input type="email" name="tech_email" id="tech_edit_email" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Phone</label><input type="text" name="tech_phone" id="tech_edit_phone" class="form-control" required></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-info text-white"><i class="bi bi-save me-1"></i>Update</button></div>
            </form>
        </div>
    </div>
</div>

<!-- Hidden delete forms -->
<form id="deleteUserForm" method="POST" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
    <input type="hidden" name="action"     value="user_delete">
    <input type="hidden" name="id"         id="delete_user_id">
</form>
<form id="personDeleteForm" method="POST" style="display:none;">
    <input type="hidden" name="csrf_token"  value="<?php echo $csrf_token; ?>">
    <input type="hidden" name="action"      value="sales_person_delete">
    <input type="hidden" name="person_id"   id="person_delete_id">
</form>
<form id="techDeleteForm" method="POST" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
    <input type="hidden" name="action"     value="tech_person_delete">
    <input type="hidden" name="tech_id"    id="tech_delete_id">
</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/theme-toggle.js"></script>
<script>
// ── Show correct Add button per active tab ────────────────────────────────────
const tabBtnMap = {
    'tab-sp': 'btnAddSalesPerson',
    'tab-tp': 'btnAddTech',
    'tab-su': 'btnAddUser',
    'tab-du': 'btnAddUser',
};
function syncAddBtn(activeTabId) {
    ['btnAddSalesPerson','btnAddTech','btnAddUser'].forEach(id => {
        document.getElementById(id).style.removeProperty('display');
        document.getElementById(id).style.display = 'none';
    });
    const target = tabBtnMap[activeTabId];
    if (target) document.getElementById(target).style.display = '';
}
document.querySelectorAll('#usersTab .nav-link').forEach(btn => {
    btn.addEventListener('shown.bs.tab', () => syncAddBtn(btn.id));
});
syncAddBtn('tab-sp'); // default

// ── Role radio toggle (Add modal) ─────────────────────────────────────────────
document.querySelectorAll('.role-radio').forEach(r => {
    r.addEventListener('change', () => {
        const isDist = document.getElementById('role_distributor').checked;
        const wrap   = document.getElementById('add_company_wrap');
        const input  = document.getElementById('add_company');
        wrap.style.display = isDist ? '' : 'none';
        input.required     = isDist;
    });
});

// ── Role radio toggle (Edit modal) ───────────────────────────────────────────
document.querySelectorAll('.edit-role-radio').forEach(r => {
    r.addEventListener('change', () => {
        const isDist = document.getElementById('edit_role_distributor').checked;
        document.getElementById('edit_company_wrap').style.display = isDist ? '' : 'none';
    });
});

// ── Edit user button ──────────────────────────────────────────────────────────
document.querySelectorAll('.edit-user-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('edit_id').value      = this.dataset.id;
        document.getElementById('edit_name').value    = this.dataset.name;
        document.getElementById('edit_email').value   = this.dataset.email;
        document.getElementById('edit_company').value = this.dataset.company || '';
        const role = this.dataset.role || 'sales';
        document.getElementById('edit_role_sales').checked       = role === 'sales';
        document.getElementById('edit_role_distributor').checked = role === 'distributor';
        document.getElementById('edit_company_wrap').style.display = role === 'distributor' ? '' : 'none';
    });
});

// ── Delete user button ────────────────────────────────────────────────────────
document.querySelectorAll('.delete-user-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        if (confirm('Delete user "' + this.dataset.name + '"? This cannot be undone.')) {
            document.getElementById('delete_user_id').value = this.dataset.id;
            document.getElementById('deleteUserForm').submit();
        }
    });
});

// ── Sales Person buttons ──────────────────────────────────────────────────────
document.querySelectorAll('.person-edit-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('person_edit_id').value    = this.dataset.id;
        document.getElementById('person_edit_name').value  = this.dataset.name;
        document.getElementById('person_edit_email').value = this.dataset.email;
        document.getElementById('person_edit_phone').value = this.dataset.phone;
    });
});
document.querySelectorAll('.person-delete-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        if (confirm('Delete ' + this.dataset.name + '?')) {
            document.getElementById('person_delete_id').value = this.dataset.id;
            document.getElementById('personDeleteForm').submit();
        }
    });
});

// ── Technical Person buttons ──────────────────────────────────────────────────
document.querySelectorAll('.tech-edit-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('tech_edit_id').value    = this.dataset.id;
        document.getElementById('tech_edit_name').value  = this.dataset.name;
        document.getElementById('tech_edit_email').value = this.dataset.email;
        document.getElementById('tech_edit_phone').value = this.dataset.phone;
    });
});
document.querySelectorAll('.tech-delete-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        if (confirm('Delete ' + this.dataset.name + '?')) {
            document.getElementById('tech_delete_id').value = this.dataset.id;
            document.getElementById('techDeleteForm').submit();
        }
    });
});

// ── Live search ───────────────────────────────────────────────────────────────
(function () {
    const input = document.getElementById('usersSearch');
    if (!input) return;
    const norm = v => (v || '').toString().toLowerCase();
    input.addEventListener('input', function () {
        const q = norm(this.value).trim();
        document.querySelectorAll('.users-item').forEach(el => {
            const hay = [el.dataset.name, el.dataset.email, el.dataset.phone].map(norm).join(' ');
            el.style.display = (!q || hay.includes(q)) ? '' : 'none';
        });
    });
})();
</script>
</body>
</html>

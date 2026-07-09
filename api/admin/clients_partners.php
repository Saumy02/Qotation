<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Setting.php';
require_login();
require_admin();

$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

// All Clients & Partners for admin
$hasCrmClientColumns = false;
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM customers LIKE 'lead_source'");
    $hasCrmClientColumns = (bool) $colStmt->fetch();
} catch (Exception $e) { $hasCrmClientColumns = false; }

$allCustomers = [];
$allPartners = [];
if ($hasCrmClientColumns) {
    $allCustomers = $pdo->query("SELECT * FROM customers ORDER BY name ASC LIMIT 300")->fetchAll();
    $allPartners = $pdo->query("SELECT * FROM partners ORDER BY name ASC LIMIT 300")->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clients & Partners | <?php echo APP_NAME; ?></title>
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
            <a class="nav-link" href="crm_analytics.php"><i class="bi bi-graph-up"></i> Analytics</a>
            <a class="nav-link" href="products.php"><i class="bi bi-box-seam"></i> Products</a>
            <a class="nav-link" href="quotations.php"><i class="bi bi-file-earmark-text"></i> Sales</a>
            <a class="nav-link" href="users.php"><i class="bi bi-people-fill"></i> Users</a>
            <a class="nav-link active" href="clients_partners.php"><i class="bi bi-building"></i> Clients &amp; Partners</a>
            <a class="nav-link" href="distributor_tracker.php"><i class="bi bi-clipboard-data"></i> Distributor Tracker</a>
            <a class="nav-link" href="settings.php"><i class="bi bi-gear"></i> Settings</a>
            <div class="nav-divider"></div>
            <a class="nav-link nav-logout" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>

    <div class="main-content">
        <div class="header-section mb-4 d-flex justify-content-between align-items-center">
            <div>
                <h2 class="fw-bold mb-1">Clients &amp; Partners Management</h2>
                <div class="text-muted">Manage all customer and partner CRM data</div>
            </div>
            <?php if ($hasCrmClientColumns): ?>
            <div class="d-flex gap-2">
                <div class="stat-badge bg-white shadow-sm border p-2 px-3 rounded-pill d-flex align-items-center gap-2">
                    <span class="bg-info rounded-circle d-inline-block" style="width:10px;height:10px;"></span>
                    <span class="fw-bold"><?php echo count($allCustomers); ?></span>
                    <span class="text-muted small">Customers</span>
                </div>
                <div class="stat-badge bg-white shadow-sm border p-2 px-3 rounded-pill d-flex align-items-center gap-2">
                    <span class="bg-success rounded-circle d-inline-block" style="width:10px;height:10px;"></span>
                    <span class="fw-bold"><?php echo count($allPartners); ?></span>
                    <span class="text-muted small">Partners</span>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <?php if (!$hasCrmClientColumns): ?>
            <div class="alert alert-warning shadow-sm border-0 rounded-4">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                CRM client columns (lead_source, etc.) are missing from your database.
                Please ensure you have run the latest migrations.
            </div>
        <?php else: ?>
        <div class="card shadow-sm border-0 rounded-4 mb-4">
            <div class="card-body p-4">
                <ul class="nav nav-pills mb-4" id="adminCrmClientTabs">
                    <li class="nav-item">
                        <button class="nav-link active me-2" data-bs-toggle="tab" data-bs-target="#admin-tab-customers">
                            <i class="bi bi-person-fill me-2"></i> Customers
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#admin-tab-partners">
                            <i class="bi bi-building me-2"></i> Partners
                        </button>
                    </li>
                </ul>
                
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="admin-tab-customers">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0">Customer Directory</h5>
                            <div class="search-box" style="width: 300px;">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                                    <input type="text" class="form-control border-start-0" id="adminCustomerSearch" placeholder="Search customers...">
                                </div>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover table-sm align-middle" id="adminCustomerTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Name</th>
                                        <th>Company</th>
                                        <th>Contact Info</th>
                                        <th>Lead Details</th>
                                        <th>Status</th>
                                        <th>Engagement</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($allCustomers)): ?>
                                        <tr><td colspan="7" class="text-center text-muted py-5">No customers found.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($allCustomers as $c): ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-bold"><?php echo htmlspecialchars($c['name']); ?></div>
                                                    <div class="text-muted smallest"><?php echo htmlspecialchars($c['email'] ?? ''); ?></div>
                                                </td>
                                                <td class="fw-semibold text-primary"><?php echo htmlspecialchars($c['company_name'] ?? '-'); ?></td>
                                                <td>
                                                    <div class="small"><i class="bi bi-telephone text-muted me-1"></i> <?php echo htmlspecialchars($c['phone'] ?? ''); ?></div>
                                                    <?php if(!empty($c['alt_phone'])): ?>
                                                        <div class="smallest text-muted"><i class="bi bi-phone me-1"></i> <?php echo htmlspecialchars($c['alt_phone']); ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="small">Source: <span class="fw-medium"><?php echo htmlspecialchars($c['lead_source'] ?? '-'); ?></span></div>
                                                    <div class="small">Phase: <span class="text-info"><?php echo htmlspecialchars($c['product_phase'] ?? '-'); ?></span></div>
                                                </td>
                                                <td>
                                                    <?php $st = $c['status'] ?? ''; if ($st): ?>
                                                        <span class="badge <?php echo $st === 'approved' ? 'bg-success' : ($st === 'rejected' ? 'bg-danger' : ($st === 'followup required' ? 'bg-warning text-dark' : 'bg-secondary')); ?>">
                                                            <?php echo ucfirst($st); ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-light text-dark border">New</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="small">Follow-up: <span class="fw-medium"><?php echo !empty($c['follow_up_date']) ? date('d M Y', strtotime($c['follow_up_date'])) : '-'; ?></span></div>
                                                    <div class="smallest text-muted">Next: <?php echo htmlspecialchars($c['next_action'] ?? '-'); ?></div>
                                                </td>
                                                <td class="text-end">
                                                    <button class="btn btn-sm btn-outline-danger" onclick="deleteCustomer(<?php echo $c['id']; ?>, '<?php echo addslashes($c['name']); ?>')">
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
                    
                    <div class="tab-pane fade" id="admin-tab-partners">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0">Partner Directory</h5>
                            <div class="search-box" style="width: 300px;">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                                    <input type="text" class="form-control border-start-0" id="adminPartnerSearch" placeholder="Search partners...">
                                </div>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover table-sm align-middle" id="adminPartnerTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Name</th>
                                        <th>Company</th>
                                        <th>Contact Info</th>
                                        <th>Lead Details</th>
                                        <th>Status</th>
                                        <th>Engagement</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($allPartners)): ?>
                                        <tr><td colspan="7" class="text-center text-muted py-5">No partners found.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($allPartners as $p): ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-bold"><?php echo htmlspecialchars($p['name']); ?></div>
                                                    <div class="text-muted smallest"><?php echo htmlspecialchars($p['email'] ?? ''); ?></div>
                                                </td>
                                                <td class="fw-semibold text-success"><?php echo htmlspecialchars($p['company_name'] ?? '-'); ?></td>
                                                <td>
                                                    <div class="small"><i class="bi bi-telephone text-muted me-1"></i> <?php echo htmlspecialchars($p['phone'] ?? ''); ?></div>
                                                    <?php if(!empty($p['alt_phone'])): ?>
                                                        <div class="smallest text-muted"><i class="bi bi-phone me-1"></i> <?php echo htmlspecialchars($p['alt_phone']); ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="small">Source: <span class="fw-medium"><?php echo htmlspecialchars($p['lead_source'] ?? '-'); ?></span></div>
                                                    <div class="small">Phase: <span class="text-info"><?php echo htmlspecialchars($p['product_phase'] ?? '-'); ?></span></div>
                                                </td>
                                                <td>
                                                    <?php $st = $p['status'] ?? ''; if ($st): ?>
                                                        <span class="badge <?php echo $st === 'approved' ? 'bg-success' : ($st === 'rejected' ? 'bg-danger' : ($st === 'followup required' ? 'bg-warning text-dark' : 'bg-secondary')); ?>">
                                                            <?php echo ucfirst($st); ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-light text-dark border">New</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="small">Follow-up: <span class="fw-medium"><?php echo !empty($p['follow_up_date']) ? date('d M Y', strtotime($p['follow_up_date'])) : '-'; ?></span></div>
                                                    <div class="smallest text-muted">Next: <?php echo htmlspecialchars($p['next_action'] ?? '-'); ?></div>
                                                </td>
                                                <td class="text-end">
                                                    <button class="btn btn-sm btn-outline-danger" onclick="deletePartner(<?php echo $p['id']; ?>, '<?php echo addslashes($p['name']); ?>')">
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
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
    <script>
        (function() {
            function setupTableSearch(inputId, tableId) {
                const input = document.getElementById(inputId);
                const table = document.getElementById(tableId);
                if (!input || !table) return;
                input.addEventListener('keyup', function() {
                    const q = this.value.toLowerCase();
                    table.querySelectorAll('tbody tr').forEach(row => {
                        row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
                    });
                });
            }
            setupTableSearch('adminCustomerSearch', 'adminCustomerTable');
            setupTableSearch('adminPartnerSearch', 'adminPartnerTable');
        })();

        function deleteCustomer(id, name) {
            if (confirm('Are you sure you want to permanently delete customer "' + name + '"?')) {
                window.location.href = 'delete_customer.php?id=' + id;
            }
        }

        function deletePartner(id, name) {
            if (confirm('Are you sure you want to permanently delete partner "' + name + '"?')) {
                window.location.href = 'delete_partner.php?id=' + id;
            }
        }
    </script>
</body>
</html>

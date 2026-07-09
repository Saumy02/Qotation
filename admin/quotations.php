<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Quotation.php';
require_once '../models/SalesPerson.php';
require_once '../models/Setting.php';
require_login();
require_admin();

$quotationModel = new Quotation($pdo);
$salesPersonModel = new SalesPerson($pdo);
$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

$filters = [
    'customer_name' => $_GET['customer_name'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'sales_person_id' => $_GET['sales_person_id'] ?? '',
    'status' => $_GET['status'] ?? ''
];

try {
    $quotations = $quotationModel->getAll($filters);
    $salesPersons = $salesPersonModel->getAll();
} catch (Exception $e) {
    // Fallback to basic query if there's an error
    error_log("Error in quotations: " . $e->getMessage());
    $quotations = [];
    $salesPersons = [];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Quotations |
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
            <a class="nav-link active" href="quotations.php"><i class="bi bi-file-earmark-text"></i> Sales</a>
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
            <h2 class="fw-bold">Quotation Management</h2>
            <div class="btn-group">
                <button class="btn btn-outline-success btn-sm" onclick="exportToExcel()">
                    <i class="bi bi-file-earmark-excel me-1"></i> Export to Excel
                </button>
            </div>
        </header>

        <!-- Filters -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label small">From Date</label>
                        <input type="date" name="date_from" class="form-control"
                            value="<?php echo $filters['date_from']; ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">To Date</label>
                        <input type="date" name="date_to" class="form-control"
                            value="<?php echo $filters['date_to']; ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Sales Person</label>
                        <select name="sales_person_id" class="form-select">
                            <option value="">All Persons</option>
                            <?php foreach ($salesPersons as $sp): ?>
                                <option value="<?php echo $sp['id']; ?>" <?php echo ($filters['sales_person_id'] == $sp['id']) ? 'selected' : ''; ?>>
                                    <?php echo $sp['name']; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Status</label>
                        <select name="status" class="form-select">
                            <option value="">All Statuses</option>
                            <option value="New" <?php echo ($filters['status'] === 'New') ? 'selected' : ''; ?>>New</option>
                            <option value="Follow-up" <?php echo ($filters['status'] === 'Follow-up') ? 'selected' : ''; ?>>Follow-up</option>
                            <option value="Demo" <?php echo ($filters['status'] === 'Demo') ? 'selected' : ''; ?>>Demo</option>
                            <option value="Won" <?php echo ($filters['status'] === 'Won') ? 'selected' : ''; ?>>Won</option>
                            <option value="Lost" <?php echo ($filters['status'] === 'Lost') ? 'selected' : ''; ?>>Lost</option>
                            <option value="On Hold" <?php echo ($filters['status'] === 'On Hold') ? 'selected' : ''; ?>>On Hold</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end gap-2">
                        <button type="submit" class="btn btn-primary w-100">Filter</button>
                        <a href="quotations.php" class="btn btn-outline-secondary w-100">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle" id="quotationTable">
                        <thead class="table-light">
                            <tr>
                                <th>No.</th>
                                <th>Customer</th>
                                <th>Products</th>
                                <th>Sales Rep</th>
                                <th>Generated By</th>
                                <th>Remark</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Amount</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($quotations)): ?>
                                <tr>
                                    <td colspan="10" class="text-center py-4">
                                        <div class="text-muted">
                                            <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                                            No quotations found
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($quotations as $q): ?>
                                    <tr>
                                        <td class="fw-bold">
                                            <?php echo $q['quotation_no']; ?>
                                        </td>
                                        <td>
                                            <?php echo $q['customer_name']; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-info text-dark" title="<?php echo htmlspecialchars($q['product_names'] ?? 'No products'); ?>">
                                                <?php 
                                                $productNames = $q['product_names'] ?? 'No products';
                                                echo strlen($productNames) > 30 ? substr($productNames, 0, 30) . '...' : $productNames; 
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (!empty($q['sales_person_id'])): ?>
                                                <a href="sales_person_profile.php?sp_id=<?php echo intval($q['sales_person_id']); ?>" class="text-decoration-none">
                                                    <?php echo $q['sales_person_name']; ?>
                                                </a>
                                            <?php else: ?>
                                                <?php echo $q['sales_person_name']; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo $q['created_by']; ?>
                                        </td>
                                        <td>
                                            <?php
                                            $remark = $q['remark'] ?? '';
                                            $remark = is_string($remark) ? trim($remark) : '';
                                            echo htmlspecialchars(strlen($remark) > 40 ? substr($remark, 0, 40) . '...' : $remark);
                                            ?>
                                        </td>
                                        <td>
                                            <?php 
                                            $status = $q['status'] ?? 'New';
                                            $badgeClass = [
                                                'New' => 'bg-secondary',
                                                'Follow-up' => 'bg-info text-dark',
                                                'Demo' => 'bg-purple text-white',
                                                'Won' => 'bg-success',
                                                'Lost' => 'bg-danger',
                                                'On Hold' => 'bg-warning text-dark'
                                            ];
                                            $class = $badgeClass[$status] ?? 'bg-secondary';
                                            ?>
                                            <span class="badge <?php echo $class; ?>"><?php echo htmlspecialchars($status); ?></span>
                                        </td>
                                        <td>
                                            <?php echo date('d-m-Y', strtotime($q['created_at'])); ?>
                                        </td>
                                        <td class="fw-bold text-primary">₹
                                            <?php echo number_format($q['grand_total'], 2); ?>
                                        </td>
                                        <td class="text-nowrap">
                                            <button class="btn btn-sm btn-outline-info" onclick="viewQuotation(<?php echo $q['id']; ?>)" title="View"><i class="bi bi-eye"></i></button>
                                            <a href="../sales/edit_quotation.php?id=<?php echo $q['id']; ?>" class="btn btn-sm btn-outline-success" title="Edit"><i class="bi bi-pencil-square"></i></a>
                                            <a href="../sales/view_pdf.php?id=<?php echo $q['id']; ?>" target="_blank" class="btn btn-sm btn-outline-primary" title="View PDF"><i class="bi bi-file-pdf"></i></a>
                                            <a href="../sales/download_pdf.php?id=<?php echo $q['id']; ?>" class="btn btn-sm btn-primary" title="Download PDF"><i class="bi bi-download"></i></a>
                                            <a href="../sales/create_quotation.php?revise_id=<?php echo $q['id']; ?>" class="btn btn-sm btn-outline-warning" title="Revise"><i class="bi bi-arrow-clockwise"></i></a>
                                            <button class="btn btn-sm btn-outline-danger" onclick="deleteQuotation(<?php echo $q['id']; ?>, '<?php echo $q['quotation_no']; ?>')" title="Delete"><i class="bi bi-trash"></i></button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Quotation View Modal -->
        <div class="modal fade" id="quotationModal" tabindex="-1" aria-labelledby="quotationModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="quotationModalLabel">Quotation Details</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="quotationModalBody">
                        <!-- Quotation content will be loaded here -->
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-primary" onclick="printQuotation()">
                            <i class="bi bi-printer me-2"></i>Print
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function deleteQuotation(id, num) {
            if (confirm('Are you sure you want to delete quotation ' + num + '?')) {
                window.location.href = 'delete_quotation.php?id=' + id;
            }
        }

        function viewQuotation(id) {
            fetch('get_quotation_details.php?id=' + id)
                .then(response => response.text())
                .then(data => {
                    document.getElementById('quotationModalBody').innerHTML = data;
                    var modal = new bootstrap.Modal(document.getElementById('quotationModal'));
                    modal.show();
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error loading quotation details');
                });
        }

        function printQuotation() {
            const modalBody = document.getElementById('quotationModalBody');
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Quotation Print</title>
                    <style>
                        body { font-family: Arial, sans-serif; margin: 20px; }
                        .header-section { border-bottom: 3px solid #2c3e50; padding-bottom: 20px; margin-bottom: 30px; }
                        .company-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
                        .company-info h1 { color: #2c3e50; font-size: 28px; font-weight: bold; margin: 0; }
                        .company-info .address { font-size: 12px; color: #666; margin: 5px 0; line-height: 1.4; }
                        .quotation-info h2 { color: #e74c3c; font-size: 24px; font-weight: bold; margin: 0; text-transform: uppercase; }
                        .quotation-meta { margin-top: 10px; font-size: 14px; }
                        .customer-section { margin-bottom: 30px; display: flex; justify-content: space-between; }
                        .customer-info, .sales-info { width: 48%; }
                        .section-title { font-weight: bold; color: #2c3e50; border-bottom: 1px solid #ddd; padding-bottom: 5px; margin-bottom: 10px; font-size: 14px; }
                        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
                        .items-table th { background: #2c3e50; color: white; padding: 12px 8px; text-align: left; font-size: 12px; font-weight: bold; border: 1px solid #2c3e50; }
                        .items-table td { padding: 10px 8px; border: 1px solid #ddd; font-size: 12px; vertical-align: top; }
                        .items-table .text-right { text-align: right; }
                        .items-table .text-center { text-align: center; }
                        .product-code { font-weight: bold; color: #2c3e50; }
                        .product-description { color: #666; font-size: 11px; line-height: 1.3; }
                        .totals-table { width: 50%; margin-left: auto; border-collapse: collapse; }
                        .totals-table td { padding: 8px; border: 1px solid #ddd; font-size: 12px; }
                        .totals-table .total-label { font-weight: bold; text-align: right; }
                        .totals-table .grand-total { background: #2c3e50; color: white; font-weight: bold; font-size: 14px; }
                        .gst-row { display: none !important; }
                        .terms-section h4 { color: #2c3e50; font-size: 14px; font-weight: bold; margin-bottom: 10px; }
                        .terms-section ol { font-size: 11px; color: #666; padding-left: 20px; margin: 0; }
                        .terms-section li { margin-bottom: 5px; line-height: 1.3; }
                        .bank-details { margin-top: 20px; font-size: 11px; color: #666; }
                        .signature-section { margin-top: 40px; text-align: center; }
                        .signature-line { border-top: 1px solid #333; width: 200px; margin: 0 auto; }
                        .signature-text { font-size: 12px; color: #666; margin-top: 5px; }
                    </style>
                </head>
                <body>
                    ${modalBody.innerHTML}
                </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
        }

        function exportToExcel() {
            // Simple HTML Table to Excel export
            let table = document.getElementById("quotationTable");
            let html = table.outerHTML;
            let url = 'data:application/vnd.ms-excel,' + encodeURIComponent(html);
            let link = document.createElement("a");
            link.download = "quotations_list.xls";
            link.href = url;
            link.click();
        }
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
</body>

</html>
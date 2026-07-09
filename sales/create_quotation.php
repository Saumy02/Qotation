<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Product.php';
require_once '../models/SalesPerson.php';
require_once '../models/Setting.php';
require_once '../models/UserSetting.php';
require_once '../models/Quotation.php';
require_once '../models/Customer.php';
require_once '../models/Partner.php';
require_once '../models/TechnicalPerson.php';
require_login();

$productModel = new Product($pdo);
$salesPersonModel = new SalesPerson($pdo);
$settingModel = new Setting($pdo);
$userSettingModel = new UserSetting($pdo);
$quotationModel = new Quotation($pdo);
$customerModel = new Customer($pdo);
$partnerModel = new Partner($pdo);
$technicalPersonModel = new TechnicalPerson($pdo);

$products = $productModel->getAll();
$salesPersons = $salesPersonModel->getAll();
$settings = $settingModel->getSettings();
$userSettings = $userSettingModel->getByUserId($_SESSION['user_id']);
$suggestedQuotationNo = $quotationModel->generateQuotationNumber();

// Merge user-specific overrides on top of global defaults
if (!empty($userSettings['default_validity_days'])) {
    $settings['validity_days'] = $userSettings['default_validity_days'];
}
if (!empty($userSettings['default_tax_percent'])) {
    $settings['tax_percent'] = $userSettings['default_tax_percent'];
}
$partnerSuggestions = $partnerModel->getSuggestionsByUserId($_SESSION['user_id']);
$customerSuggestions = $customerModel->getSuggestionsByUserId($_SESSION['user_id']);
$technicalPersons = $technicalPersonModel->getAll();

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token($_POST['csrf_token']);

    // Prepare Data
    $data = [
        'quotation_no' => clean($_POST['quotation_no']),
        'customer_name' => clean($_POST['customer_name']),
        'customer_address' => $_POST['customer_address'],
        'customer_company_name' => isset($_POST['customer_company_name']) ? clean($_POST['customer_company_name']) : null,
        'customer_phone' => isset($_POST['customer_phone']) ? clean($_POST['customer_phone']) : null,
        'customer_email' => isset($_POST['customer_email']) ? clean($_POST['customer_email']) : null,
        'customer_gstin' => isset($_POST['customer_gstin']) ? clean($_POST['customer_gstin']) : null,
        'partner_name' => isset($_POST['partner_name']) ? clean($_POST['partner_name']) : null,
        'partner_company_name' => isset($_POST['partner_company_name']) ? clean($_POST['partner_company_name']) : null,
        'partner_address' => isset($_POST['partner_address']) ? $_POST['partner_address'] : null,
        'partner_phone' => isset($_POST['partner_phone']) ? clean($_POST['partner_phone']) : null,
        'partner_email' => isset($_POST['partner_email']) ? clean($_POST['partner_email']) : null,
        'partner_gstin' => isset($_POST['partner_gstin']) ? clean($_POST['partner_gstin']) : null,
        'remark' => isset($_POST['remark']) ? $_POST['remark'] : null,
        'status' => clean($_POST['status'] ?? 'New'),
        'sales_person_id' => !empty($_POST['sales_person_id']) ? intval($_POST['sales_person_id']) : null,
        'user_id' => $_SESSION['user_id'],
        'subtotal' => floatval($_POST['subtotal_val']),
        'gst_percent' => floatval($_POST['gst_percent_val']),
        'gst_amount' => floatval($_POST['gst_amount_val']),
        'grand_total' => floatval($_POST['grand_total_val']),
        'validity_days' => intval($_POST['validity_days']),
        'payment_terms' => $_POST['payment_terms'],
        'delivery_timeline' => clean($_POST['delivery_timeline']),
        'notes' => $_POST['notes'],
        'tax_note' => clean($_POST['tax_note']),

        // Buy Back (auto-calculated from grand_total + percent on the client,
        // and re-validated on the server to prevent mismatch/tampering).
        'buy_back_enabled' => intval($_POST['buy_back_enabled'] ?? 0),
        'buy_back_percent' => floatval($_POST['buy_back_percent'] ?? 0),
        'buy_back_cost' => floatval($_POST['buy_back_cost'] ?? 0),
    ];

    // buy_back_cost is the sum of buy back item prices, calculated by JS and passed via hidden field
    $data['buy_back_enabled'] = intval($_POST['buy_back_enabled'] ?? 0);
    $data['buy_back_percent'] = 0;
    $data['buy_back_cost'] = floatval($_POST['buy_back_cost'] ?? 0);

    // Prepare Items (including buy back items)
    $items = [];
    $productIds = $_POST['product_id'];
    $qtys = $_POST['qty'];
    $prices = $_POST['unit_price'];
    $isCustoms = isset($_POST['is_custom']) ? $_POST['is_custom'] : [];
    $customCodes = isset($_POST['custom_code']) ? $_POST['custom_code'] : [];
    $customHsns = isset($_POST['custom_hsn']) ? $_POST['custom_hsn'] : [];
    $customDescs = isset($_POST['custom_desc']) ? $_POST['custom_desc'] : [];

    for ($i = 0; $i < count($productIds); $i++) {
        if (empty($productIds[$i])) {
            continue;
        }

        $productIdRaw = $productIds[$i];
        $isCustom = !empty($isCustoms[$i]) && intval($isCustoms[$i]) === 1;

        // Handle Buy Back items (product_id starts with 'buyback')
        if (strpos($productIdRaw, 'buyback') === 0 || $productIdRaw === 'buyback') {
            $qtyVal = intval($qtys[$i]);
            $unitPriceVal = floatval($prices[$i]);
            
            // Ensure buy back price is negative (subtracts from total)
            if ($unitPriceVal > 0) {
                $unitPriceVal = -$unitPriceVal;
            }
            
            // Extract actual product ID if format is buyback_XXX
            $actualProductId = $productIdRaw;
            if (strpos($productIdRaw, 'buyback_') === 0) {
                $parts = explode('_', $productIdRaw);
                if (count($parts) >= 2 && is_numeric($parts[1])) {
                    $actualProductId = intval($parts[1]);
                    // Get product details
                    $productDetails = $pdo->query("SELECT id, code, hsn, description FROM products WHERE id = " . intval($parts[1]))->fetch();
                    if ($productDetails) {
                        $pid = intval($productDetails['id']);
                        $code = $productDetails['code'];
                        $hsn = $productDetails['hsn'];
                        $desc = $productDetails['description'];
                    } else {
                        // Fallback to custom buy back
                        $code = isset($customCodes[$i]) ? clean($customCodes[$i]) : 'BUYBACK';
                        $hsn = isset($customHsns[$i]) ? clean($customHsns[$i]) : '';
                        $desc = isset($customDescs[$i]) ? $customDescs[$i] : 'Buy Back Product';
                        
                        // Look for existing buy back product or create one
                        $existing = $pdo->query("SELECT id FROM products WHERE code = 'BUYBACK' LIMIT 1")->fetch();
                        if ($existing) {
                            $pid = intval($existing['id']);
                        } else {
                            $productModel->create([
                                'code' => 'BUYBACK',
                                'hsn' => $hsn,
                                'description' => $desc,
                                'price' => abs($unitPriceVal),
                                'warranty' => null,
                                'suggested_users' => '',
                                'default_notes' => 'Buy Back Item'
                            ]);
                            $pid = intval($pdo->lastInsertId());
                        }
                    }
                } else {
                    $code = isset($customCodes[$i]) ? clean($customCodes[$i]) : 'BUYBACK';
                    $desc = isset($customDescs[$i]) ? $customDescs[$i] : 'Buy Back Product';
                    
                    $existing = $pdo->query("SELECT id FROM products WHERE code = 'BUYBACK' LIMIT 1")->fetch();
                    if ($existing) {
                        $pid = intval($existing['id']);
                    } else {
                        $productModel->create([
                            'code' => 'BUYBACK',
                            'hsn' => isset($customHsns[$i]) ? clean($customHsns[$i]) : '',
                            'description' => $desc,
                            'price' => abs($unitPriceVal),
                            'warranty' => null,
                            'suggested_users' => '',
                            'default_notes' => 'Buy Back Item'
                        ]);
                        $pid = intval($pdo->lastInsertId());
                    }
                }
            } else {
                // For 'buyback' - treat as custom buy back
                $code = isset($customCodes[$i]) ? clean($customCodes[$i]) : 'BUYBACK';
                $desc = isset($customDescs[$i]) ? $customDescs[$i] : 'Buy Back Product';
                
                // Look for existing buy back product or create one
                $existing = $pdo->query("SELECT id FROM products WHERE code = 'BUYBACK' LIMIT 1")->fetch();
                if ($existing) {
                    $pid = intval($existing['id']);
                } else {
                    $productModel->create([
                        'code' => 'BUYBACK',
                        'hsn' => isset($customHsns[$i]) ? clean($customHsns[$i]) : '',
                        'description' => $desc,
                        'price' => abs($unitPriceVal),
                        'warranty' => null,
                        'suggested_users' => '',
                        'default_notes' => 'Buy Back Item'
                    ]);
                    $pid = intval($pdo->lastInsertId());
                }
            }

            $items[] = [
                'product_id' => $pid,
                'qty' => $qtyVal,
                'unit_price' => $unitPriceVal, // Negative price
                'total' => $qtyVal * $unitPriceVal // Will be negative
            ];
            continue;
        }

        // If custom/Other item, create a new product first and then use its id.
        if ($productIdRaw === 'other' || $isCustom) {
            $code = isset($customCodes[$i]) ? clean($customCodes[$i]) : '';
            $hsn = isset($customHsns[$i]) ? clean($customHsns[$i]) : '';
            $desc = isset($customDescs[$i]) ? $customDescs[$i] : '';

            $qtyVal = intval($qtys[$i]);
            $unitPriceVal = floatval($prices[$i]);

            if ($code === '') {
                // Ensure unique code when user customizes an existing product without providing one.
                $code = 'CUSTOM-' . date('YmdHis') . '-' . substr(strval(mt_rand()), 0, 4);
            }

            if ($hsn === '' || trim($desc) === '' || $unitPriceVal <= 0) {
                $message = '<div class="alert alert-warning">Please fill Product Code, HSN, Description and Unit Price for custom item.</div>';
                $items = [];
                break;
            }
            // Create new product if it doesn't exist by code, or just use it
            $existing = $pdo->query("SELECT id FROM products WHERE code = " . $pdo->quote($code))->fetch();
            if ($existing) {
                $pid = intval($existing['id']);
            } else {
                $productModel->create([
                    'code' => $code,
                    'hsn' => $hsn,
                    'description' => $desc,
                    'price' => $unitPriceVal,
                    'warranty' => null,
                    'suggested_users' => '',
                    'default_notes' => ''
                ]);
                $pid = intval($pdo->lastInsertId());
            }

            if (!$pid) {
                $message = '<div class="alert alert-danger">Failed to resolve custom product.</div>';
                $items = [];
                break;
            }

            $items[] = [
                'product_id' => $pid,
                'qty' => $qtyVal,
                'unit_price' => $unitPriceVal,
                'total' => $qtyVal * $unitPriceVal,
                'code' => $code,
                'description' => $desc,
                'hsn' => $hsn,
                'warranty' => null
            ];

            continue;
        }

        // For existing products, check if custom description/code/hsn provided
        $pid = intval($productIdRaw);
        $productDetails = $productModel->getById($pid);
        
        $customCode = isset($customCodes[$i]) ? clean($customCodes[$i]) : '';
        $customHsn = isset($customHsns[$i]) ? clean($customHsns[$i]) : '';
        $customDesc = isset($customDescs[$i]) ? $customDescs[$i] : '';
        
        // Use custom values if provided, otherwise use product defaults
        $itemCode = !empty($customCode) ? $customCode : ($productDetails['code'] ?? '');
        $itemHsn = !empty($customHsn) ? $customHsn : ($productDetails['hsn'] ?? '');
        $itemDesc = !empty($customDesc) ? $customDesc : ($productDetails['description'] ?? '');
        $itemWarranty = $productDetails['warranty'] ?? null;
        
        $items[] = [
            'product_id' => $pid,
            'qty' => intval($qtys[$i]),
            'unit_price' => floatval($prices[$i]),
            'total' => floatval($qtys[$i]) * floatval($prices[$i]),
            'code' => $itemCode,
            'description' => $itemDesc,
            'hsn' => $itemHsn,
            'warranty' => $itemWarranty
        ];
    }

    if (!empty($items)) {
        // Check for duplicate quotation number
        if ($quotationModel->quotationNoExists($data['quotation_no'])) {
            $message = '<div class="alert alert-danger">Quotation number "' . htmlspecialchars($data['quotation_no']) . '" already exists. Please use a different number.</div>';
        } else {
            $quotationId = $quotationModel->create($data, $items);
            if ($quotationId) {
            // Auto-save customer to management if name exists
            if (!empty($data['customer_name'])) {
                $customerModel->findOrCreate([
                    'name' => $data['customer_name'],
                    'company_name' => clean($_POST['customer_company_name'] ?? ''),
                    'address' => $data['customer_address'] ?? null,
                    'phone' => $data['customer_phone'] ?? null,
                    'alt_phone' => clean($_POST['customer_alt_phone'] ?? ''),
                    'email' => $data['customer_email'] ?? null,
                    'gstin' => $data['customer_gstin'] ?? null,
                    'lead_source' => clean($_POST['customer_lead_source'] ?? ''),
                    'product_phase' => clean($_POST['customer_product_phase'] ?? '')
                ], $_SESSION['user_id']);
            }
            // Auto-save partner to management if name exists
            if (!empty($data['partner_name'])) {
                $partnerModel->findOrCreate([
                    'name' => $data['partner_name'],
                    'company_name' => clean($_POST['partner_company_name'] ?? ''),
                    'address' => $data['partner_address'] ?? null,
                    'phone' => $data['partner_phone'] ?? null,
                    'alt_phone' => clean($_POST['partner_alt_phone'] ?? ''),
                    'email' => $data['partner_email'] ?? null,
                    'gstin' => $data['partner_gstin'] ?? null,
                    'lead_source' => clean($_POST['partner_lead_source'] ?? ''),
                    'product_phase' => clean($_POST['partner_product_phase'] ?? '')
                ], $_SESSION['user_id']);
            }
            header('Location: ' . BASE_URL . 'sales/view_quotation.php?id=' . $quotationId);
            exit;
        } else {
            $message = '<div class="alert alert-danger">Failed to save quotation.</div>';
        }
        }
    } else {
        if ($message === '') {
            $message = '<div class="alert alert-warning">Please add at least one product.</div>';
        }
    }
}

$csrf_token = generate_csrf_token();
$old = ($_SERVER['REQUEST_METHOD'] === 'POST') ? $_POST : [];

$reviseId = isset($_GET['revise_id']) ? intval($_GET['revise_id']) : 0;
if ($reviseId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $revisedQuotation = $quotationModel->getDetails($reviseId);
    if ($revisedQuotation) {
        $suggestedQuotationNo = $quotationModel->generateRevisionNumber($revisedQuotation['quotation_no']);
        
        $old = [
            'customer_name' => $revisedQuotation['customer_name'],
            'customer_address' => $revisedQuotation['customer_address'],
            'customer_phone' => $revisedQuotation['customer_phone'] ?? '',
            'customer_email' => $revisedQuotation['customer_email'] ?? '',
            'customer_gstin' => $revisedQuotation['customer_gstin'] ?? '',
            'partner_name' => $revisedQuotation['partner_name'] ?? '',
            'partner_address' => $revisedQuotation['partner_address'] ?? '',
            'partner_phone' => $revisedQuotation['partner_phone'] ?? '',
            'partner_email' => $revisedQuotation['partner_email'] ?? '',
            'partner_gstin' => $revisedQuotation['partner_gstin'] ?? '',
            'sales_person_id' => $revisedQuotation['sales_person_id'],
            'validity_days' => $revisedQuotation['validity_days'],
            'payment_terms' => $revisedQuotation['payment_terms'],
            'delivery_timeline' => $revisedQuotation['delivery_timeline'],
            'status' => 'New',
            'notes' => $revisedQuotation['notes'],
            'tax_note' => $revisedQuotation['tax_note'],
            'remark' => $revisedQuotation['remark'],
            'buy_back_enabled' => intval($revisedQuotation['buy_back_enabled'] ?? 0),
            'buy_back_percent' => floatval($revisedQuotation['buy_back_percent'] ?? 10),
            'buy_back_cost' => floatval($revisedQuotation['buy_back_cost'] ?? 0),
            'product_id' => [],
            'qty' => [],
            'unit_price' => [],
            'is_custom' => [],
            'custom_code' => [],
            'custom_hsn' => [],
            'custom_desc' => []
        ];
        
        if (!empty($revisedQuotation['items'])) {
            foreach ($revisedQuotation['items'] as $item) {
                $old['product_id'][] = $item['product_id'];
                $old['qty'][] = $item['qty'];
                $old['unit_price'][] = $item['unit_price'];
                $old['is_custom'][] = 0;
                $old['custom_code'][] = '';
                $old['custom_hsn'][] = '';
                $old['custom_desc'][] = '';
            }
        }
    }
}

$rowCount = 1;
if (!empty($old) && isset($old['product_id']) && is_array($old['product_id'])) {
    $rowCount = max(1, count($old['product_id']));
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Quotation |
        <?php echo APP_NAME; ?>
    </title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css?v=2">
    <?php require_once '../helpers/user_theme.php'; ?>
    <style>
        .product-row {
            background: #fbfbfb;
            border: 1px solid #eee;
            border-radius: 8px;
            margin-bottom: 15px;
            padding: 15px;
            position: relative;
        }

        .remove-row {
            position: absolute;
            top: 10px;
            right: 10px;
            cursor: pointer;
            color: red;
        }

        /* Dark mode fixes */
        [data-theme="dark"] .product-row {
            background: rgba(30, 41, 59, 0.6) !important;
            border-color: rgba(71, 85, 105, 0.5) !important;
        }

        [data-theme="dark"] .form-label,
        [data-theme="dark"] .form-label.small,
        [data-theme="dark"] .form-label.text-muted,
        [data-theme="dark"] label.form-label {
            color: #f1f5f9 !important;
            font-weight: 500 !important;
        }

        [data-theme="dark"] .text-muted,
        [data-theme="dark"] small.text-muted,
        [data-theme="dark"] .form-label.text-muted {
            color: rgba(226, 232, 240, 0.9) !important;
        }

        [data-theme="dark"] .card-body,
        [data-theme="dark"] .card {
            background-color: rgba(15, 23, 42, 0.95) !important;
        }

        [data-theme="dark"] .small {
            color: #e2e8f0 !important;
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
            <a class="nav-link active" href="pipeline.php"><i class="bi bi-plus-circle"></i> Pipeline</a>
            <a class="nav-link" href="crm.php"><i class="bi bi-graph-up"></i> Analytics</a>
            <a class="nav-link" href="demos.php"><i class="bi bi-laptop"></i> Demos</a>
            <a class="nav-link" href="history.php"><i class="bi bi-file-earmark-text"></i> Quotation</a>
            <a class="nav-link" href="clients.php"><i class="bi bi-people"></i> Clients & Partners</a>
            <a class="nav-link" href="settings.php"><i class="bi bi-gear"></i> Settings</a>
            <div class="nav-divider"></div>
            <a class="nav-link nav-logout" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>

    <div class="main-content">
        <header class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
            <h2 class="fw-bold">New Quotation</h2>
            <a href="dashboard.php" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </header>

        <?php echo $message; ?>

        <form method="POST" id="quotationForm">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">

            <div class="row g-4">
                <!-- Partner Info -->
                <div class="col-md-8">
                    <div class="card p-4">
                        <h5 class="fw-bold mb-3">Partner Details</h5>
                        <div id="partnerFields">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Partner Name</label>
                                    <input type="text" name="partner_name" id="partner_name" class="form-control"
                                        list="partner_name_list" placeholder="Enter partner name" value="<?php echo htmlspecialchars($old['partner_name'] ?? ''); ?>">
                                    <datalist id="partner_name_list">
                                        <?php foreach ($partnerSuggestions as $ps): ?>
                                            <option value="<?php echo htmlspecialchars($ps['name']); ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Company Name</label>
                                    <input type="text" name="partner_company_name" id="partner_company_name" class="form-control" placeholder="Company Name" value="<?php echo htmlspecialchars($old['partner_company_name'] ?? ''); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Phone</label>
                                    <input type="text" name="partner_phone" id="partner_phone" class="form-control" placeholder="Phone" value="<?php echo htmlspecialchars($old['partner_phone'] ?? ''); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Alt Phone</label>
                                    <input type="text" name="partner_alt_phone" id="partner_alt_phone" class="form-control" placeholder="Alt Phone" value="<?php echo htmlspecialchars($old['partner_alt_phone'] ?? ''); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Email</label>
                                    <input type="email" name="partner_email" id="partner_email" class="form-control" placeholder="Email" value="<?php echo htmlspecialchars($old['partner_email'] ?? ''); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">GSTIN</label>
                                    <input type="text" name="partner_gstin" id="partner_gstin" class="form-control" placeholder="GSTIN" value="<?php echo htmlspecialchars($old['partner_gstin'] ?? ''); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Lead Source</label>
                                    <input type="text" name="partner_lead_source" id="partner_lead_source" class="form-control" placeholder="Lead Source" value="<?php echo htmlspecialchars($old['partner_lead_source'] ?? ''); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Product Phase</label>
                                    <input type="text" name="partner_product_phase" id="partner_product_phase" class="form-control" placeholder="Phase" value="<?php echo htmlspecialchars($old['partner_product_phase'] ?? ''); ?>">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Address</label>
                                    <textarea name="partner_address" id="partner_address" class="form-control" rows="2" placeholder="Partner address"><?php echo htmlspecialchars($old['partner_address'] ?? ''); ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card p-4 mt-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0">Customer Information</h5>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="customerToggle">
                                <label class="form-check-label" for="customerToggle">Add</label>
                            </div>
                        </div>
                        <div id="customerFields" style="display:none;">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Contact Name</label>
                                    <input type="text" name="customer_name" id="customer_name" class="form-control"
                                        placeholder="Enter contact name" value="<?php echo htmlspecialchars($old['customer_name'] ?? ''); ?>"
                                        list="customer_name_list">
                                    <datalist id="customer_name_list">
                                        <?php foreach ($customerSuggestions as $cs): ?>
                                            <option value="<?php echo htmlspecialchars($cs['name']); ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Company Name</label>
                                    <input type="text" name="customer_company_name" class="form-control" placeholder="Company Name" value="<?php echo htmlspecialchars($old['customer_company_name'] ?? ''); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Phone</label>
                                    <input type="text" name="customer_phone" class="form-control" placeholder="Phone" value="<?php echo htmlspecialchars($old['customer_phone'] ?? ''); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Alt Phone</label>
                                    <input type="text" name="customer_alt_phone" class="form-control" placeholder="Alt Phone" value="<?php echo htmlspecialchars($old['customer_alt_phone'] ?? ''); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Email</label>
                                    <input type="email" name="customer_email" class="form-control" placeholder="Email" value="<?php echo htmlspecialchars($old['customer_email'] ?? ''); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">GSTIN</label>
                                    <input type="text" name="customer_gstin" class="form-control" placeholder="GSTIN" value="<?php echo htmlspecialchars($old['customer_gstin'] ?? ''); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Lead Source</label>
                                    <input type="text" name="customer_lead_source" class="form-control" placeholder="Lead Source" value="<?php echo htmlspecialchars($old['customer_lead_source'] ?? ''); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Product Phase</label>
                                    <input type="text" name="customer_product_phase" class="form-control" placeholder="Phase" value="<?php echo htmlspecialchars($old['customer_product_phase'] ?? ''); ?>">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Address</label>
                                    <textarea name="customer_address" class="form-control" rows="2"
                                        placeholder="Full shipping/billing address"><?php echo htmlspecialchars($old['customer_address'] ?? ''); ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quotation Details -->
                <div class="col-md-4">
                    <div class="card p-4 h-100">
                        <h5 class="fw-bold mb-3">Quotation Details</h5>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label mb-0">Quotation No.</label>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="quotation_no_auto_toggle" checked>
                                    <label class="form-check-label small text-muted" for="quotation_no_auto_toggle">Auto</label>
                                </div>
                            </div>
                            <input type="text" name="quotation_no" id="quotation_no_input" class="form-control fw-bold text-primary"
                                value="<?php echo $suggestedQuotationNo; ?>" readonly>
                            <div id="quotation_no_error" class="text-danger small mt-1" style="display:none;">
                                <i class="bi bi-exclamation-triangle"></i> This quotation number already exists!
                            </div>
                            <div id="quotation_no_ok" class="text-success small mt-1" style="display:none;">
                                <i class="bi bi-check-circle"></i> Quotation number is available.
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Sales Person</label>
                            <select name="sales_person_id" class="form-select" required>
                                <option value="">Select Sales Person</option>
                                <?php foreach ($salesPersons as $sp): ?>
                                    <option value="<?php echo $sp['id']; ?>" <?php echo (!empty($old['sales_person_id']) && intval($old['sales_person_id']) === intval($sp['id'])) ? 'selected' : ''; ?>>
                                        <?php echo $sp['name']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" id="status" class="form-select" required>
                                <option value="New" <?php echo (($old['status'] ?? 'New') === 'New') ? 'selected' : ''; ?>>New</option>
                                <option value="Demo" <?php echo (($old['status'] ?? '') === 'Demo') ? 'selected' : ''; ?>>Demo</option>
                            </select>
                        </div>
                        <div class="mb-3" id="technicalPersonDiv" style="display: <?php echo (($old['status'] ?? 'New') === 'Demo') ? 'block' : 'none'; ?>;">
                            <label class="form-label">Technical Person</label>
                            <select name="technical_person" id="technical_person" class="form-select">
                                <option value="">Select Technical Person</option>
                                <?php foreach ($technicalPersons as $tp): ?>
                                    <option value="<?php echo htmlspecialchars($tp['name']); ?>" <?php echo (($old['technical_person'] ?? '') === $tp['name']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($tp['name']); ?> (<?php echo htmlspecialchars($tp['phone'] ?? 'N/A'); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Validity (Days)</label>
                            <input type="number" name="validity_days" class="form-control"
                                value="<?php echo htmlspecialchars($old['validity_days'] ?? $settings['validity_days']); ?>">
                        </div>
                    </div>
                </div>

                <!-- Products Table -->
                <div class="col-12">
                    <div class="card p-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0">Products & services</h5>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="add_row">
                                <i class="bi bi-plus-lg"></i> Add Item
                            </button>
                        </div>

                        <div id="product_items_container">
                            <?php for ($i = 0; $i < $rowCount; $i++): ?>
                                <?php
                                    $pid = $old['product_id'][$i] ?? '';
                                    $qty = $old['qty'][$i] ?? '1';
                                    $unitPrice = $old['unit_price'][$i] ?? '';
                                    $isCustom = !empty($old['is_custom'][$i]) && intval($old['is_custom'][$i]) === 1;
                                    $customCode = $old['custom_code'][$i] ?? '';
                                    $customHsn = $old['custom_hsn'][$i] ?? '';
                                    $customDesc = $old['custom_desc'][$i] ?? '';
                                    $showCustom = ($pid === 'other') || $isCustom;
                                ?>
                                <div class="product-row">
                                    <?php if ($i > 0): ?>
                                        <i class="bi bi-x-circle remove-row"></i>
                                    <?php endif; ?>
                                    <div class="row g-3">
                                        <div class="col-md-5">
                                            <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Select Product</label>
                                            <select name="product_id[]" class="form-select product-select" required>
                                                <option value="">Select a product...</option>
                                                <option value="other" <?php echo ($pid === 'other') ? 'selected' : ''; ?>>Other (Custom)</option>
                                                <?php foreach ($products as $p): ?>
                                                    <option value="<?php echo $p['id']; ?>"
                                                        data-price="<?php echo $p['price']; ?>"
                                                        data-hsn="<?php echo $p['hsn']; ?>"
                                                        data-desc="<?php echo htmlspecialchars($p['description']); ?>"
                                                        <?php echo (!empty($pid) && strval($pid) === strval($p['id'])) ? 'selected' : ''; ?>>
                                                        <?php echo $p['code']; ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="hidden" name="is_custom[]" class="is-custom" value="<?php echo $showCustom ? '1' : '0'; ?>">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Qty</label>
                                            <input type="number" name="qty[]" class="form-control item-qty" value="<?php echo htmlspecialchars($qty); ?>"
                                                min="1" required>
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Unit Price (₹)</label>
                                            <input type="number" name="unit_price[]" step="0.01"
                                                class="form-control item-price" value="<?php echo htmlspecialchars($unitPrice); ?>" required>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Total (₹)</label>
                                            <input type="text"
                                                class="form-control border-0 bg-transparent fw-bold item-total" value="0.00"
                                                readonly>
                                        </div>
                                        <div class="col-12 mt-2">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <small class="text-muted product-details-box" style="color: #cbd5e1 !important;"></small>
                                                <button type="button" class="btn btn-sm btn-outline-secondary customize-item">Customize</button>
                                            </div>
                                        </div>
                                        <div class="col-12 custom-fields" style="<?php echo $showCustom ? '' : 'display:none;'; ?>">
                                            <div class="row g-3">
                                                <div class="col-md-3">
                                                    <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Product Code</label>
                                                    <input type="text" name="custom_code[]" class="form-control custom-code" placeholder="e.g. SRV-001" value="<?php echo htmlspecialchars($customCode); ?>">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label small text-muted" style="color: #e2e8f0 !important;">HSN/SAC</label>
                                                    <input type="text" name="custom_hsn[]" class="form-control custom-hsn" placeholder="HSN/SAC" value="<?php echo htmlspecialchars($customHsn); ?>">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Description</label>
                                                    <textarea name="custom_desc[]" class="form-control custom-desc" rows="2" placeholder="Enter description"><?php echo htmlspecialchars($customDesc); ?></textarea>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endfor; ?>
                        </div>

                        <!-- Buy Back Section -->
                        <div class="mt-4 p-3 bg-light rounded border">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div class="d-flex align-items-center gap-3">
                                    <h5 class="fw-bold mb-0"><i class="bi bi-arrow-counterclockwise text-warning"></i> Buy Back</h5>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="buy_back_toggle" <?php echo (intval($old['buy_back_enabled'] ?? 0) === 1) ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="buy_back_toggle">Enable</label>
                                    </div>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-warning" id="add_buyback_row" style="display: <?php echo (intval($old['buy_back_enabled'] ?? 0) === 1) ? 'inline-block' : 'none'; ?>;">
                                    <i class="bi bi-plus-lg"></i> Add Buy Back Item
                                </button>
                            </div>
                            
                            <div id="buyback_items_container">
                                <!-- Buy back items will be added here -->
                            </div>
                            
                            <div id="buyback_summary" style="display: <?php echo (intval($old['buy_back_enabled'] ?? 0) === 1) ? 'block' : 'none'; ?>;">
                                <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                                    <span class="text-muted">Total Buy Back Value:</span>
                                    <span class="fw-bold text-danger">₹<span id="buyback_total_text">0.00</span></span>
                                    <input type="hidden" name="buy_back_enabled" id="buy_back_enabled" value="<?php echo intval($old['buy_back_enabled'] ?? 0); ?>">
                                    <input type="hidden" name="buy_back_cost" id="buy_back_cost" value="<?php echo htmlspecialchars((string)($old['buy_back_cost'] ?? 0), ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                            </div>
                        </div>

                        <div class="row mt-4">
                            <div class="col-md-7">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Delivery Timeline</label>
                                        <input type="text" name="delivery_timeline" class="form-control"
                                            placeholder="e.g. 1-2 weeks" value="<?php echo htmlspecialchars($old['delivery_timeline'] ?? ''); ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Tax Note</label>
                                        <input type="text" name="tax_note" id="tax_note" class="form-control" 
                                            value="<?php echo htmlspecialchars($old['tax_note'] ?? 'Prices are exclusive of taxes (GST Extra).'); ?>">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Payment Terms</label>
                                        <textarea name="payment_terms" class="form-control" rows="2"><?php
                                            $defaultPayment = !empty($userSettings['default_payment_terms'])
                                                ? $userSettings['default_payment_terms']
                                                : '100% Advance along with Purchase Order.';
                                            echo htmlspecialchars($old['payment_terms'] ?? $defaultPayment);
                                        ?></textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Quotation Notes (For Customer)</label>
                                        <textarea name="notes" class="form-control" rows="3"><?php
                                            $defaultNotes = !empty($userSettings['default_notes'])
                                                ? $userSettings['default_notes']
                                                : "1. Warranty as mentioned in product details.\n2. Product support as applicable.";
                                            echo htmlspecialchars($old['notes'] ?? $defaultNotes);
                                        ?></textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Remark (Internal)</label>
                                        <textarea name="remark" class="form-control" rows="2"><?php echo htmlspecialchars($old['remark'] ?? ''); ?></textarea>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-5">
                                <div class="bg-light p-3 rounded">
                                    <div class="d-flex justify-content-between mb-2">
                                        <span>Subtotal:</span>
                                        <span class="fw-bold">₹<span id="subtotal_text">0.00</span></span>
                                        <input type="hidden" name="subtotal_val" id="subtotal_val">
                                    </div>
                                    <div class="d-flex justify-content-between mb-2">
                                        <span>GST (%):</span>
                                        <span class="fw-bold">₹<span id="gst_amount_text">0.00</span></span>
                                        <input type="number" id="gst_percent_input" class="form-control form-control-sm"
                                            style="width: 100px;" min="0" step="0.01" value="<?php echo $settings['tax_percent']; ?>">
                                        <input type="hidden" name="gst_percent_val" id="gst_percent_val" value="<?php echo $settings['tax_percent']; ?>">
                                        <input type="hidden" name="gst_amount_val" id="gst_amount_val">
                                    </div>
                                    <div id="buyback_discount_row" style="display: none;">
                                        <div class="d-flex justify-content-between mb-2 text-danger">
                                            <span>Buy Back Discount:</span>
                                            <span class="fw-bold">-₹<span id="buyback_discount_text">0.00</span></span>
                                        </div>
                                    </div>
                                    <hr>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h4 class="mb-0 fw-bold">Grand Total:</h4>
                                        <h3 class="mb-0 fw-bold text-primary">₹<span id="grand_total_text">0.00</span>
                                        </h3>
                                        <input type="hidden" name="grand_total_val" id="grand_total_val">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="text-end mt-4">
                            <button type="submit" class="btn btn-lg btn-success px-5">Generate Quotation PDF</button>
                        </div>

                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Template for Buy Back Row -->
    <div id="buyback_row_template" style="display:none;">
        <div class="product-row buyback-row">
            <i class="bi bi-x-circle remove-row"></i>
            <div class="row g-3">
                <div class="col-md-5">
                    <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Select Buy Back Product</label>
                    <select name="product_id[]" class="form-select product-select" required>
                        <option value="">Select a product...</option>
                        <option value="buyback_other">Other (Custom)</option>
                        <?php foreach ($products as $p): ?>
                            <option value="buyback_<?php echo $p['id']; ?>" data-price="<?php echo $p['price']; ?>"
                                data-hsn="<?php echo $p['hsn']; ?>"
                                data-desc="<?php echo htmlspecialchars($p['description']); ?>">
                                <?php echo $p['code']; ?> (Buy Back)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="is_custom[]" class="is-custom" value="0">
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Qty</label>
                    <input type="number" name="qty[]" class="form-control item-qty" value="1" min="1" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Unit Price (₹)</label>
                    <input type="number" name="unit_price[]" step="0.01" class="form-control item-price text-danger" value="-0.00" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Total (₹)</label>
                    <input type="text" class="form-control border-0 bg-transparent fw-bold item-total text-danger" value="0.00" readonly>
                </div>
                <div class="col-12 mt-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted product-details-box fw-bold" style="color: #ffc107 !important;">Buy Back Product (Value deducted from total)</small>
                        <button type="button" class="btn btn-sm btn-outline-secondary customize-item">Customize</button>
                    </div>
                </div>
                <div class="col-12 custom-fields" style="display:none;">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Product Code</label>
                            <input type="text" name="custom_code[]" class="form-control custom-code" placeholder="e.g. SRV-001">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small text-muted" style="color: #e2e8f0 !important;">HSN/SAC</label>
                            <input type="text" name="custom_hsn[]" class="form-control custom-hsn" placeholder="HSN/SAC">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Description</label>
                            <textarea name="custom_desc[]" class="form-control custom-desc" rows="2" placeholder="Enter buy back description"></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div id="row_template" style="display:none;">
        <div class="product-row">
            <i class="bi bi-x-circle remove-row"></i>
            <div class="row g-3">
                <div class="col-md-5">
                    <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Select Product</label>
                    <select name="product_id[]" class="form-select product-select" required>
                        <option value="">Select a product...</option>
                        <option value="other">Other (Custom)</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?php echo $p['id']; ?>" data-price="<?php echo $p['price']; ?>"
                                data-hsn="<?php echo $p['hsn']; ?>"
                                data-desc="<?php echo htmlspecialchars($p['description']); ?>">
                                <?php echo $p['code']; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="is_custom[]" class="is-custom" value="0">
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Qty</label>
                    <input type="number" name="qty[]" class="form-control item-qty" value="1" min="1" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Unit Price (₹)</label>
                    <input type="number" name="unit_price[]" step="0.01" class="form-control item-price" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Total (₹)</label>
                    <input type="text" class="form-control border-0 bg-transparent fw-bold item-total" value="0.00"
                        readonly>
                </div>
                <div class="col-12 mt-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted product-details-box" style="color: #cbd5e1 !important;"></small>
                        <button type="button" class="btn btn-sm btn-outline-secondary customize-item">Customize</button>
                    </div>
                </div>
                <div class="col-12 custom-fields" style="display:none;">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Product Code</label>
                            <input type="text" name="custom_code[]" class="form-control custom-code" placeholder="e.g. SRV-001">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small text-muted" style="color: #e2e8f0 !important;">HSN/SAC</label>
                            <input type="text" name="custom_hsn[]" class="form-control custom-hsn" placeholder="HSN/SAC">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small text-muted" style="color: #e2e8f0 !important;">Description</label>
                            <textarea name="custom_desc[]" class="form-control custom-desc" rows="2" placeholder="Enter description"></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>

    <script>
        $(document).ready(function () {
            const partnerSuggestions = <?php echo json_encode($partnerSuggestions); ?>;
            const customerSuggestions = <?php echo json_encode($customerSuggestions); ?>;
            const autoQuotationNo = '<?php echo addslashes($suggestedQuotationNo); ?>';
            let quotationNoValid = true;
            let checkTimer = null;

            // Quotation number auto/manual toggle
            $('#quotation_no_auto_toggle').on('change', function () {
                const isAuto = $(this).is(':checked');
                const input = $('#quotation_no_input');
                if (isAuto) {
                    input.val(autoQuotationNo).attr('readonly', true).removeClass('is-invalid is-valid');
                    $('#quotation_no_error').hide();
                    $('#quotation_no_ok').hide();
                    quotationNoValid = true;
                } else {
                    input.val('').removeAttr('readonly').focus();
                    quotationNoValid = false;
                }
            });

            $('#quotation_no_input').on('input', function () {
                if ($('#quotation_no_auto_toggle').is(':checked')) return;
                const val = $(this).val().trim();
                clearTimeout(checkTimer);
                $('#quotation_no_error').hide();
                $('#quotation_no_ok').hide();
                $(this).removeClass('is-invalid is-valid');
                if (val === '') { quotationNoValid = false; return; }

                checkTimer = setTimeout(function () {
                    $.get('../api/sales/check_quotation_no.php', { quotation_no: val }, function (data) {
                        if (data.exists) {
                            $('#quotation_no_error').show();
                            $('#quotation_no_ok').hide();
                            $('#quotation_no_input').addClass('is-invalid');
                            quotationNoValid = false;
                        } else {
                            $('#quotation_no_error').hide();
                            $('#quotation_no_ok').show();
                            $('#quotation_no_input').removeClass('is-invalid').addClass('is-valid');
                            quotationNoValid = true;
                        }
                    });
                }, 400);
            });

            $('#quotationForm').on('submit', function (e) {
                if (!quotationNoValid) {
                    e.preventDefault();
                    alert('Please enter a valid, unique quotation number.');
                    $('#quotation_no_input').focus();
                    return false;
                }
            });

            function setPartnerFieldsVisible(visible) {
                if (visible) {
                    $('#partnerFields').show();
                } else {
                    $('#partnerFields').hide();
                    $('#partner_name').val('');
                    $('#partner_address').val('');
                    $('#partner_phone').val('');
                    $('#partner_email').val('');
                    $('#partner_gstin').val('');
                }
            }

            $('#partnerToggle').on('change', function () {
                setPartnerFieldsVisible($(this).is(':checked'));
            });

            $('#partner_name').on('change', function () {
                const name = ($(this).val() || '').trim().toLowerCase();
                if (name === '') {
                    return;
                }

                const match = partnerSuggestions.find(p => (p.name || '').trim().toLowerCase() === name);
                if (!match) {
                    return;
                }

                $('#partner_address').val(match.address || '');
                $('#partner_company_name').val(match.company_name || '');
                $('#partner_phone').val(match.phone || '');
                $('#partner_alt_phone').val(match.alt_phone || '');
                $('#partner_email').val(match.email || '');
                $('#partner_gstin').val(match.gstin || '');
                $('#partner_lead_source').val(match.lead_source || '');
                $('#partner_product_phase').val(match.product_phase || '');
            });

            $('#customer_name').on('change', function () {
                const name = ($(this).val() || '').trim().toLowerCase();
                if (name === '') {
                    return;
                }

                const match = customerSuggestions.find(c => (c.name || '').trim().toLowerCase() === name);
                if (!match) {
                    return;
                }

                $('textarea[name="customer_address"]').val(match.address || '');
                $('input[name="customer_company_name"]').val(match.company_name || '');
                $('input[name="customer_phone"]').val(match.phone || '');
                $('input[name="customer_alt_phone"]').val(match.alt_phone || '');
                $('input[name="customer_email"]').val(match.email || '');
                $('input[name="customer_gstin"]').val(match.gstin || '');
                $('input[name="customer_lead_source"]').val(match.lead_source || '');
                $('input[name="customer_product_phase"]').val(match.product_phase || '');
            });

            // Status change - show/hide Technical Person field for Demo
            $('#status').on('change', function () {
                if ($(this).val() === 'Demo') {
                    $('#technicalPersonDiv').show();
                } else {
                    $('#technicalPersonDiv').hide();
                    $('#technical_person').val('');
                }
            });

            // Customer toggle functionality
            function setCustomerFieldsVisible(visible) {
                if (visible) {
                    $('#customerFields').show();
                } else {
                    $('#customerFields').hide();
                    $('#customer_name').val('');
                    $('input[name="customer_company_name"]').val('');
                    $('input[name="customer_phone"]').val('');
                    $('input[name="customer_alt_phone"]').val('');
                    $('input[name="customer_email"]').val('');
                    $('input[name="customer_gstin"]').val('');
                    $('input[name="customer_lead_source"]').val('');
                    $('input[name="customer_product_phase"]').val('');
                    $('textarea[name="customer_address"]').val('');
                }
            }

            $('#customerToggle').on('change', function () {
                setCustomerFieldsVisible($(this).is(':checked'));
            });

            function calculateTotals() {
                // Calculate regular product items
                let subtotal = 0;
                $('#product_items_container .product-row').each(function () {
                    let qty = parseFloat($(this).find('.item-qty').val()) || 0;
                    let price = parseFloat($(this).find('.item-price').val()) || 0;
                    let total = qty * price;
                    $(this).find('.item-total').val(total.toFixed(2));
                    subtotal += total;
                });

                // Calculate buy back items (negative values)
                let buyBackTotal = 0;
                $('#buyback_items_container .product-row').each(function () {
                    let qty = parseFloat($(this).find('.item-qty').val()) || 0;
                    let price = parseFloat($(this).find('.item-price').val()) || 0;
                    // Ensure buy back price is negative
                    if (price > 0) price = -price;
                    $(this).find('.item-price').val(price.toFixed(2));
                    let total = qty * price;
                    $(this).find('.item-total').val(total.toFixed(2));
                    buyBackTotal += total; // This will be negative
                });

                const gstPercent = parseFloat($('#gst_percent_input').val()) || 0;
                const gstAmount = subtotal * (gstPercent / 100);
                
                // Grand total = subtotal + gst + buyBackTotal (buyBackTotal is negative)
                const grandTotal = subtotal + gstAmount + buyBackTotal;
                
                // Buy back cost is the absolute value of buyBackTotal
                const buyBackCost = Math.abs(buyBackTotal);

                $('#gst_percent_val').val(gstPercent.toFixed(2));

                $('#subtotal_text').text(subtotal.toLocaleString('en-IN', { minimumFractionDigits: 2 }));
                $('#subtotal_val').val(subtotal.toFixed(2));

                $('#gst_amount_text').text(gstAmount.toLocaleString('en-IN', { minimumFractionDigits: 2 }));
                $('#gst_amount_val').val(gstAmount.toFixed(2));

                $('#grand_total_text').text(grandTotal.toLocaleString('en-IN', { minimumFractionDigits: 2 }));
                $('#grand_total_val').val(grandTotal.toFixed(2));

                // Update buy back display
                $('#buy_back_cost').val(buyBackCost.toFixed(2));
                $('#buyback_total_text').text(buyBackCost.toLocaleString('en-IN', { minimumFractionDigits: 2 }));
                
                // Show/hide buy back discount row in totals
                const buyBackEnabled = parseInt($('#buy_back_enabled').val(), 10) === 1;
                if (buyBackEnabled && buyBackCost > 0) {
                    $('#buyback_discount_row').show();
                    $('#buyback_discount_text').text(buyBackCost.toLocaleString('en-IN', { minimumFractionDigits: 2 }));
                } else {
                    $('#buyback_discount_row').hide();
                }

                // Update default tax note if not manually touched
                const taxNoteInput = $('#tax_note');
                const prevInclusive = "Prices are inclusive of taxes (GST included in total).";
                const prevExclusive = "Prices are exclusive of taxes (GST Extra).";
                if (gstPercent > 0 && taxNoteInput.val() === prevExclusive) {
                    taxNoteInput.val(prevInclusive);
                } else if (gstPercent <= 0 && taxNoteInput.val() === prevInclusive) {
                    taxNoteInput.val(prevExclusive);
                }
            }

            function syncBuyBackUI() {
                const buyBackEnabled = parseInt($('#buy_back_enabled').val(), 10) === 1;
                if (buyBackEnabled) {
                    $('#add_buyback_row').show();
                    $('#buyback_summary').show();
                } else {
                    $('#add_buyback_row').hide();
                    $('#buyback_summary').hide();
                    // Optional: clear buy back items when disabled
                    // $('#buyback_items_container').empty();
                }
            }

            syncBuyBackUI();

            $('#buy_back_toggle').on('change', function () {
                const enabled = $(this).is(':checked');
                $('#buy_back_enabled').val(enabled ? '1' : '0');
                syncBuyBackUI();
                calculateTotals();
            });

            $(document).on('change', '.product-select', function () {
                const option = $(this).find(':selected');
                const row = $(this).closest('.product-row');
                const selectedVal = $(this).val();

                if (selectedVal === 'other' || selectedVal === 'buyback_other') {
                    row.find('.is-custom').val('1');
                    row.find('.custom-fields').show();
                    row.find('.product-details-box').text('Custom item');
                    row.find('.item-price').val('');
                    row.find('.custom-code').val('');
                    row.find('.custom-hsn').val('');
                    row.find('.custom-desc').val('');
                } else {
                    row.find('.is-custom').val('0');
                    row.find('.custom-fields').hide();
                    row.find('.item-price').val(option.data('price'));
                    row.find('.product-details-box').text('HSN: ' + option.data('hsn') + ' | ' + option.data('desc'));
                    row.find('.custom-code').val(option.text().trim());
                    row.find('.custom-hsn').val(option.data('hsn'));
                    row.find('.custom-desc').val(option.data('desc'));
                }

                calculateTotals();
            });

            $(document).on('click', '.customize-item', function () {
                const row = $(this).closest('.product-row');
                const productSelect = row.find('.product-select');
                const selectedVal = productSelect.val();

                if (selectedVal === 'other' || selectedVal === 'buyback_other') {
                    row.find('.is-custom').val('1');
                    row.find('.custom-fields').toggle();
                    return;
                }

                const isVisible = row.find('.custom-fields').is(':visible');
                if (isVisible) {
                    row.find('.custom-fields').hide();
                    row.find('.is-custom').val('0');
                } else {
                    row.find('.custom-fields').show();
                    row.find('.is-custom').val('1');

                    const option = productSelect.find(':selected');
                    if (row.find('.custom-code').val().trim() === '') {
                        row.find('.custom-code').val(option.text().trim());
                    }
                    if (row.find('.custom-hsn').val().trim() === '') {
                        row.find('.custom-hsn').val(option.data('hsn'));
                    }
                    if (row.find('.custom-desc').val().trim() === '') {
                        row.find('.custom-desc').val(option.data('desc'));
                    }
                }
            });

            $(document).on('input', '.item-qty, .item-price, #gst_percent_input', function () {
                calculateTotals();
            });

            // If user starts typing custom fields for a selected product, treat it as a custom item (new product).
            $(document).on('input', '.custom-code, .custom-hsn, .custom-desc', function () {
                const row = $(this).closest('.product-row');
                row.find('.is-custom').val('1');
            });

            // Add Buy Back Item - adds to buyback container
            $('#add_buyback_row').on('click', function () {
                const newRow = $('#buyback_row_template').html();
                $('#buyback_items_container').append(newRow);
                calculateTotals();
            });

            $('#add_row').click(function () {
                const newRow = $('#row_template').html();
                $('#product_items_container').append(newRow);
            });

            $(document).on('click', '.remove-row', function () {
                const container = $(this).closest('.product-row').parent();
                const isBuyBack = container.attr('id') === 'buyback_items_container';
                const isProduct = container.attr('id') === 'product_items_container';
                
                // Check total rows in the specific container
                if (isProduct && $('#product_items_container .product-row').length > 1) {
                    $(this).closest('.product-row').remove();
                    calculateTotals();
                } else if (isBuyBack) {
                    // For buy back, always allow removal
                    $(this).closest('.product-row').remove();
                    calculateTotals();
                }
            });

            calculateTotals();
        });
    </script>
</body>

</html>

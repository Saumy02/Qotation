<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Setting.php';
require_login();
require_admin();

$settingModel = new Setting($pdo);
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token($_POST['csrf_token']);

    $data = [
        'company_name' => clean($_POST['company_name']),
        'company_address' => $_POST['company_address'],
        'gst_number' => clean($_POST['gst_number']),
        'pan' => clean($_POST['pan']),
        'cin' => clean($_POST['cin']),
        'bank_details' => $_POST['bank_details'],
        'company_phone' => clean($_POST['company_phone'] ?? ''),
        'company_email' => clean($_POST['company_email'] ?? ''),
        'bank_name' => clean($_POST['bank_name'] ?? ''),
        'bank_account_no' => clean($_POST['bank_account_no'] ?? ''),
        'bank_branch_ifsc' => clean($_POST['bank_branch_ifsc'] ?? ''),
        'show_company_phone' => isset($_POST['show_company_phone']) ? 1 : 0,
        'show_company_email' => isset($_POST['show_company_email']) ? 1 : 0,
        'show_bank_details' => isset($_POST['show_bank_details']) ? 1 : 0,
        'show_gstin' => isset($_POST['show_gstin']) ? 1 : 0,
        'show_pan' => isset($_POST['show_pan']) ? 1 : 0,
        'show_cin' => isset($_POST['show_cin']) ? 1 : 0,
        'validity_days' => intval($_POST['validity_days']),
        'tax_percent' => floatval($_POST['tax_percent'])
    ];

    $data['login_card_align'] = clean($_POST['login_card_align'] ?? 'left');
    $data['quotation_prefix'] = strtoupper(trim(clean($_POST['quotation_prefix'] ?? 'TACIT'))) ?: 'TACIT';

    // Handle Logo Upload
    if (isset($_FILES['logo']) && $_FILES['logo']['error'] === 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'svg'];
        $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));

        if (in_array($ext, $allowed)) {
            $filename = 'logo_' . time() . '.' . $ext;
            $upload_path = '../uploads/' . $filename;
            if (move_uploaded_file($_FILES['logo']['tmp_name'], $upload_path)) {
                $data['logo_path'] = 'uploads/' . $filename;
            }
        }
    }

    // Handle Login Background Upload
    if (isset($_FILES['login_bg']) && $_FILES['login_bg']['error'] === 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($_FILES['login_bg']['name'], PATHINFO_EXTENSION));

        if (in_array($ext, $allowed)) {
            $filename = 'login_bg_' . time() . '.' . $ext;
            $upload_path = '../uploads/' . $filename;
            if (move_uploaded_file($_FILES['login_bg']['tmp_name'], $upload_path)) {
                $data['login_bg_path'] = 'uploads/' . $filename;
            }
        }
    }

    if ($settingModel->update($data)) {
        $message = '<div class="alert alert-success">Settings updated successfully!</div>';
    }
}

$settings = $settingModel->getSettings();
$csrf_token = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings |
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
            <a class="nav-link active" href="settings.php"><i class="bi bi-gear"></i> Settings</a>
            <div class="nav-divider"></div>
            <a class="nav-link nav-logout" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>

    <div class="main-content">
        <header class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
            <h2 class="fw-bold">Company Settings</h2>
        </header>

        <?php echo $message; ?>

        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
            <div class="row">
                <div class="col-md-8">
                    <div class="card p-4">
                        <h5 class="fw-bold mb-4">Company Details</h5>
                        <div class="row g-3">
                            <div class="col-md-12">
                                <label class="form-label">Company Name</label>
                                <input type="text" name="company_name" class="form-control"
                                    value="<?php echo $settings['company_name']; ?>" required>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label">Address</label>
                                <textarea name="company_address" class="form-control"
                                    rows="3"><?php echo $settings['company_address']; ?></textarea>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">GST Number</label>
                                <input type="text" name="gst_number" class="form-control"
                                    value="<?php echo $settings['gst_number']; ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">PAN Number</label>
                                <input type="text" name="pan" class="form-control"
                                    value="<?php echo $settings['pan']; ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">CIN</label>
                                <input type="text" name="cin" class="form-control"
                                    value="<?php echo $settings['cin']; ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Company Phone</label>
                                <input type="text" name="company_phone" class="form-control"
                                    value="<?php echo $settings['company_phone'] ?? ''; ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Company Email</label>
                                <input type="email" name="company_email" class="form-control"
                                    value="<?php echo $settings['company_email'] ?? ''; ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Bank Name</label>
                                <input type="text" name="bank_name" class="form-control"
                                    value="<?php echo $settings['bank_name'] ?? ''; ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Account Number</label>
                                <input type="text" name="bank_account_no" class="form-control"
                                    value="<?php echo $settings['bank_account_no'] ?? ''; ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Branch & IFSC Code</label>
                                <input type="text" name="bank_branch_ifsc" class="form-control"
                                    value="<?php echo $settings['bank_branch_ifsc'] ?? ''; ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Additional Bank Details</label>
                                <textarea name="bank_details" class="form-control"
                                    rows="2"><?php echo $settings['bank_details']; ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="card p-4 mt-4">
                        <h5 class="fw-bold mb-3"><i class="bi bi-eye me-2"></i>PDF Display Settings</h5>
                        <p class="text-muted small mb-3">Select which fields to show on the quotation PDF:</p>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="show_company_phone" id="show_company_phone" <?php echo ($settings['show_company_phone'] ?? 1) ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="show_company_phone">Show Phone</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="show_company_email" id="show_company_email" <?php echo ($settings['show_company_email'] ?? 1) ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="show_company_email">Show Email</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="show_bank_details" id="show_bank_details" <?php echo ($settings['show_bank_details'] ?? 1) ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="show_bank_details">Show Bank Details</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="show_gstin" id="show_gstin" <?php echo ($settings['show_gstin'] ?? 1) ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="show_gstin">Show GSTIN</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="show_pan" id="show_pan" <?php echo ($settings['show_pan'] ?? 1) ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="show_pan">Show PAN</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="show_cin" id="show_cin" <?php echo ($settings['show_cin'] ?? 0) ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="show_cin">Show CIN</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card p-4 mt-4">
                        <h5 class="fw-bold mb-3">Login Page Settings</h5>

                        <div class="mb-3">
                            <label class="form-label">Login Background Image</label>
                            <?php if (!empty($settings['login_bg_path'])): ?>
                                <div class="mb-2">
                                    <img src="../<?php echo htmlspecialchars($settings['login_bg_path']); ?>" alt="Login Background" class="img-fluid rounded border p-2" style="max-height: 110px; width: 100%; object-fit: cover;">
                                </div>
                            <?php endif; ?>
                            <input type="file" name="login_bg" class="form-control">
                            <small class="text-muted d-block mt-1">Recommended: JPG/PNG/WebP (optional)</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Card Alignment</label>
                            <select name="login_card_align" class="form-select">
                                <?php $align = $settings['login_card_align'] ?? 'left'; ?>
                                <option value="left" <?php echo ($align === 'left') ? 'selected' : ''; ?>>Left</option>
                                <option value="center" <?php echo ($align === 'center') ? 'selected' : ''; ?>>Center</option>
                                <option value="right" <?php echo ($align === 'right') ? 'selected' : ''; ?>>Right</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card p-4 mb-4 text-center">
                        <h5 class="fw-bold mb-3">Company Logo</h5>
                        <?php if ($settings['logo_path']): ?>
                            <div class="mb-3">
                                <img src="../<?php echo $settings['logo_path']; ?>" alt="Logo"
                                    class="img-fluid rounded border p-2" style="max-height: 100px;">
                            </div>
                        <?php endif; ?>
                        <input type="file" name="logo" class="form-control">
                        <small class="text-muted mt-2">Recommended: PNG or SVG with transparent background</small>
                    </div>

                    <div class="card p-4 mb-4">
                        <h5 class="fw-bold mb-3"><i class="bi bi-palette me-2"></i>Appearance Settings</h5>
                        <div class="mb-3">
                            <label class="form-label">Theme Mode</label>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-primary flex-fill" id="lightModeBtn" onclick="setTheme('light')">
                                    <i class="bi bi-sun me-2"></i>Light
                                </button>
                                <button type="button" class="btn btn-outline-dark flex-fill" id="darkModeBtn" onclick="setTheme('dark')">
                                    <i class="bi bi-moon me-2"></i>Dark
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="card p-4">
                        <h5 class="fw-bold mb-3">Quotation Settings</h5>
                        <div class="mb-3">
                            <label class="form-label">Quotation Number Prefix</label>
                            <input type="text" name="quotation_prefix" class="form-control"
                                value="<?php echo htmlspecialchars($settings['quotation_prefix'] ?? 'TACIT'); ?>"
                                placeholder="e.g. TACIT" maxlength="20">
                            <small class="text-muted">Used in auto-generated quotation numbers (e.g. TACIT/2026-27/001)</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Default Tax (%)</label>
                            <input type="number" name="tax_percent" step="0.01" class="form-control"
                                value="<?php echo $settings['tax_percent']; ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Validity (Days)</label>
                            <input type="number" name="validity_days" class="form-control"
                                value="<?php echo $settings['validity_days']; ?>">
                        </div>
                        <button type="submit" class="btn btn-primary w-100 mt-3">
                            <i class="bi bi-save me-2"></i>Save All Changes
                        </button>
                    </div>

                    <div class="card p-4 mt-4">
                        <h5 class="fw-bold mb-3"><i class="bi bi-image me-2"></i>Login Page</h5>
                        <div class="mb-3">
                            <label class="form-label">Background Image</label>
                            <?php if (!empty($settings['login_bg_path'])): ?>
                                <div class="mb-2">
                                    <img src="../<?php echo htmlspecialchars($settings['login_bg_path']); ?>" alt="Login BG" class="img-fluid rounded border" style="max-height:90px;width:100%;object-fit:cover;">
                                </div>
                            <?php endif; ?>
                            <input type="file" name="login_bg" class="form-control">
                            <small class="text-muted">JPG / PNG / WebP</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Card Alignment</label>
                            <select name="login_card_align" class="form-select">
                                <?php $align = $settings['login_card_align'] ?? 'left'; ?>
                                <option value="left"   <?php echo ($align === 'left')   ? 'selected' : ''; ?>>Left</option>
                                <option value="center" <?php echo ($align === 'center') ? 'selected' : ''; ?>>Center</option>
                                <option value="right"  <?php echo ($align === 'right')  ? 'selected' : ''; ?>>Right</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
    <script>
        // Update button states based on current theme
        function updateThemeButtons() {
            const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
            const lightBtn = document.getElementById('lightModeBtn');
            const darkBtn = document.getElementById('darkModeBtn');
            
            if (currentTheme === 'dark') {
                darkBtn.classList.remove('btn-outline-dark');
                darkBtn.classList.add('btn-dark');
                lightBtn.classList.remove('btn-primary');
                lightBtn.classList.add('btn-outline-primary');
            } else {
                lightBtn.classList.remove('btn-outline-primary');
                lightBtn.classList.add('btn-primary');
                darkBtn.classList.remove('btn-dark');
                darkBtn.classList.add('btn-outline-dark');
            }
        }
        
        // Override setTheme to update buttons
        const originalSetTheme = window.setTheme;
        window.setTheme = function(theme) {
            if (theme === 'dark') {
                document.documentElement.setAttribute('data-theme', 'dark');
            } else {
                document.documentElement.removeAttribute('data-theme');
            }
            localStorage.setItem('theme', theme);
            updateThemeButtons();
        };
        
        // Initialize buttons on load
        document.addEventListener('DOMContentLoaded', updateThemeButtons);
    </script>
</body>

</html>
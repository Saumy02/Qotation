<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../helpers/auth.php';
require_once '../models/Setting.php';
require_once '../models/UserSetting.php';

if (!is_sales()) {
    header('Location: ../login.php');
    exit;
}

$settingModel     = new Setting($pdo);
$userSettingModel = new UserSetting($pdo);

$settings     = $settingModel->getSettings();
$userSettings = $userSettingModel->getByUserId($_SESSION['user_id']);

$message = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token($_POST['csrf_token'] ?? '');
    $action = $_POST['action'] ?? '';

    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();

        if (!$user) {
            $error = 'User not found.';
        } elseif (empty($current) || empty($new) || empty($confirm)) {
            $error = 'All password fields are required.';
        } elseif (!password_verify($current, $user['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($new) < 6) {
            $error = 'New password must be at least 6 characters.';
        } elseif ($new !== $confirm) {
            $error = 'New passwords do not match.';
        } else {
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            if ($stmt->execute([password_hash($new, PASSWORD_DEFAULT), $_SESSION['user_id']])) {
                $message = 'Password changed successfully!';
            } else {
                $error = 'Failed to update password.';
            }
        }

    } elseif ($action === 'ui_settings') {
        $data = [
            'theme'             => in_array($_POST['theme'] ?? '', ['light','dark']) ? $_POST['theme'] : 'light',
            'sidebar_collapsed' => isset($_POST['sidebar_collapsed']) ? 1 : 0,
        ];
        if ($userSettingModel->save($_SESSION['user_id'], $data)) {
            $userSettings = $userSettingModel->getByUserId($_SESSION['user_id']);
            $message = 'UI preferences saved!';
        } else {
            $error = 'Failed to save UI preferences.';
        }

    } elseif ($action === 'quotation_defaults') {
        $validityRaw = trim($_POST['default_validity_days'] ?? '');
        $taxRaw      = trim($_POST['default_tax_percent'] ?? '');
        $data = [
            'default_notes'         => $_POST['default_notes'] ?? '',
            'default_payment_terms' => clean($_POST['default_payment_terms'] ?? ''),
            'default_validity_days' => $validityRaw !== '' ? intval($validityRaw) : null,
            'default_tax_percent'   => $taxRaw !== '' ? floatval($taxRaw) : null,
        ];
        if ($userSettingModel->save($_SESSION['user_id'], $data)) {
            $userSettings = $userSettingModel->getByUserId($_SESSION['user_id']);
            $message = 'Quotation defaults saved!';
        } else {
            $error = 'Failed to save quotation defaults.';
        }
    }
}

$csrf_token = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Settings | <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .settings-section {
            border-left: 4px solid #6366f1;
            padding-left: 1rem;
            margin-bottom: .5rem;
        }
        .settings-section h5 { color: #6366f1; font-size: .95rem; font-weight: 700; }
        .theme-btn { border-radius: 10px !important; padding: 10px 0 !important; font-weight: 600 !important; transition: all .2s; }
        .theme-btn.active { box-shadow: 0 0 0 3px rgba(99,102,241,.4); }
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
            <a class="nav-link" href="clients.php"><i class="bi bi-people"></i> Clients &amp; Partners</a>
            <a class="nav-link active" href="settings.php"><i class="bi bi-gear"></i> Settings</a>
            <div class="nav-divider"></div>
            <a class="nav-link nav-logout" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>

    <div class="main-content">
        <header class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
            <div>
                <h2 class="fw-bold mb-0">My Settings</h2>
                <small class="text-muted">Personal preferences — only affect your account</small>
            </div>
            <div class="text-end">
                <span class="d-block fw-semibold"><?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                <span class="badge bg-primary">Sales Representative</span>
            </div>
        </header>

        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle me-2"></i><?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="bi bi-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">

            <!-- Left column -->
            <div class="col-lg-8">

                <!-- Quotation Defaults -->
                <div class="card p-4 mb-4">
                    <div class="settings-section mb-3">
                        <h5><i class="bi bi-file-earmark-text me-2"></i>My Quotation Defaults</h5>
                        <p class="text-muted small mb-0">These values pre-fill when you create a new quotation. Other sales persons are not affected.</p>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action" value="quotation_defaults">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Default Validity (Days)</label>
                                <input type="number" name="default_validity_days" class="form-control"
                                    value="<?php echo htmlspecialchars($userSettings['default_validity_days'] ?? ''); ?>"
                                    placeholder="Use global: <?php echo intval($settings['validity_days']); ?> days">
                                <small class="text-muted">Leave blank to use global default</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Default Tax (%)</label>
                                <input type="number" name="default_tax_percent" step="0.01" class="form-control"
                                    value="<?php echo htmlspecialchars($userSettings['default_tax_percent'] ?? ''); ?>"
                                    placeholder="Use global: <?php echo floatval($settings['tax_percent']); ?>%">
                                <small class="text-muted">Leave blank to use global default</small>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label">Default Payment Terms</label>
                                <input type="text" name="default_payment_terms" class="form-control"
                                    value="<?php echo htmlspecialchars($userSettings['default_payment_terms'] ?? ''); ?>"
                                    placeholder="e.g. 100% Advance along with Purchase Order">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Default Quotation Notes</label>
                                <textarea name="default_notes" class="form-control" rows="4"
                                    placeholder="e.g. 1. Warranty as per product details.&#10;2. Support as applicable."><?php echo htmlspecialchars($userSettings['default_notes'] ?? ''); ?></textarea>
                                <small class="text-muted">These notes pre-fill the "Quotation Notes" section when you create a quotation.</small>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary mt-3">
                            <i class="bi bi-save me-2"></i>Save Quotation Defaults
                        </button>
                    </form>
                </div>

                <!-- Change Password -->
                <div class="card p-4">
                    <div class="settings-section mb-3">
                        <h5><i class="bi bi-shield-lock me-2"></i>Change Password</h5>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action" value="change_password">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Current Password</label>
                                <input type="password" name="current_password" class="form-control" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">New Password</label>
                                <input type="password" name="new_password" class="form-control" required minlength="6">
                                <small class="text-muted">Min 6 characters</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Confirm New Password</label>
                                <input type="password" name="confirm_password" class="form-control" required minlength="6">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-danger mt-3">
                            <i class="bi bi-check-circle me-2"></i>Update Password
                        </button>
                    </form>
                </div>
            </div>

            <!-- Right column -->
            <div class="col-lg-4">

                <!-- Account Info -->
                <div class="card p-4 mb-4">
                    <div class="settings-section mb-3">
                        <h5><i class="bi bi-person-circle me-2"></i>Account Info</h5>
                    </div>
                    <div class="mb-2">
                        <label class="form-label text-muted small">Name</label>
                        <div class="fw-semibold"><?php echo htmlspecialchars($_SESSION['user_name']); ?></div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label text-muted small">Email</label>
                        <div><?php echo htmlspecialchars($_SESSION['user_email'] ?? '—'); ?></div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label text-muted small">Role</label>
                        <div><span class="badge bg-primary">Sales Representative</span></div>
                    </div>
                    <hr>
                    <small class="text-muted">Contact admin to change your name or email.</small>
                </div>

                <!-- UI Preferences -->
                <div class="card p-4">
                    <div class="settings-section mb-3">
                        <h5><i class="bi bi-palette me-2"></i>UI Preferences</h5>
                        <p class="text-muted small mb-0">Your personal look & feel.</p>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action" value="ui_settings">

                        <label class="form-label fw-semibold small">Theme</label>
                        <div class="d-flex gap-2 mb-3">
                            <button type="submit" name="theme" value="light"
                                class="btn btn-outline-primary theme-btn flex-fill <?php echo ($userSettings['theme'] ?? 'light') === 'light' ? 'active btn-primary text-white' : ''; ?>">
                                <i class="bi bi-sun-fill d-block mb-1" style="font-size:1.3rem;"></i>Light
                            </button>
                            <button type="submit" name="theme" value="dark"
                                class="btn btn-outline-dark theme-btn flex-fill <?php echo ($userSettings['theme'] ?? 'light') === 'dark' ? 'active btn-dark text-white' : ''; ?>">
                                <i class="bi bi-moon-stars-fill d-block mb-1" style="font-size:1.3rem;"></i>Dark
                            </button>
                        </div>

                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="sidebar_collapsed"
                                id="sidebar_collapsed" <?php echo ($userSettings['sidebar_collapsed'] ?? 0) ? 'checked' : ''; ?>>
                            <label class="form-check-label small" for="sidebar_collapsed">Start with sidebar collapsed</label>
                        </div>
                        <button type="submit" name="theme" value="<?php echo htmlspecialchars($userSettings['theme'] ?? 'light'); ?>"
                            class="btn btn-secondary btn-sm mt-3 w-100">
                            <i class="bi bi-save me-1"></i>Save Preferences
                        </button>
                    </form>
                </div>
            </div>

        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/theme-toggle.js"></script>
    <script>
    // Apply saved theme from server on page load
    (function() {
        const savedTheme = '<?php echo ($userSettings['theme'] ?? 'light') === 'dark' ? 'dark' : 'light'; ?>';
        if (savedTheme === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        } else {
            document.documentElement.removeAttribute('data-theme');
        }
        localStorage.setItem('theme', savedTheme);
    })();
    </script>
</body>
</html>

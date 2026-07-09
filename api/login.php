<?php
require_once 'config/app.php';
require_once 'config/db.php';
require_once 'models/Setting.php';
require_once 'models/User.php';

if (is_logged_in()) {
    if (has_role('admin')) {
        header('Location: ' . BASE_URL . 'admin/dashboard.php');
    } elseif (has_role('distributor')) {
        header('Location: ' . BASE_URL . 'distributor/dashboard.php');
    } else {
        header('Location: ' . BASE_URL . 'sales/dashboard.php');
    }
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = verify_csrf_token_or_fail($_POST['csrf_token'] ?? '', false);
    if (!$csrfOk) {
        $error = 'CSRF token validation failed. Please refresh and try again.';
    } else {
        $email = clean($_POST['email']);
        $password = $_POST['password'];

        $userModel = new User($pdo);
        $user = $userModel->login($email, $password);

        if ($user) {
            if ($user['role'] === 'admin') {
                header('Location: ' . BASE_URL . 'admin/dashboard.php');
            } elseif ($user['role'] === 'distributor') {
                header('Location: ' . BASE_URL . 'distributor/dashboard.php');
            } else {
                header('Location: ' . BASE_URL . 'sales/dashboard.php');
            }
            exit;
        } else {
            $error = "Invalid email or password.";
        }
    }
}

$settingModel = new Setting($pdo);
$settings = $settingModel->getSettings();

$loginBgPath = !empty($settings['login_bg_path']) ? $settings['login_bg_path'] : 'assets/img/BG.png';
$loginCardAlign = !empty($settings['login_card_align']) ? $settings['login_card_align'] : 'left';

$loginJustify = 'flex-start';
$loginCardMarginLeft = '8vw';
$loginCardMarginRight = '0';
if ($loginCardAlign === 'center') {
    $loginJustify = 'center';
    $loginCardMarginLeft = '0';
    $loginCardMarginRight = '0';
} elseif ($loginCardAlign === 'right') {
    $loginJustify = 'flex-end';
    $loginCardMarginLeft = '0';
    $loginCardMarginRight = '8vw';
}

$csrf_token = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login |
        <?php echo APP_NAME; ?>
    </title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: <?php echo htmlspecialchars($loginJustify); ?>;
            background-image: url('<?php echo htmlspecialchars($loginBgPath); ?>');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            background-attachment: fixed;
        }

        @media (max-width: 575.98px) {
            body {
                justify-content: center;
                padding: 16px;
                background-attachment: scroll;
            }
        }

        .login-card {
            width: 100%;
            max-width: 400px;
            z-index: 1;
            /* Keep above any body pseudo-elements */
            margin-left: <?php echo htmlspecialchars($loginCardMarginLeft); ?>;
            margin-right: <?php echo htmlspecialchars($loginCardMarginRight); ?>;
            background: rgba(255, 255, 255, 0.18);
            border: 1px solid rgba(255, 255, 255, 0.35);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.18);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
        }

        @media (max-width: 991.98px) {
            .login-card {
                margin-left: <?php echo htmlspecialchars(($loginCardAlign === 'left') ? '4vw' : '0'); ?>;
                margin-right: <?php echo htmlspecialchars(($loginCardAlign === 'right') ? '4vw' : '0'); ?>;
            }
        }

        @media (max-width: 575.98px) {
            .login-card {
                margin-left: 0;
            }
        }

        [data-theme="dark"] .login-card {
            background: rgba(11, 25, 44, 0.55);
            border: 1px solid rgba(255, 255, 255, 0.14);
            box-shadow: 0 28px 70px rgba(0, 0, 0, 0.55);
        }

        .login-logo {
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
        }

        .login-logo img {
            max-height: 54px;
            width: auto;
            object-fit: contain;
        }

        [data-theme="dark"] body {
            background: radial-gradient(circle at center, #091321 0%, #030712 100%);
            position: relative;
            overflow: hidden;
        }

        [data-theme="dark"] body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-image:
                linear-gradient(rgba(0, 255, 204, 0.05) 1px, transparent 1px),
                linear-gradient(90deg, rgba(0, 255, 204, 0.05) 1px, transparent 1px);
            background-size: 40px 40px;
            pointer-events: none;
            z-index: 0;
            animation: panelexpand 15s linear infinite;
            transform-origin: center;
        }

        @keyframes panelexpand {
            0% {
                transform: scale(1);
            }

            50% {
                transform: scale(1.05);
            }

            100% {
                transform: scale(1);
            }
        }
    </style>
</head>

<body>

    <div class="login-card card">
        <div class="login-header">
            <div class="login-logo">
                <?php if (!empty($settings['logo_path'])): ?>
                    <img src="<?php echo htmlspecialchars($settings['logo_path']); ?>" alt="Logo" class="img-fluid">
                <?php else: ?>
                    <div class="fw-bold" style="font-size: 1.1rem;">
                        <?php echo htmlspecialchars($settings['company_name'] ?? APP_NAME); ?>
                    </div>
                <?php endif; ?>
            </div>
            <h3 class="mb-0">Quotation System</h3>
            <p class="mb-0 text-white-50">Please sign in to continue</p>
        </div>
        <div class="card-body p-4">
            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <div class="mb-3">
                    <label for="email" class="form-label">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text" id="email-addon">
                            <i class="bi bi-envelope"></i>
                        </span>
                        <input type="email" name="email" class="form-control" id="email" required
                            placeholder="name@company.com" aria-describedby="email-addon">
                    </div>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text" id="password-addon">
                            <i class="bi bi-lock"></i>
                        </span>
                        <input type="password" name="password" class="form-control" id="password" required
                            placeholder="••••••••" aria-describedby="password-addon">
                        <button class="btn btn-outline-secondary" type="button" id="togglePassword" aria-label="Show password">
                            <span id="togglePasswordIcon" aria-hidden="true" style="display:inline-flex;align-items:center;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16">
                                    <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8z"/>
                                    <path d="M8 5a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/>
                                </svg>
                            </span>
                        </button>
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="1" id="remember_me" name="remember_me">
                        <label class="form-check-label" for="remember_me">Remember me</label>
                    </div>
                </div>
                <div class="d-grid mt-4">
                    <button type="submit" class="btn btn-primary">Sign In</button>
                </div>
            </form>
        </div>
        <div class="card-footer text-center py-3 bg-light border-0">
            <span class="text-muted small">©
                <?php echo date('Y'); ?> TACTITINE
            </span>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/theme-toggle.js"></script>
    <script>
        (function () {
            const toggleBtn = document.getElementById('togglePassword');
            const passwordInput = document.getElementById('password');
            if (!toggleBtn || !passwordInput) return;

            toggleBtn.addEventListener('click', function () {
                const isPassword = passwordInput.getAttribute('type') === 'password';
                passwordInput.setAttribute('type', isPassword ? 'text' : 'password');

                const iconWrap = document.getElementById('togglePasswordIcon');
                if (iconWrap) {
                    iconWrap.innerHTML = isPassword
                        ? '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16"><path d="M13.359 11.238C14.494 10.176 15.318 8.918 16 8c0 0-3-5.5-8-5.5-1.018 0-1.97.135-2.842.37l1.577 1.577A5.5 5.5 0 0 1 8 3.5c2.76 0 5 2.24 5 5 0 .818-.197 1.59-.547 2.272l.906.966z"/><path d="M2.646 2.646.646.646l.708-.708 14 14-.708.708-2.03-2.03C11.258 13.244 9.71 13.5 8 13.5 3 13.5 0 8 0 8c.94-1.285 2.06-2.39 3.337-3.268L2.646 2.646z"/><path d="M5.354 5.354A3 3 0 0 0 8 11a3 3 0 0 0 2.646-4.646l-1.09-1.09A1.5 1.5 0 0 1 8 9.5 1.5 1.5 0 0 1 6.5 8c0-.52.264-.98.664-1.25l-1.81-1.396z"/></svg>'
                        : '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16"><path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8z"/><path d="M8 5a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/></svg>';
                }
                this.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
            });
        })();
    </script>
</body>

</html>
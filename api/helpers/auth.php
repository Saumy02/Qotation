<?php
// Authentication and Security Helpers

/**
 * Check if user is logged in
 */
function is_logged_in()
{
    return isset($_SESSION['user_id']);
}

/**
 * Check if user has a specific role
 */
function has_role($role)
{
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

/**
 * Redirect if not logged in
 */
function require_login()
{
    if (!is_logged_in()) {
        header('Location: ' . BASE_URL . 'login.php');
        exit;
    }
}

/**
 * Redirect if not admin
 */
function require_admin()
{
    require_login();
    if (!has_role('admin')) {
        header('Location: ' . BASE_URL . 'sales/dashboard.php');
        exit;
    }
}

/**
 * Check if user is sales
 */
function is_sales()
{
    return has_role('sales');
}

/**
 * Redirect if not sales
 */
function require_sales()
{
    require_login();
    if (!has_role('sales')) {
        header('Location: ' . BASE_URL . 'admin/dashboard.php');
        exit;
    }
}

/**
 * Check if user is distributor
 */
function is_distributor()
{
    return has_role('distributor');
}

/**
 * Redirect if not distributor
 */
function require_distributor()
{
    require_login();
    if (!has_role('distributor')) {
        if (has_role('admin')) {
            header('Location: ' . BASE_URL . 'admin/dashboard.php');
        } else {
            header('Location: ' . BASE_URL . 'sales/dashboard.php');
        }
        exit;
    }
}

/**
 * CSRF Protection: Generate Token
 */
function generate_csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * CSRF Protection: Verify Token
 */
function verify_csrf_token($token)
{
    return verify_csrf_token_or_fail($token, true);
}

function verify_csrf_token_or_fail($token, $dieOnFail = true)
{
    $ok = isset($_SESSION['csrf_token']) && is_string($token) && hash_equals($_SESSION['csrf_token'], $token);
    if (!$ok) {
        unset($_SESSION['csrf_token']);
        if ($dieOnFail) {
            die('CSRF token validation failed.');
        }
        return false;
    }
    return true;
}

/**
 * Clean input data
 */
function clean($data)
{
    return htmlspecialchars(strip_tags(trim($data)));
}
?>
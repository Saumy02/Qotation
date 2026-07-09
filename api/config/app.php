<?php
// Global Application Configuration

// Build BASE_URL dynamically to avoid hardcoding host/port.
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';

// Auto-detect the project base path from the request path.
// Example: /Qotation/admin/dashboard.php -> /Qotation/
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '/';
$scriptName = str_replace('\\', '/', $scriptName);
$parts = explode('/', trim($scriptName, '/'));

// If deployed as http://host/ (no folder), keep basePath as '/'
$basePath = '/';
if (!empty($parts[0])) {
    // If the first segment is an app module folder (sales/admin/assets/etc.),
    // then the project is hosted at the domain root and basePath should stay '/'.
    // Otherwise treat the first segment as the project folder.
    $reserved = ['sales', 'admin', 'assets', 'config', 'models', 'helpers', 'includes', 'api'];
    if (!in_array($parts[0], $reserved, true) && substr(strtolower($parts[0]), -4) !== '.php') {
        $basePath = '/' . $parts[0] . '/';
    }
}

define('BASE_URL', $scheme . '://' . $host . $basePath);
define('APP_NAME', 'Quotation Builder');

// Session Settings
if (session_status() === PHP_SESSION_NONE) {
    if (!headers_sent()) {
        ini_set('session.cookie_httponly', 1);
        ini_set('session.use_only_cookies', 1);
        ini_set('session.cookie_secure', 0); // Set to 1 if using HTTPS
    }
    session_start();
}

// Security Helpers included in boot
require_once dirname(__DIR__) . '/helpers/auth.php';
?>
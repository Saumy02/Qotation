<?php
// Configuration for Database Connection

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'quotation_db');
define('DB_USER', getenv('DB_USER') ?: 'quotation_user');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'ChangeThisStrongPassword456!');

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    try { $pdo->exec("ALTER TABLE quotations ADD COLUMN notes TEXT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE quotations ADD COLUMN tax_note VARCHAR(255) NULL"); } catch (PDOException $e) {}

} catch (PDOException $e) {
    // die("Connection failed: " . $e->getMessage());
    ?>
    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Database Error | Quotation Builder</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        <style>
            body {
                background: #f8f9fa;
                height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            }

            .error-card {
                max-width: 500px;
                width: 100%;
                border: none;
                box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
                border-radius: 15px;
                overflow: hidden;
            }

            .card-header {
                background: #e74c3c;
                color: white;
                padding: 20px;
                text-align: center;
                border-bottom: none;
            }
        </style>
    </head>

    <body>
        <div class="card error-card m-3">
            <div class="card-header">
                <h4 class="mb-0 fw-bold">Database Server Offline</h4>
            </div>
            <div class="card-body p-4 text-center bg-white">
                <p class="text-muted mb-4">The application frontend cannot load because it cannot connect to the MySQL
                    database. Please ensure your database server is running.</p>
                <div class="alert alert-light border text-start small mb-4"
                    style="background-color: #f8d7da; color: #721c24; border-color: #f5c6cb;">
                    <strong>Error Details:</strong><br>
                    <?php echo htmlspecialchars($e->getMessage()); ?>
                </div>
                <div class="d-grid gap-2">
                    <button onclick="window.location.reload()" class="btn btn-primary py-2 rounded-3 me-2">Try
                        Again</button>
                </div>
            </div>
            <div class="card-footer text-center bg-light border-0 py-3">
                <small class="text-muted">Please contact your system administrator.</small>
            </div>
        </div>
    </body>

    </html>
    <?php
    exit;
}
?>

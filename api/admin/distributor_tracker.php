<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Setting.php';
require_once '../helpers/auth.php';

require_login();
require_admin();

$settingModel = new Setting($pdo);
$settings     = $settingModel->getSettings();
$csrf_token   = generate_csrf_token();

// ── Auto-create tables ────────────────────────────────────────────────────────
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS distributor_meetings (
        id              INT AUTO_INCREMENT PRIMARY KEY,
        meeting_date    DATE          NOT NULL,
        sales_person_id INT           DEFAULT NULL,
        user_id         INT           DEFAULT NULL,
        distributor     VARCHAR(255)  DEFAULT NULL,
        partner_name    VARCHAR(255)  DEFAULT NULL,
        contact_person  VARCHAR(255)  DEFAULT NULL,
        contact_no      VARCHAR(50)   DEFAULT NULL,
        email_id        VARCHAR(100)  DEFAULT NULL,
        meeting_done    ENUM('Yes','No')                                              DEFAULT 'No',
        meeting_type    VARCHAR(30)   DEFAULT 'Intro',
        promising       ENUM('Yes','No')                                              DEFAULT 'No',
        case_identified ENUM('Yes','No')                                              DEFAULT 'No',
        next_steps      ENUM('Follow up','POC','Proposal','Closure','Virtual Meeting') DEFAULT 'Follow up',
        case_details    TEXT          DEFAULT NULL,
        created_at      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP
    )");
} catch (Exception $e) {}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS distributor_meeting_updates (
        id              INT AUTO_INCREMENT PRIMARY KEY,
        meeting_id      INT           NOT NULL,
        meeting_done    ENUM('Yes','No')                                              DEFAULT 'No',
        meeting_type    VARCHAR(30)   DEFAULT 'Intro',
        promising       ENUM('Yes','No')                                              DEFAULT 'No',
        case_identified ENUM('Yes','No')                                              DEFAULT 'No',
        next_steps      ENUM('Follow up','POC','Proposal','Closure','Virtual Meeting') DEFAULT 'Follow up',
        case_details    TEXT          DEFAULT NULL,
        update_note     VARCHAR(255)  DEFAULT NULL,
        updated_at      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_mid (meeting_id)
    )");
} catch (Exception $e) {}

// ── Helper: log history entry ─────────────────────────────────────────────────
function log_meeting_update_a(PDO $pdo, int $meetingId, array $data, string $note = ''): void {
    $s = $pdo->prepare("INSERT INTO distributor_meeting_updates
        (meeting_id, meeting_done, meeting_type, promising, case_identified, next_steps, case_details, update_note)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $s->execute([
        $meetingId,
        $data['meeting_done'],
        $data['meeting_type'],
        $data['promising'],
        $data['case_identified'],
        $data['next_steps'],
        $data['case_details'],
        $note,
    ]);
}

// ── Ensure users table has distributor support ────────────────────────────────
try {
    $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('admin','sales','distributor') NOT NULL DEFAULT 'sales'");
} catch (Exception $e) {}

$colCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'distributor_company'")->fetchColumn();
if (!$colCheck) {
    try { $pdo->exec("ALTER TABLE users ADD COLUMN distributor_company VARCHAR(255) DEFAULT NULL"); } catch (Exception $e) {}
}

$colCheck2 = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'distributor_meetings' AND COLUMN_NAME = 'distributor_user_id'")->fetchColumn();
if (!$colCheck2) {
    try { $pdo->exec("ALTER TABLE distributor_meetings ADD COLUMN distributor_user_id INT DEFAULT NULL"); } catch (Exception $e) {}
}

// ── Migrate meeting_type to VARCHAR ──────────────────────────────────────────
try { $pdo->exec("ALTER TABLE distributor_meetings MODIFY COLUMN meeting_type VARCHAR(30) DEFAULT 'Intro'"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE distributor_meeting_updates MODIFY COLUMN meeting_type VARCHAR(30) DEFAULT 'Intro'"); } catch (Exception $e) {}

// ── Fetch partners and customers for datalists ────────────────────────────────
$partnerNames  = [];
$customerNames = [];
try { $partnerNames  = $pdo->query("SELECT name FROM partners  ORDER BY name ASC")->fetchAll(PDO::FETCH_COLUMN); } catch(Exception $e){}
try { $customerNames = $pdo->query("SELECT name FROM customers ORDER BY name ASC")->fetchAll(PDO::FETCH_COLUMN); } catch(Exception $e){}

// ── Fetch all sales persons ───────────────────────────────────────────────────
$salesPersons = [];
try {
    $salesPersons = $pdo->query(
        "SELECT sp.id, sp.name FROM sales_persons sp ORDER BY sp.name ASC"
    )->fetchAll();
} catch (Exception $e) {}

// ── Fetch all distributor users ───────────────────────────────────────────────
$distributorUsers = [];
try {
    $distributorUsers = $pdo->query(
        "SELECT id, name, distributor_company FROM users WHERE role = 'distributor' ORDER BY name ASC"
    )->fetchAll();
} catch (Exception $e) {}

$message = '';

// ── Handle Add ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_meeting') {
    verify_csrf_token($_POST['csrf_token'] ?? '');
    $spId   = intval($_POST['sales_person_id'] ?? 0) ?: null;
    $userId = null;
    if ($spId) {
        $uStmt = $pdo->prepare("SELECT id FROM users WHERE email = (SELECT email FROM sales_persons WHERE id = ? LIMIT 1) LIMIT 1");
        $uStmt->execute([$spId]);
        $uRow   = $uStmt->fetch();
        $userId = $uRow ? $uRow['id'] : null;
    }

    $statusData = [
        'meeting_done'    => clean($_POST['meeting_done']    ?? 'No'),
        'meeting_type'    => clean($_POST['meeting_type']    ?? 'Intro'),
        'promising'       => clean($_POST['promising']       ?? 'No'),
        'case_identified' => clean($_POST['case_identified'] ?? 'No'),
        'next_steps'      => clean($_POST['next_steps']      ?? 'Follow up'),
        'case_details'    => strip_tags(trim($_POST['case_details'] ?? '')),
    ];

    $distUserId = intval($_POST['distributor_user_id'] ?? 0) ?: null;

    $stmt = $pdo->prepare("INSERT INTO distributor_meetings
        (meeting_date, sales_person_id, user_id, distributor_user_id, distributor, partner_name, contact_person, contact_no, email_id,
         meeting_done, meeting_type, promising, case_identified, next_steps, case_details)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    try {
        $stmt->execute([
            clean($_POST['meeting_date']    ?? date('Y-m-d')),
            $spId,
            $userId,
            $distUserId,
            clean($_POST['distributor']    ?? ''),
            clean($_POST['partner_name']   ?? ''),
            clean($_POST['contact_person'] ?? ''),
            clean($_POST['contact_no']     ?? ''),
            clean($_POST['email_id']       ?? ''),
            $statusData['meeting_done'],
            $statusData['meeting_type'],
            $statusData['promising'],
            $statusData['case_identified'],
            $statusData['next_steps'],
            $statusData['case_details'],
        ]);
        $newId = (int) $pdo->lastInsertId();
        log_meeting_update_a($pdo, $newId, $statusData, 'Meeting created');
        $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Meeting added successfully! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    } catch (Exception $e) {
        $message = '<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    }
}

// ── Handle Update (status fields only) ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_meeting') {
    verify_csrf_token($_POST['csrf_token'] ?? '');
    $id   = intval($_POST['meeting_id'] ?? 0);
    $spId = intval($_POST['sales_person_id'] ?? 0) ?: null;
    $userId = null;
    if ($spId) {
        $uStmt = $pdo->prepare("SELECT id FROM users WHERE email = (SELECT email FROM sales_persons WHERE id = ? LIMIT 1) LIMIT 1");
        $uStmt->execute([$spId]);
        $uRow   = $uStmt->fetch();
        $userId = $uRow ? $uRow['id'] : null;
    }

    $statusData = [
        'meeting_done'    => clean($_POST['meeting_done']    ?? 'No'),
        'meeting_type'    => clean($_POST['meeting_type']    ?? 'Intro'),
        'promising'       => clean($_POST['promising']       ?? 'No'),
        'case_identified' => clean($_POST['case_identified'] ?? 'No'),
        'next_steps'      => clean($_POST['next_steps']      ?? 'Follow up'),
        'case_details'    => strip_tags(trim($_POST['case_details'] ?? '')),
    ];
    $note = strip_tags(trim($_POST['update_note'] ?? ''));

    $distUserId = intval($_POST['distributor_user_id'] ?? 0) ?: null;

    $stmt = $pdo->prepare("UPDATE distributor_meetings SET
        meeting_done=?, meeting_type=?, promising=?, case_identified=?, next_steps=?, case_details=?,
        sales_person_id=?, user_id=?, distributor_user_id=?
        WHERE id=?");
    try {
        $stmt->execute([
            $statusData['meeting_done'],
            $statusData['meeting_type'],
            $statusData['promising'],
            $statusData['case_identified'],
            $statusData['next_steps'],
            $statusData['case_details'],
            $spId,
            $userId,
            $distUserId,
            $id,
        ]);
        log_meeting_update_a($pdo, $id, $statusData, $note);
        $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Progress updated &amp; logged! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    } catch (Exception $e) {
        $message = '<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    }
}

// ── Handle Delete ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_meeting') {
    verify_csrf_token($_POST['csrf_token'] ?? '');
    $id = intval($_POST['meeting_id'] ?? 0);
    $pdo->prepare("DELETE FROM distributor_meeting_updates WHERE meeting_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM distributor_meetings WHERE id = ?")->execute([$id]);
    $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Meeting deleted. <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
}

// ── Fetch meetings ─────────────────────────────────────────────────────────────
$filterSp = intval($_GET['sp'] ?? 0);
if ($filterSp) {
    $mStmt = $pdo->prepare(
        "SELECT dm.*, sp.name AS sales_name, du.name AS dist_user_name, du.distributor_company AS dist_user_company
         FROM distributor_meetings dm
         LEFT JOIN sales_persons sp ON dm.sales_person_id = sp.id
         LEFT JOIN users du ON dm.distributor_user_id = du.id
         WHERE dm.sales_person_id = ?
         ORDER BY dm.meeting_date DESC, dm.created_at DESC"
    );
    $mStmt->execute([$filterSp]);
} else {
    $mStmt = $pdo->query(
        "SELECT dm.*, sp.name AS sales_name, du.name AS dist_user_name, du.distributor_company AS dist_user_company
         FROM distributor_meetings dm
         LEFT JOIN sales_persons sp ON dm.sales_person_id = sp.id
         LEFT JOIN users du ON dm.distributor_user_id = du.id
         ORDER BY dm.meeting_date DESC, dm.created_at DESC"
    );
}
$meetings = $mStmt ? $mStmt->fetchAll() : [];

// ── Fetch all history indexed by meeting_id ────────────────────────────────────
$historyAll = [];
if (!empty($meetings)) {
    $ids   = implode(',', array_map(fn($m) => intval($m['id']), $meetings));
    $hStmt = $pdo->query(
        "SELECT * FROM distributor_meeting_updates
         WHERE meeting_id IN ($ids)
         ORDER BY meeting_id ASC, updated_at DESC"
    );
    foreach ($hStmt->fetchAll() as $h) {
        $historyAll[$h['meeting_id']][] = $h;
    }
}

// ── Badge helpers ─────────────────────────────────────────────────────────────
function ns_badge_a(string $v): string {
    return match ($v) {
        'POC'             => 'bg-warning text-dark',
        'Proposal'        => 'bg-primary',
        'Closure'         => 'bg-danger',
        'Virtual Meeting' => 'bg-purple text-white',
        default           => 'bg-info text-dark',
    };
}
function mt_badge_a(string $v): string {
    return $v === 'Intro' ? 'bg-primary' : 'bg-info text-dark';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Distributor Tracker | Admin | <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css?v=2">
    <?php require_once '../helpers/user_theme.php'; ?>
    <style>
        .bg-purple { background-color: #7c3aed !important; }
        .table th  { white-space: nowrap; font-size: .8rem; }
        .table td  { font-size: .85rem; vertical-align: middle; }
        .badge     { font-size: .72rem; }
        .yn-yes    { background: #22c55e !important; color: #fff !important; }
        .yn-no     { background: #94a3b8 !important; color: #fff !important; }

        /* Timeline */
        .timeline { position: relative; padding-left: 28px; }
        .timeline::before {
            content: '';
            position: absolute;
            left: 10px; top: 0; bottom: 0;
            width: 2px;
            background: linear-gradient(to bottom, #6366f1, #22c55e);
            opacity: .35;
        }
        .tl-item { position: relative; margin-bottom: 18px; }
        .tl-dot {
            position: absolute;
            left: -24px; top: 4px;
            width: 14px; height: 14px;
            border-radius: 50%;
            background: #6366f1;
            border: 2px solid #fff;
            box-shadow: 0 0 0 2px #6366f1;
        }
        .tl-card {
            background: rgba(99,102,241,.06);
            border: 1px solid rgba(99,102,241,.15);
            border-radius: 10px;
            padding: 10px 14px;
            font-size: .82rem;
        }
        [data-theme="dark"] .tl-card {
            background: rgba(99,102,241,.12);
            border-color: rgba(99,102,241,.25);
        }
        .tl-time { font-size: .72rem; color: #6c757d; }
        .tl-first .tl-dot  { background: #22c55e; box-shadow: 0 0 0 2px #22c55e; }
        .tl-first .tl-card { background: rgba(34,197,94,.08); border-color: rgba(34,197,94,.2); }

        .tracker-hero {
            background: linear-gradient(135deg, rgba(34,197,94,.10), rgba(16,185,129,.08));
            border: 1px solid rgba(34,197,94,.15);
            border-radius: 16px;
        }
        [data-theme="dark"] .tracker-hero {
            background: linear-gradient(135deg, rgba(34,197,94,.15), rgba(16,185,129,.10));
            border-color: rgba(255,255,255,.08);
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
        <a class="nav-link" href="crm_pipeline.php"><i class="bi bi-table"></i> Pipeline</a>
        <a class="nav-link" href="crm_analytics.php"><i class="bi bi-graph-up"></i> Analytics</a>
        <a class="nav-link" href="products.php"><i class="bi bi-box-seam"></i> Products</a>
        <a class="nav-link" href="quotations.php"><i class="bi bi-file-earmark-text"></i> Sales</a>
            <a class="nav-link" href="users.php"><i class="bi bi-people-fill"></i> Users</a>
        <a class="nav-link" href="clients_partners.php"><i class="bi bi-building"></i> Clients &amp; Partners</a>
        <a class="nav-link active" href="distributor_tracker.php"><i class="bi bi-clipboard-data"></i> Distributor Tracker</a>
        <a class="nav-link" href="settings.php"><i class="bi bi-gear"></i> Settings</a>
        <div class="nav-divider"></div>
        <a class="nav-link nav-logout" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
    </nav>
</div>

<div class="main-content">

    <!-- Hero -->
    <div class="card tracker-hero mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="text-muted small">Admin — Full Team View</div>
                    <h2 class="fw-bold mb-1"><i class="bi bi-clipboard-data me-2"></i>Distributor Performance Tracker</h2>
                    <div class="text-muted">All team meetings with full progress history</div>
                </div>
                <div class="d-flex gap-2 align-items-center flex-wrap">
                    <form method="GET" class="d-flex gap-2 align-items-center">
                        <select name="sp" class="form-select form-select-sm" onchange="this.form.submit()" style="min-width:160px;">
                            <option value="">All Sales Persons</option>
                            <?php foreach ($salesPersons as $sp): ?>
                            <option value="<?php echo $sp['id']; ?>" <?php echo $filterSp === intval($sp['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sp['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($filterSp): ?>
                        <a href="distributor_tracker.php" class="btn btn-sm btn-outline-secondary">Reset</a>
                        <?php endif; ?>
                    </form>
                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addMeetingModal">
                        <i class="bi bi-plus-lg"></i> Add Meeting
                    </button>
                </div>
            </div>

            <?php
            $totalAll = count($meetings);
            $doneAll  = count(array_filter($meetings, fn($m) => $m['meeting_done']    === 'Yes'));
            $promAll  = count(array_filter($meetings, fn($m) => $m['promising']       === 'Yes'));
            $caseAll  = count(array_filter($meetings, fn($m) => $m['case_identified'] === 'Yes'));
            ?>
            <div class="row g-3 mt-2">
                <div class="col-6 col-md-3">
                    <div class="text-center p-2 rounded" style="background:rgba(255,255,255,.15);">
                        <div class="fw-bold fs-4"><?php echo $totalAll; ?></div>
                        <div class="small text-muted">Total Meetings</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-center p-2 rounded" style="background:rgba(34,197,94,.12);">
                        <div class="fw-bold fs-4 text-success"><?php echo $doneAll; ?></div>
                        <div class="small text-muted">Done</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-center p-2 rounded" style="background:rgba(99,102,241,.1);">
                        <div class="fw-bold fs-4 text-primary"><?php echo $promAll; ?></div>
                        <div class="small text-muted">Promising</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-center p-2 rounded" style="background:rgba(245,158,11,.1);">
                        <div class="fw-bold fs-4 text-warning"><?php echo $caseAll; ?></div>
                        <div class="small text-muted">Cases Found</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php echo $message; ?>

    <!-- Main Table -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold"><i class="bi bi-table me-2"></i>All Meetings</h5>
            <span class="badge bg-secondary"><?php echo count($meetings); ?> Records</span>
        </div>
        <div class="card-body p-0">
            <?php if (empty($meetings)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-clipboard-data fs-1 mb-3 d-block"></i>
                    <p>No meetings found<?php echo $filterSp ? ' for this sales person' : ''; ?>.</p>
                </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Date</th>
                            <th>Sales Person</th>
                            <th>Distributor</th>
                            <th>Assigned To</th>
                            <th>Partner Name</th>
                            <th>Contact Person</th>
                            <th>Contact No.</th>
                            <th>Email</th>
                            <th>Meeting Done</th>
                            <th>Meeting Type</th>
                            <th>Promising</th>
                            <th>Case Identified</th>
                            <th>Next Steps</th>
                            <th>Case Details</th>
                            <th>History</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($meetings as $i => $m): ?>
                        <?php $histCount = count($historyAll[$m['id']] ?? []); ?>
                        <tr>
                            <td class="text-muted"><?php echo $i + 1; ?></td>
                            <td><?php echo date('d M Y', strtotime($m['meeting_date'])); ?></td>
                            <td>
                                <?php if (!empty($m['sales_name'])): ?>
                                    <span class="badge bg-secondary"><?php echo htmlspecialchars($m['sales_name']); ?></span>
                                <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                            </td>
                            <td class="fw-semibold"><?php echo htmlspecialchars($m['distributor'] ?? '-'); ?></td>
                            <td>
                                <?php if (!empty($m['dist_user_name'])): ?>
                                    <span class="badge bg-warning text-dark" title="<?php echo htmlspecialchars($m['dist_user_company'] ?? ''); ?>">
                                        <i class="bi bi-person-fill me-1"></i><?php echo htmlspecialchars($m['dist_user_name']); ?>
                                    </span>
                                <?php else: ?><span class="text-muted small">—</span><?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($m['partner_name'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($m['contact_person'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($m['contact_no'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($m['email_id'] ?? '-'); ?></td>
                            <td><span class="badge <?php echo $m['meeting_done'] === 'Yes' ? 'yn-yes' : 'yn-no'; ?>"><?php echo $m['meeting_done']; ?></span></td>
                            <td><span class="badge <?php echo mt_badge_a($m['meeting_type']); ?>"><?php echo htmlspecialchars($m['meeting_type']); ?></span></td>
                            <td><span class="badge <?php echo $m['promising'] === 'Yes' ? 'yn-yes' : 'yn-no'; ?>"><?php echo $m['promising']; ?></span></td>
                            <td><span class="badge <?php echo $m['case_identified'] === 'Yes' ? 'yn-yes' : 'yn-no'; ?>"><?php echo $m['case_identified']; ?></span></td>
                            <td><span class="badge <?php echo ns_badge_a($m['next_steps']); ?>"><?php echo htmlspecialchars($m['next_steps']); ?></span></td>
                            <td style="max-width:160px;white-space:normal;">
                                <?php $d = htmlspecialchars($m['case_details'] ?? ''); ?>
                                <?php echo $d ? (strlen($d) > 50 ? '<span title="' . $d . '">' . substr($d,0,50) . '…</span>' : $d) : '-'; ?>
                            </td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-outline-info"
                                    data-bs-toggle="modal" data-bs-target="#updateModal<?php echo $m['id']; ?>">
                                    <i class="bi bi-clock-history"></i>
                                    <?php if ($histCount): ?><span class="badge bg-info ms-1"><?php echo $histCount; ?></span><?php endif; ?>
                                </button>
                            </td>
                            <td>
                                <form method="POST" class="d-inline"
                                    onsubmit="return confirm('Delete this meeting and all its history?');">
                                    <input type="hidden" name="csrf_token"  value="<?php echo $csrf_token; ?>">
                                    <input type="hidden" name="action"      value="delete_meeting">
                                    <input type="hidden" name="meeting_id"  value="<?php echo $m['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div><!-- /main-content -->

<!-- ════════════════════════════════════════════════════════════
     ADD MEETING MODAL
═══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="addMeetingModal" tabindex="-1" aria-labelledby="addMeetingLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-success bg-opacity-10">
                <h5 class="modal-title fw-bold" id="addMeetingLabel"><i class="bi bi-plus-lg me-2 text-success"></i>Add New Meeting</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action"     value="add_meeting">

                    <p class="text-muted small mb-3"><i class="bi bi-info-circle me-1"></i>Fill in all details. Use <strong>Update Progress</strong> later to log daily follow-ups with timestamps.</p>

                    <h6 class="fw-semibold text-muted mb-2 border-bottom pb-1">Contact Information</h6>
                    <div class="row g-3 mb-3">
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Date <span class="text-danger">*</span></label>
                            <input type="date" name="meeting_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Sales Person</label>
                            <select name="sales_person_id" class="form-select">
                                <option value="">— Select —</option>
                                <?php foreach ($salesPersons as $sp): ?>
                                <option value="<?php echo $sp['id']; ?>"><?php echo htmlspecialchars($sp['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Assign to Distributor</label>
                            <select name="distributor_user_id" class="form-select">
                                <option value="">— None —</option>
                                <?php foreach ($distributorUsers as $du): ?>
                                <option value="<?php echo $du['id']; ?>">
                                    <?php echo htmlspecialchars($du['name']); ?>
                                    <?php if ($du['distributor_company']): ?>(<?php echo htmlspecialchars($du['distributor_company']); ?>)<?php endif; ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Distributor</label>
                            <input type="text" name="distributor" class="form-control" placeholder="Distributor name">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Partner Name</label>
                            <input type="text" name="partner_name" class="form-control" placeholder="Partner name" list="partnersList" autocomplete="off">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Customer Name</label>
                            <input type="text" name="customer_name" class="form-control" placeholder="Customer name" list="customersList" autocomplete="off">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Contact Person</label>
                            <input type="text" name="contact_person" class="form-control" placeholder="Name">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Contact No.</label>
                            <input type="text" name="contact_no" class="form-control" placeholder="Phone">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Email ID</label>
                            <input type="email" name="email_id" class="form-control" placeholder="Email">
                        </div>
                    </div>

                    <h6 class="fw-semibold text-muted mb-2 border-bottom pb-1">Meeting Status</h6>
                    <div class="row g-3">
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Meeting Done</label>
                            <select name="meeting_done" class="form-select">
                                <option value="No">No</option>
                                <option value="Yes">Yes</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Meeting Type</label>
                            <select name="meeting_type" class="form-select">
                                <option value="Intro">Intro</option>
                                <option value="Follow up">Follow up</option>
                                <option value="POC">POC</option>
                                <option value="Closure">Closure</option>
                                <option value="Quote submitted">Quote submitted</option>
                                </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Promising</label>
                            <select name="promising" class="form-select">
                                <option value="No">No</option>
                                <option value="Yes">Yes</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Case Identified</label>
                            <select name="case_identified" class="form-select">
                                <option value="No">No</option>
                                <option value="Yes">Yes</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Next Steps</label>
                            <select name="next_steps" class="form-select">
                                <option value="Follow up">Follow up</option>
                                <option value="POC">POC</option>
                                <option value="Proposal">Proposal</option>
                                <option value="Closure">Closure</option>
                                <option value="Virtual Meeting">Virtual Meeting</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Case Details</label>
                            <textarea name="case_details" class="form-control" rows="2" placeholder="Brief description of the case or deal..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-save me-1"></i>Save Meeting</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════
     UPDATE + HISTORY MODALS (one per meeting)
═══════════════════════════════════════════════════════════════ -->
<?php foreach ($meetings as $m):
    $history = $historyAll[$m['id']] ?? [];
?>
<div class="modal fade" id="updateModal<?php echo $m['id']; ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header" style="background:rgba(99,102,241,.08);">
                <div>
                    <h5 class="modal-title fw-bold mb-0">
                        <i class="bi bi-arrow-repeat me-2 text-primary"></i>Update Progress
                    </h5>
                    <small class="text-muted">
                        <?php if (!empty($m['sales_name'])): ?>
                            <span class="badge bg-secondary me-1"><?php echo htmlspecialchars($m['sales_name']); ?></span>
                        <?php endif; ?>
                        <?php echo htmlspecialchars($m['distributor'] ?: 'Meeting'); ?>
                        <?php if ($m['partner_name']): ?>&nbsp;·&nbsp;<?php echo htmlspecialchars($m['partner_name']); ?><?php endif; ?>
                        &nbsp;·&nbsp;<?php echo date('d M Y', strtotime($m['meeting_date'])); ?>
                    </small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body p-0">

                <!-- Update Form -->
                <div class="p-3 border-bottom">
                    <h6 class="fw-semibold mb-3 text-primary"><i class="bi bi-pencil-square me-1"></i>Log Today's Update</h6>
                    <form method="POST">
                        <input type="hidden" name="csrf_token"      value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action"          value="update_meeting">
                        <input type="hidden" name="meeting_id"      value="<?php echo $m['id']; ?>">
                        <input type="hidden" name="sales_person_id" value="<?php echo intval($m['sales_person_id']); ?>">

                        <div class="row g-2 mb-2">
                            <div class="col-12 col-md-6">
                                <label class="form-label small fw-semibold">Assign to Distributor</label>
                                <select name="distributor_user_id" class="form-select form-select-sm">
                                    <option value="">— None —</option>
                                    <?php foreach ($distributorUsers as $du): ?>
                                    <option value="<?php echo $du['id']; ?>" <?php echo intval($m['distributor_user_id'] ?? 0) === intval($du['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($du['name']); ?>
                                        <?php if ($du['distributor_company']): ?>(<?php echo htmlspecialchars($du['distributor_company']); ?>)<?php endif; ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-6 col-md-3">
                                <label class="form-label small fw-semibold">Meeting Done</label>
                                <select name="meeting_done" class="form-select form-select-sm">
                                    <option value="No"  <?php echo $m['meeting_done'] === 'No'  ? 'selected':''; ?>>No</option>
                                    <option value="Yes" <?php echo $m['meeting_done'] === 'Yes' ? 'selected':''; ?>>Yes</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small fw-semibold">Meeting Type</label>
                                <select name="meeting_type" class="form-select form-select-sm">
                                    <option value="Intro"     <?php echo $m['meeting_type'] === 'Intro'     ? 'selected':''; ?>>Intro</option>
                                    <option value="Follow up" <?php echo $m['meeting_type'] === 'Follow up' ? 'selected':''; ?>>Follow up</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small fw-semibold">Promising</label>
                                <select name="promising" class="form-select form-select-sm">
                                    <option value="No"  <?php echo $m['promising'] === 'No'  ? 'selected':''; ?>>No</option>
                                    <option value="Yes" <?php echo $m['promising'] === 'Yes' ? 'selected':''; ?>>Yes</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small fw-semibold">Case Identified</label>
                                <select name="case_identified" class="form-select form-select-sm">
                                    <option value="No"  <?php echo $m['case_identified'] === 'No'  ? 'selected':''; ?>>No</option>
                                    <option value="Yes" <?php echo $m['case_identified'] === 'Yes' ? 'selected':''; ?>>Yes</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small fw-semibold">Next Steps</label>
                                <select name="next_steps" class="form-select form-select-sm">
                                    <?php foreach (['Follow up','POC','Proposal','Closure','Virtual Meeting'] as $ns): ?>
                                    <option value="<?php echo $ns; ?>" <?php echo $m['next_steps'] === $ns ? 'selected':''; ?>><?php echo $ns; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small fw-semibold">Update Note <span class="text-muted fw-normal">(optional)</span></label>
                                <input type="text" name="update_note" class="form-control form-control-sm" placeholder="e.g. Call done, demo scheduled…">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Case Details</label>
                                <textarea name="case_details" class="form-control form-control-sm" rows="2"><?php echo htmlspecialchars($m['case_details'] ?? ''); ?></textarea>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2 mt-1">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-save me-1"></i>Save &amp; Log</button>
                        </div>
                    </form>
                </div>

                <!-- Timeline History -->
                <div class="p-3">
                    <h6 class="fw-semibold mb-3 text-muted">
                        <i class="bi bi-clock-history me-1"></i>Progress History
                        <span class="badge bg-secondary ms-1"><?php echo count($history); ?></span>
                    </h6>

                    <?php if (empty($history)): ?>
                        <p class="text-muted small">No updates logged yet.</p>
                    <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($history as $idx => $h): ?>
                        <div class="tl-item <?php echo $idx === 0 ? 'tl-first' : ''; ?>">
                            <div class="tl-dot"></div>
                            <div class="tl-card">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-1 mb-1">
                                    <div class="d-flex flex-wrap gap-1">
                                        <span class="badge <?php echo $h['meeting_done'] === 'Yes' ? 'yn-yes' : 'yn-no'; ?>">Done: <?php echo $h['meeting_done']; ?></span>
                                        <span class="badge <?php echo mt_badge_a($h['meeting_type']); ?>"><?php echo htmlspecialchars($h['meeting_type']); ?></span>
                                        <span class="badge <?php echo $h['promising'] === 'Yes' ? 'yn-yes' : 'yn-no'; ?>">Promising: <?php echo $h['promising']; ?></span>
                                        <span class="badge <?php echo $h['case_identified'] === 'Yes' ? 'yn-yes' : 'yn-no'; ?>">Case: <?php echo $h['case_identified']; ?></span>
                                        <span class="badge <?php echo ns_badge_a($h['next_steps']); ?>"><?php echo htmlspecialchars($h['next_steps']); ?></span>
                                    </div>
                                    <span class="tl-time">
                                        <?php echo date('d M Y, h:i A', strtotime($h['updated_at'])); ?>
                                        <?php if ($idx === count($history) - 1): ?>
                                            <span class="badge bg-success ms-1">Created</span>
                                        <?php elseif ($idx === 0): ?>
                                            <span class="badge bg-primary ms-1">Latest</span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <?php if (!empty($h['update_note'])): ?>
                                <div class="text-muted small mb-1"><i class="bi bi-chat-left-text me-1"></i><?php echo htmlspecialchars($h['update_note']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($h['case_details'])): ?>
                                <div class="small" style="color:#374151;"><?php echo nl2br(htmlspecialchars($h['case_details'])); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<datalist id="partnersList">
    <?php foreach ($partnerNames as $pn): ?><option value="<?php echo htmlspecialchars($pn); ?>">
    <?php endforeach; ?>
</datalist>
<datalist id="customersList">
    <?php foreach ($customerNames as $cn): ?><option value="<?php echo htmlspecialchars($cn); ?>">
    <?php endforeach; ?>
</datalist>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/theme-toggle.js"></script>
</body>
</html>

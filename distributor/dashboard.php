<?php
require_once '../config/app.php';
require_once '../config/db.php';
require_once '../models/Setting.php';
require_once '../helpers/auth.php';

require_login();
require_distributor();

$settingModel = new Setting($pdo);
$settings     = $settingModel->getSettings();
$csrf_token   = generate_csrf_token();

$userId   = $_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'Distributor';

// ── Fetch distributor_company ─────────────────────────────────────────────────
$uStmt = $pdo->prepare("SELECT distributor_company FROM users WHERE id = ? LIMIT 1");
$uStmt->execute([$userId]);
$uRow      = $uStmt->fetch();
$myCompany = $uRow['distributor_company'] ?? '';

// ── Ensure tables exist ───────────────────────────────────────────────────────
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS distributor_meetings (
        id              INT AUTO_INCREMENT PRIMARY KEY,
        meeting_date    DATE         NOT NULL,
        sales_person_id INT          DEFAULT NULL,
        user_id         INT          DEFAULT NULL,
        distributor_user_id INT      DEFAULT NULL,
        distributor     VARCHAR(255) DEFAULT NULL,
        partner_name    VARCHAR(255) DEFAULT NULL,
        customer_name   VARCHAR(255) DEFAULT NULL,
        contact_person  VARCHAR(255) DEFAULT NULL,
        contact_no      VARCHAR(50)  DEFAULT NULL,
        email_id        VARCHAR(100) DEFAULT NULL,
        meeting_done    ENUM('Yes','No')                                               DEFAULT 'No',
        meeting_type    VARCHAR(30)   DEFAULT 'Intro',
        promising       ENUM('Yes','No')                                               DEFAULT 'No',
        case_identified ENUM('Yes','No')                                               DEFAULT 'No',
        next_steps      ENUM('Follow up','POC','Proposal','Closure','Virtual Meeting')  DEFAULT 'Follow up',
        case_details    TEXT         DEFAULT NULL,
        created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
    )");
} catch (Exception $e) {}
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS distributor_meeting_updates (
        id              INT AUTO_INCREMENT PRIMARY KEY,
        meeting_id      INT          NOT NULL,
        meeting_done    ENUM('Yes','No')                                               DEFAULT 'No',
        meeting_type    VARCHAR(30)   DEFAULT 'Intro',
        promising       ENUM('Yes','No')                                               DEFAULT 'No',
        case_identified ENUM('Yes','No')                                               DEFAULT 'No',
        next_steps      ENUM('Follow up','POC','Proposal','Closure','Virtual Meeting')  DEFAULT 'Follow up',
        case_details    TEXT         DEFAULT NULL,
        update_note     VARCHAR(255) DEFAULT NULL,
        updated_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_mid (meeting_id)
    )");
} catch (Exception $e) {}

// ── Migrations ────────────────────────────────────────────────────────────────
try { $pdo->exec("ALTER TABLE distributor_meetings MODIFY COLUMN meeting_type VARCHAR(30) DEFAULT 'Intro'"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE distributor_meeting_updates MODIFY COLUMN meeting_type VARCHAR(30) DEFAULT 'Intro'"); } catch (Exception $e) {}
$cnCheck = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='distributor_meetings' AND COLUMN_NAME='customer_name'")->fetchColumn();
if (!$cnCheck) { try { $pdo->exec("ALTER TABLE distributor_meetings ADD COLUMN customer_name VARCHAR(255) DEFAULT NULL AFTER partner_name"); } catch (Exception $e) {} }

function d_log_update(PDO $pdo, int $mid, array $d, string $note): void {
    $pdo->prepare("INSERT INTO distributor_meeting_updates
        (meeting_id, meeting_done, meeting_type, promising, case_identified, next_steps, case_details, update_note)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$mid, $d['meeting_done'], $d['meeting_type'], $d['promising'],
                   $d['case_identified'], $d['next_steps'], $d['case_details'], $note]);
}

// ── POST handlers ─────────────────────────────────────────────────────────────
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_meeting') {
    verify_csrf_token($_POST['csrf_token'] ?? '');
    $statusData = [
        'meeting_done'    => clean($_POST['meeting_done']    ?? 'No'),
        'meeting_type'    => clean($_POST['meeting_type']    ?? 'Intro'),
        'promising'       => clean($_POST['promising']       ?? 'No'),
        'case_identified' => clean($_POST['case_identified'] ?? 'No'),
        'next_steps'      => clean($_POST['next_steps']      ?? 'Follow up'),
        'case_details'    => strip_tags(trim($_POST['case_details'] ?? '')),
    ];
    try {
        $pdo->prepare("INSERT INTO distributor_meetings
            (meeting_date, distributor_user_id, distributor, partner_name, customer_name, contact_person, contact_no, email_id,
             meeting_done, meeting_type, promising, case_identified, next_steps, case_details)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([
                clean($_POST['meeting_date']    ?? date('Y-m-d')),
                $userId,
                clean($_POST['distributor']     ?? ''),
                clean($_POST['partner_name']    ?? ''),
                clean($_POST['customer_name']   ?? ''),
                clean($_POST['contact_person']  ?? ''),
                clean($_POST['contact_no']      ?? ''),
                clean($_POST['email_id']        ?? ''),
                $statusData['meeting_done'], $statusData['meeting_type'],
                $statusData['promising'],    $statusData['case_identified'],
                $statusData['next_steps'],   $statusData['case_details'],
            ]);
        $newId = (int) $pdo->lastInsertId();
        d_log_update($pdo, $newId, $statusData, 'Meeting created');
        $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Meeting added! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    } catch (Exception $e) {
        $message = '<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit_meeting') {
    verify_csrf_token($_POST['csrf_token'] ?? '');
    $id = intval($_POST['meeting_id'] ?? 0);
    $chk = $pdo->prepare("SELECT id FROM distributor_meetings WHERE id = ? AND distributor_user_id = ?");
    $chk->execute([$id, $userId]);
    if ($chk->fetch()) {
        try {
            $pdo->prepare("UPDATE distributor_meetings SET
                meeting_date=?, distributor=?, partner_name=?, customer_name=?, contact_person=?, contact_no=?, email_id=?
                WHERE id=?")
                ->execute([
                    clean($_POST['meeting_date']    ?? date('Y-m-d')),
                    clean($_POST['distributor']     ?? ''),
                    clean($_POST['partner_name']    ?? ''),
                    clean($_POST['customer_name']   ?? ''),
                    clean($_POST['contact_person']  ?? ''),
                    clean($_POST['contact_no']      ?? ''),
                    clean($_POST['email_id']        ?? ''),
                    $id
                ]);
            $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Meeting updated! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        } catch (Exception $e) {
            $message = '<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_meeting') {
    verify_csrf_token($_POST['csrf_token'] ?? '');
    $id = intval($_POST['meeting_id'] ?? 0);
    $chk = $pdo->prepare("SELECT id FROM distributor_meetings WHERE id = ? AND distributor_user_id = ?");
    $chk->execute([$id, $userId]);
    if ($chk->fetch()) {
        $statusData = [
            'meeting_done'    => clean($_POST['meeting_done']    ?? 'No'),
            'meeting_type'    => clean($_POST['meeting_type']    ?? 'Intro'),
            'promising'       => clean($_POST['promising']       ?? 'No'),
            'case_identified' => clean($_POST['case_identified'] ?? 'No'),
            'next_steps'      => clean($_POST['next_steps']      ?? 'Follow up'),
            'case_details'    => strip_tags(trim($_POST['case_details'] ?? '')),
        ];
        $note = strip_tags(trim($_POST['update_note'] ?? ''));
        $pdo->prepare("UPDATE distributor_meetings SET
            meeting_done=?, meeting_type=?, promising=?, case_identified=?, next_steps=?, case_details=?
            WHERE id=?")->execute([
            $statusData['meeting_done'], $statusData['meeting_type'],
            $statusData['promising'],    $statusData['case_identified'],
            $statusData['next_steps'],   $statusData['case_details'], $id
        ]);
        d_log_update($pdo, $id, $statusData, $note);
        $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Progress updated &amp; logged! <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_meeting') {
    verify_csrf_token($_POST['csrf_token'] ?? '');
    $id = intval($_POST['meeting_id'] ?? 0);
    $chk = $pdo->prepare("SELECT id FROM distributor_meetings WHERE id = ? AND distributor_user_id = ?");
    $chk->execute([$id, $userId]);
    if ($chk->fetch()) {
        $pdo->prepare("DELETE FROM distributor_meeting_updates WHERE meeting_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM distributor_meetings WHERE id = ?")->execute([$id]);
        $message = '<div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i>Meeting deleted. <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
}

// ── Active section ────────────────────────────────────────────────────────────
$section = $_GET['section'] ?? 'home';

// ── Fetch MY meetings ─────────────────────────────────────────────────────────
$mStmt = $pdo->prepare(
    "SELECT dm.*, sp.name AS sales_name
     FROM distributor_meetings dm
     LEFT JOIN sales_persons sp ON dm.sales_person_id = sp.id
     WHERE dm.distributor_user_id = ?
     ORDER BY dm.meeting_date DESC, dm.created_at DESC"
);
$mStmt->execute([$userId]);
$meetings = $mStmt->fetchAll();

// ── Fetch history ─────────────────────────────────────────────────────────────
$historyAll = [];
if (!empty($meetings)) {
    $ids   = implode(',', array_map(fn($m) => intval($m['id']), $meetings));
    $hStmt = $pdo->query("SELECT * FROM distributor_meeting_updates WHERE meeting_id IN ($ids) ORDER BY meeting_id ASC, updated_at DESC");
    foreach ($hStmt->fetchAll() as $h) {
        $historyAll[$h['meeting_id']][] = $h;
    }
}

// ── Partners from distributor's own meetings ──────────────────────────────────
$pStmt = $pdo->prepare(
    "SELECT DISTINCT partner_name AS name, distributor, contact_person, contact_no, email_id,
            COUNT(*) AS meeting_count,
            SUM(meeting_done='Yes') AS done_count,
            SUM(promising='Yes') AS promising_count,
            SUM(case_identified='Yes') AS case_count,
            MAX(meeting_date) AS last_meeting
     FROM distributor_meetings
     WHERE distributor_user_id = ? AND partner_name IS NOT NULL AND partner_name != ''
     GROUP BY partner_name, distributor, contact_person, contact_no, email_id
     ORDER BY last_meeting DESC"
);
$pStmt->execute([$userId]);
$partners = $pStmt->fetchAll();

// ── Customers from distributor's own meetings ─────────────────────────────────
$cStmt = $pdo->prepare(
    "SELECT DISTINCT customer_name AS name, distributor, contact_person, contact_no, email_id,
            COUNT(*) AS meeting_count,
            SUM(meeting_done='Yes') AS done_count,
            SUM(promising='Yes') AS promising_count,
            SUM(case_identified='Yes') AS case_count,
            MAX(meeting_date) AS last_meeting
     FROM distributor_meetings
     WHERE distributor_user_id = ? AND customer_name IS NOT NULL AND customer_name != ''
     GROUP BY customer_name, distributor, contact_person, contact_no, email_id
     ORDER BY last_meeting DESC"
);
$cStmt->execute([$userId]);
$customers = $cStmt->fetchAll();

// ── For datalist autocomplete (global tables) ─────────────────────────────────
$partnersAC  = [];
$customersAC = [];
try { $partnersAC  = $pdo->query("SELECT name FROM partners  ORDER BY name ASC")->fetchAll(PDO::FETCH_COLUMN); } catch (Exception $e) {}
try { $customersAC = $pdo->query("SELECT name FROM customers ORDER BY name ASC")->fetchAll(PDO::FETCH_COLUMN); } catch (Exception $e) {}
// Also add names from own meetings for autocomplete
foreach ($partners  as $p) { if ($p['name']) $partnersAC[]  = $p['name']; }
foreach ($customers as $c) { if ($c['name']) $customersAC[] = $c['name']; }
$partnersAC  = array_unique($partnersAC);
$customersAC = array_unique($customersAC);

// ── Stats ─────────────────────────────────────────────────────────────────────
$totalM = count($meetings);
$doneM  = count(array_filter($meetings, fn($m) => $m['meeting_done']    === 'Yes'));
$promM  = count(array_filter($meetings, fn($m) => $m['promising']       === 'Yes'));
$caseM  = count(array_filter($meetings, fn($m) => $m['case_identified'] === 'Yes'));

// ── Meeting type breakdown ────────────────────────────────────────────────────
$typeCount = [];
foreach ($meetings as $m) {
    $t = $m['meeting_type'] ?? 'Intro';
    $typeCount[$t] = ($typeCount[$t] ?? 0) + 1;
}

// ── Next steps breakdown ──────────────────────────────────────────────────────
$nsCount = [];
foreach ($meetings as $m) {
    $ns = $m['next_steps'] ?? 'Follow up';
    $nsCount[$ns] = ($nsCount[$ns] ?? 0) + 1;
}

// ── Recent 5 meetings ────────────────────────────────────────────────────────
$recentMeetings = array_slice($meetings, 0, 5);

// ── Recent 6 updates across all meetings ────────────────────────────────────
$recentUpdates = [];
if (!empty($meetings)) {
    $ids = implode(',', array_map(fn($m) => intval($m['id']), $meetings));
    $ruStmt = $pdo->query("SELECT u.*, m.distributor, m.partner_name FROM distributor_meeting_updates u
        JOIN distributor_meetings m ON u.meeting_id = m.id
        WHERE u.meeting_id IN ($ids) ORDER BY u.updated_at DESC LIMIT 6");
    $recentUpdates = $ruStmt->fetchAll();
}

// ── Badge helpers ─────────────────────────────────────────────────────────────
function d_ns_badge(string $v): string {
    return match ($v) {
        'POC'             => 'bg-warning text-dark',
        'Proposal'        => 'bg-primary',
        'Closure'         => 'bg-danger',
        'Virtual Meeting' => 'bg-purple text-white',
        default           => 'bg-info text-dark',
    };
}
function d_mt_badge(string $v): string { return $v === 'Intro' ? 'bg-primary' : 'bg-info text-dark'; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Distributor Portal | <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css?v=3">
    <?php require_once '../helpers/user_theme.php'; ?>
    <style>
        .bg-purple { background-color: #7c3aed !important; }

        /* ── HERO ── */
        .dist-hero {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 50%, #92400e 100%);
            border: none; border-radius: 18px; color: #fff;
            box-shadow: 0 20px 60px rgba(245,158,11,.35);
            position: relative; overflow: hidden;
        }
        .dist-hero::before {
            content:''; position:absolute; top:-60px; right:-60px;
            width:250px; height:250px; background:rgba(255,255,255,.08); border-radius:50%;
        }
        .dist-hero::after {
            content:''; position:absolute; bottom:-80px; left:-40px;
            width:200px; height:200px; background:rgba(255,255,255,.06); border-radius:50%;
        }
        [data-theme="dark"] .dist-hero { background: linear-gradient(135deg, #92400e 0%, #78350f 50%, #451a03 100%); box-shadow:0 20px 60px rgba(245,158,11,.45); }

        /* ── KPI CARDS ── */
        .kpi-card {
            border:none !important; border-radius:16px !important; padding:20px !important;
            position:relative; overflow:hidden;
            transition:transform .25s ease, box-shadow .25s ease; cursor:pointer;
        }
        .kpi-card:hover { transform:translateY(-5px); box-shadow:0 16px 40px rgba(0,0,0,.18) !important; }
        .kpi-card::after {
            content:''; position:absolute; bottom:-20px; right:-20px;
            width:90px; height:90px; background:rgba(255,255,255,.12); border-radius:50%;
        }
        .kpi-card .kpi-icon { width:48px; height:48px; border-radius:12px; display:flex; align-items:center; justify-content:center; background:rgba(255,255,255,.2); font-size:22px; flex-shrink:0; }
        .kpi-card .kpi-label { font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.6px; opacity:.85; margin-bottom:4px; }
        .kpi-card .kpi-value { font-size:1.6rem; font-weight:800; line-height:1; letter-spacing:-1px; }
        .kpi-card .kpi-trend { font-size:.72rem; opacity:.8; margin-top:6px; }
        .kpi-amber  { background:linear-gradient(135deg,#f59e0b,#d97706); color:#fff; box-shadow:0 8px 24px rgba(245,158,11,.4); }
        .kpi-green  { background:linear-gradient(135deg,#10b981,#059669); color:#fff; box-shadow:0 8px 24px rgba(16,185,129,.4); }
        .kpi-purple { background:linear-gradient(135deg,#8b5cf6,#6d28d9); color:#fff; box-shadow:0 8px 24px rgba(139,92,246,.4); }
        .kpi-blue   { background:linear-gradient(135deg,#3b82f6,#1d4ed8); color:#fff; box-shadow:0 8px 24px rgba(59,130,246,.4); }

        /* ── SECTION TITLE ── */
        .section-title { font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:1px; color:#f59e0b; margin-bottom:12px; display:flex; align-items:center; gap:6px; }
        .section-title::after { content:''; flex:1; height:1px; background:linear-gradient(to right, rgba(245,158,11,.3), transparent); }
        [data-theme="dark"] .section-title { color:#fde68a; }

        /* ── QUICK ACTIONS ── */
        .quick-btn { border-radius:10px !important; font-size:.82rem !important; padding:.45rem 1rem !important; font-weight:600 !important; display:flex; align-items:center; gap:6px; }

        /* ── PROGRESS BAR ── */
        .type-bar { height:8px; border-radius:999px; background:#e9ecef; overflow:hidden; }
        .type-bar-fill { height:100%; border-radius:999px; transition:width .6s ease; }
        [data-theme="dark"] .type-bar { background:rgba(255,255,255,.1); }

        /* ── RECENT ACTIVITY ── */
        .activity-dot { width:10px; height:10px; border-radius:50%; flex-shrink:0; margin-top:4px; }

        /* ── TABLE ── */
        .table th { white-space:nowrap; font-size:.78rem; text-transform:uppercase; letter-spacing:.3px; font-weight:700; }
        .table td { font-size:.83rem; vertical-align:middle; }
        .badge { font-size:.72rem; }
        .yn-yes { background:#22c55e !important; color:#fff !important; }
        .yn-no  { background:#94a3b8 !important; color:#fff !important; }

        /* ── TIMELINE ── */
        .timeline { position:relative; padding-left:28px; }
        .timeline::before { content:''; position:absolute; left:10px; top:0; bottom:0; width:2px; background:linear-gradient(to bottom,#f59e0b,#22c55e); opacity:.4; }
        .tl-item { position:relative; margin-bottom:16px; }
        .tl-dot { position:absolute; left:-24px; top:4px; width:14px; height:14px; border-radius:50%; background:#f59e0b; border:2px solid #fff; box-shadow:0 0 0 2px #f59e0b; }
        .tl-card { background:rgba(245,158,11,.07); border:1px solid rgba(245,158,11,.2); border-radius:10px; padding:10px 14px; font-size:.82rem; }
        [data-theme="dark"] .tl-card { background:rgba(245,158,11,.12); border-color:rgba(245,158,11,.25); }
        .tl-first .tl-dot  { background:#22c55e; box-shadow:0 0 0 2px #22c55e; }
        .tl-first .tl-card { background:rgba(34,197,94,.08); border-color:rgba(34,197,94,.2); }
        .tl-time { font-size:.72rem; color:#6c757d; }

        /* ── PULSE ── */
        .pulse { animation: pulse-anim 2s ease-in-out infinite; }
        @keyframes pulse-anim { 0%,100%{opacity:1;transform:scale(1);} 50%{opacity:.6;transform:scale(1.3);} }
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
        <a class="nav-link <?php echo $section === 'home'      ? 'active' : ''; ?>" href="dashboard.php?section=home">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
        <a class="nav-link <?php echo $section === 'meetings'  ? 'active' : ''; ?>" href="dashboard.php?section=meetings">
            <i class="bi bi-clipboard-data"></i> My Meetings
        </a>
        <a class="nav-link <?php echo $section === 'partners'  ? 'active' : ''; ?>" href="dashboard.php?section=partners">
            <i class="bi bi-building"></i> Partners
        </a>
        <a class="nav-link <?php echo $section === 'customers' ? 'active' : ''; ?>" href="dashboard.php?section=customers">
            <i class="bi bi-people"></i> Customers
        </a>
        <div class="nav-divider"></div>
        <a class="nav-link nav-logout" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
    </nav>
</div>

<div class="main-content">

    <?php echo $message; ?>

    <!-- ══════════════ HOME / DASHBOARD ══════════════ -->
    <?php if ($section === 'home'): ?>

    <!-- Hero -->
    <div class="card dist-hero mb-4 p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="d-flex align-items-center justify-content-center rounded-circle"
                    style="width:64px;height:64px;background:rgba(255,255,255,.18);border:2px solid rgba(255,255,255,.35);flex-shrink:0;">
                    <i class="bi bi-shop-window" style="font-size:28px;color:#fff;"></i>
                </div>
                <div>
                    <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:rgba(255,255,255,.7);margin-bottom:4px;">Distributor Portal</div>
                    <h2 class="fw-bold mb-1" style="color:#fff;font-size:1.4rem;line-height:1.15;">
                        Welcome, <span style="color:#fde68a;"><?php echo htmlspecialchars($userName); ?></span>!
                    </h2>
                    <?php if ($myCompany): ?>
                    <p style="color:rgba(255,255,255,.75);font-size:.82rem;margin:0;"><i class="bi bi-building me-1"></i><?php echo htmlspecialchars($myCompany); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="text-end">
                <div id="live-datetime" style="font-size:.95rem;font-weight:700;color:#fff;line-height:1.25;"><?php echo date('D, d M Y h:i:s A'); ?></div>
                <div class="d-flex align-items-center justify-content-end mt-1 gap-1">
                    <span class="rounded-circle pulse" style="width:7px;height:7px;background:#22c55e;display:inline-block;flex-shrink:0;"></span>
                    <span style="font-size:.65rem;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:rgba(255,255,255,.75);">Live</span>
                </div>
            </div>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="section-title"><i class="bi bi-grid-3x3-gap-fill"></i> Overview</div>
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <a href="dashboard.php?section=meetings" class="text-decoration-none">
                <div class="card kpi-card kpi-amber h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="kpi-label">Total Meetings</div>
                            <div class="kpi-value"><?php echo $totalM; ?></div>
                            <div class="kpi-trend"><i class="bi bi-clipboard-data me-1"></i>All logged</div>
                        </div>
                        <div class="kpi-icon"><i class="bi bi-clipboard-data-fill"></i></div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <div class="card kpi-card kpi-green h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Meetings Done</div>
                        <div class="kpi-value"><?php echo $doneM; ?></div>
                        <div class="kpi-trend"><i class="bi bi-check-circle me-1"></i><?php echo $totalM ? round($doneM/$totalM*100) : 0; ?>% completion</div>
                    </div>
                    <div class="kpi-icon"><i class="bi bi-check-circle-fill"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card kpi-card kpi-purple h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Promising</div>
                        <div class="kpi-value"><?php echo $promM; ?></div>
                        <div class="kpi-trend"><i class="bi bi-star me-1"></i>High potential</div>
                    </div>
                    <div class="kpi-icon"><i class="bi bi-star-fill"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card kpi-card kpi-blue h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="kpi-label">Cases Identified</div>
                        <div class="kpi-value"><?php echo $caseM; ?></div>
                        <div class="kpi-trend"><i class="bi bi-briefcase me-1"></i>Active deals</div>
                    </div>
                    <div class="kpi-icon"><i class="bi bi-briefcase-fill"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="section-title"><i class="bi bi-lightning-charge-fill"></i> Quick Actions</div>
    <div class="d-flex flex-wrap gap-3 mb-4">
        <button class="btn quick-btn text-white shadow-sm" data-bs-toggle="modal" data-bs-target="#addMeetingModal"
            style="background:linear-gradient(135deg,#f59e0b,#d97706);">
            <i class="bi bi-plus-circle-fill"></i> Add Meeting
        </button>
        <a href="dashboard.php?section=meetings" class="btn quick-btn text-white shadow-sm"
            style="background:linear-gradient(135deg,#3b82f6,#1d4ed8);">
            <i class="bi bi-clipboard-data-fill"></i> My Meetings
        </a>
        <a href="dashboard.php?section=partners" class="btn quick-btn text-white shadow-sm"
            style="background:linear-gradient(135deg,#10b981,#059669);">
            <i class="bi bi-building"></i> Partners
        </a>
        <a href="dashboard.php?section=customers" class="btn quick-btn text-white shadow-sm"
            style="background:linear-gradient(135deg,#8b5cf6,#6d28d9);">
            <i class="bi bi-people-fill"></i> Customers
        </a>
    </div>

    <div class="row g-4 mb-4">
        <!-- Meeting Type Breakdown -->
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header border-0 bg-transparent pt-3 pb-0 px-3">
                    <div class="fw-bold"><i class="bi bi-pie-chart-fill text-warning me-2"></i>Meeting Type Breakdown</div>
                </div>
                <div class="card-body">
                    <?php
                    $typeColors = ['Intro'=>'#6366f1','Follow up'=>'#f59e0b','POC'=>'#10b981','Closure'=>'#ef4444','Quote submitted'=>'#8b5cf6'];
                    $allTypes = ['Intro','Follow up','POC','Closure','Quote submitted'];
                    if (empty($meetings)): ?>
                    <div class="text-center text-muted py-3"><i class="bi bi-pie-chart fs-1 d-block mb-2 opacity-30"></i>No meetings yet</div>
                    <?php else:
                    foreach ($allTypes as $t):
                        $cnt = $typeCount[$t] ?? 0;
                        $pct = $totalM ? round($cnt/$totalM*100) : 0;
                        $color = $typeColors[$t] ?? '#94a3b8';
                    ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="small fw-semibold"><?php echo $t; ?></span>
                            <span class="small text-muted"><?php echo $cnt; ?> &nbsp;<span class="text-muted">(<?php echo $pct; ?>%)</span></span>
                        </div>
                        <div class="type-bar">
                            <div class="type-bar-fill" style="width:<?php echo $pct; ?>%;background:<?php echo $color; ?>;"></div>
                        </div>
                    </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>

        <!-- Next Steps Pipeline -->
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header border-0 bg-transparent pt-3 pb-0 px-3">
                    <div class="fw-bold"><i class="bi bi-kanban-fill text-primary me-2"></i>Next Steps Pipeline</div>
                </div>
                <div class="card-body">
                    <?php
                    $nsColors = ['Follow up'=>'#06b6d4','POC'=>'#f59e0b','Proposal'=>'#6366f1','Closure'=>'#ef4444','Virtual Meeting'=>'#8b5cf6'];
                    $allNS = ['Follow up','POC','Proposal','Closure','Virtual Meeting'];
                    if (empty($meetings)): ?>
                    <div class="text-center text-muted py-3"><i class="bi bi-kanban fs-1 d-block mb-2 opacity-30"></i>No meetings yet</div>
                    <?php else:
                    foreach ($allNS as $ns):
                        $cnt = $nsCount[$ns] ?? 0;
                        $pct = $totalM ? round($cnt/$totalM*100) : 0;
                        $color = $nsColors[$ns] ?? '#94a3b8';
                    ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="small fw-semibold"><?php echo $ns; ?></span>
                            <span class="small text-muted"><?php echo $cnt; ?> &nbsp;<span class="text-muted">(<?php echo $pct; ?>%)</span></span>
                        </div>
                        <div class="type-bar">
                            <div class="type-bar-fill" style="width:<?php echo $pct; ?>%;background:<?php echo $color; ?>;"></div>
                        </div>
                    </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Recent Meetings -->
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header border-0 bg-transparent d-flex justify-content-between align-items-center pt-3 pb-0 px-3">
                    <div class="fw-bold"><i class="bi bi-clock-history text-warning me-2"></i>Recent Meetings</div>
                    <a href="dashboard.php?section=meetings" class="btn btn-sm btn-outline-warning">View All</a>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($recentMeetings)): ?>
                    <div class="text-center text-muted py-4"><i class="bi bi-clipboard-data fs-2 d-block mb-2 opacity-30"></i><small>No meetings yet.</small></div>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" style="font-size:.82rem;">
                            <thead class="table-light">
                                <tr>
                                    <th class="px-3">Date</th>
                                    <th>Partner / Customer</th>
                                    <th>Type</th>
                                    <th>Status</th>
                                    <th>Next</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recentMeetings as $m): ?>
                            <tr>
                                <td class="px-3 text-muted"><?php echo date('d M', strtotime($m['meeting_date'])); ?></td>
                                <td>
                                    <div class="fw-semibold"><?php echo htmlspecialchars($m['partner_name'] ?: ($m['distributor'] ?: '-')); ?></div>
                                    <?php if ($m['customer_name']): ?><small class="text-muted"><?php echo htmlspecialchars($m['customer_name']); ?></small><?php endif; ?>
                                </td>
                                <td><span class="badge <?php echo d_mt_badge($m['meeting_type']); ?>"><?php echo htmlspecialchars($m['meeting_type']); ?></span></td>
                                <td>
                                    <span class="badge <?php echo $m['meeting_done']==='Yes'?'yn-yes':'yn-no'; ?>">
                                        <?php echo $m['meeting_done']==='Yes'?'Done':'Pending'; ?>
                                    </span>
                                </td>
                                <td><span class="badge <?php echo d_ns_badge($m['next_steps']); ?>"><?php echo htmlspecialchars($m['next_steps']); ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header border-0 bg-transparent pt-3 pb-0 px-3">
                    <div class="fw-bold"><i class="bi bi-activity text-success me-2"></i>Recent Activity</div>
                </div>
                <div class="card-body">
                    <?php if (empty($recentUpdates)): ?>
                    <div class="text-center text-muted py-3"><i class="bi bi-activity fs-2 d-block mb-2 opacity-30"></i><small>No updates logged yet.</small></div>
                    <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($recentUpdates as $u): ?>
                        <div class="d-flex gap-2">
                            <div class="activity-dot" style="background:<?php echo $u['meeting_done']==='Yes'?'#22c55e':'#f59e0b'; ?>;margin-top:4px;"></div>
                            <div style="font-size:.8rem;">
                                <div class="fw-semibold"><?php echo htmlspecialchars($u['distributor'] ?: ($u['partner_name'] ?: 'Meeting #'.$u['meeting_id'])); ?></div>
                                <?php if (!empty($u['update_note'])): ?>
                                <div class="text-muted"><?php echo htmlspecialchars($u['update_note']); ?></div>
                                <?php endif; ?>
                                <div class="d-flex gap-1 mt-1 flex-wrap">
                                    <span class="badge <?php echo $u['meeting_done']==='Yes'?'yn-yes':'yn-no'; ?>" style="font-size:.65rem;">Done: <?php echo $u['meeting_done']; ?></span>
                                    <span class="badge bg-secondary" style="font-size:.65rem;"><?php echo htmlspecialchars($u['next_steps']); ?></span>
                                </div>
                                <div class="text-muted" style="font-size:.7rem;margin-top:2px;"><i class="bi bi-clock me-1"></i><?php echo date('d M, h:i A', strtotime($u['updated_at'])); ?></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════════ MY MEETINGS ══════════════ -->
    <?php elseif ($section === 'meetings'): ?>

    <!-- Compact hero for sub-pages -->
    <div class="card dist-hero mb-4 p-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div class="small opacity-75">Distributor Portal</div>
                <h2 class="fw-bold mb-0 fs-5"><i class="bi bi-clipboard-data me-2"></i><?php echo htmlspecialchars($userName); ?></h2>
                <?php if ($myCompany): ?><div class="opacity-75 small"><?php echo htmlspecialchars($myCompany); ?></div><?php endif; ?>
            </div>
            <div class="d-flex gap-3 text-center">
                <div><div class="fw-bold fs-5"><?php echo $totalM; ?></div><div class="small opacity-75">Meetings</div></div>
                <div><div class="fw-bold fs-5" style="color:#86efac;"><?php echo $doneM; ?></div><div class="small opacity-75">Done</div></div>
                <div><div class="fw-bold fs-5" style="color:#fde68a;"><?php echo $promM; ?></div><div class="small opacity-75">Promising</div></div>
                <div><div class="fw-bold fs-5" style="color:#fde68a;"><?php echo $caseM; ?></div><div class="small opacity-75">Cases</div></div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold"><i class="bi bi-clipboard-data me-2"></i>My Meetings</h5>
            <div class="d-flex gap-2 align-items-center">
                <span class="badge bg-secondary"><?php echo count($meetings); ?></span>
                <button type="button" class="btn btn-warning btn-sm text-white" data-bs-toggle="modal" data-bs-target="#addMeetingModal">
                    <i class="bi bi-plus-lg me-1"></i>Add Meeting
                </button>
            </div>
        </div>
        <div class="card-body p-0">
            <?php if (empty($meetings)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-clipboard-data fs-1 mb-3 d-block"></i>
                    <p>No meetings yet.<br><small>Click <strong>Add Meeting</strong> to log your first meeting.</small></p>
                </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th><th>Date</th><th>Distributor</th><th>Partner</th><th>Customer</th>
                            <th>Contact Person</th><th>Contact No.</th><th>Email</th>
                            <th>Meeting Done</th><th>Type</th><th>Promising</th><th>Case</th>
                            <th>Next Steps</th><th>Case Details</th><th>History</th><th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($meetings as $i => $m): ?>
                        <?php $histCount = count($historyAll[$m['id']] ?? []); ?>
                        <tr>
                            <td class="text-muted"><?php echo $i + 1; ?></td>
                            <td><?php echo date('d M Y', strtotime($m['meeting_date'])); ?></td>
                            <td class="fw-semibold"><?php echo htmlspecialchars($m['distributor'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($m['partner_name'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($m['customer_name'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($m['contact_person'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($m['contact_no'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($m['email_id'] ?? '-'); ?></td>
                            <td><span class="badge <?php echo $m['meeting_done']==='Yes'?'yn-yes':'yn-no'; ?>"><?php echo $m['meeting_done']; ?></span></td>
                            <td><span class="badge <?php echo d_mt_badge($m['meeting_type']); ?>"><?php echo htmlspecialchars($m['meeting_type']); ?></span></td>
                            <td><span class="badge <?php echo $m['promising']==='Yes'?'yn-yes':'yn-no'; ?>"><?php echo $m['promising']; ?></span></td>
                            <td><span class="badge <?php echo $m['case_identified']==='Yes'?'yn-yes':'yn-no'; ?>"><?php echo $m['case_identified']; ?></span></td>
                            <td><span class="badge <?php echo d_ns_badge($m['next_steps']); ?>"><?php echo htmlspecialchars($m['next_steps']); ?></span></td>
                            <td style="max-width:150px;white-space:normal;">
                                <?php $d = htmlspecialchars($m['case_details'] ?? ''); ?>
                                <?php echo $d ? (strlen($d) > 45 ? '<span title="'.$d.'">'.substr($d,0,45).'…</span>' : $d) : '-'; ?>
                            </td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-outline-warning"
                                    data-bs-toggle="modal" data-bs-target="#historyModal<?php echo $m['id']; ?>" title="View History">
                                    <i class="bi bi-clock-history"></i>
                                    <?php if ($histCount): ?><span class="badge bg-warning text-dark ms-1"><?php echo $histCount; ?></span><?php endif; ?>
                                </button>
                            </td>
                            <td>
                                <div class="d-flex gap-1">
                                    <button type="button" class="btn btn-sm btn-warning text-white"
                                        data-bs-toggle="modal" data-bs-target="#updateModal<?php echo $m['id']; ?>" title="Update Progress">
                                        <i class="bi bi-arrow-repeat"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary"
                                        data-bs-toggle="modal" data-bs-target="#editModal<?php echo $m['id']; ?>" title="Edit Details">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Delete this meeting and all its history?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                        <input type="hidden" name="action"     value="delete_meeting">
                                        <input type="hidden" name="meeting_id" value="<?php echo $m['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ── Per-meeting Modals ── -->
    <?php foreach ($meetings as $m):
        $history = $historyAll[$m['id']] ?? [];
    ?>

    <!-- Edit Modal -->
    <div class="modal fade" id="editModal<?php echo $m['id']; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header" style="background:rgba(59,130,246,.08);">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil me-2 text-primary"></i>Edit Meeting Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action"     value="edit_meeting">
                        <input type="hidden" name="meeting_id" value="<?php echo $m['id']; ?>">
                        <div class="row g-3">
                            <div class="col-md-2"><label class="form-label fw-semibold">Date</label>
                                <input type="date" name="meeting_date" class="form-control" value="<?php echo htmlspecialchars($m['meeting_date']); ?>" required></div>
                            <div class="col-md-2"><label class="form-label fw-semibold">Distributor</label>
                                <input type="text" name="distributor" class="form-control" value="<?php echo htmlspecialchars($m['distributor'] ?? ''); ?>"></div>
                            <div class="col-md-2"><label class="form-label fw-semibold">Partner Name</label>
                                <input type="text" name="partner_name" class="form-control" list="partnersList" autocomplete="off" value="<?php echo htmlspecialchars($m['partner_name'] ?? ''); ?>"></div>
                            <div class="col-md-2"><label class="form-label fw-semibold">Customer Name</label>
                                <input type="text" name="customer_name" class="form-control" list="customersList" autocomplete="off" value="<?php echo htmlspecialchars($m['customer_name'] ?? ''); ?>"></div>
                            <div class="col-md-2"><label class="form-label fw-semibold">Contact Person</label>
                                <input type="text" name="contact_person" class="form-control" value="<?php echo htmlspecialchars($m['contact_person'] ?? ''); ?>"></div>
                            <div class="col-md-2"><label class="form-label fw-semibold">Contact No.</label>
                                <input type="text" name="contact_no" class="form-control" value="<?php echo htmlspecialchars($m['contact_no'] ?? ''); ?>"></div>
                            <div class="col-md-4"><label class="form-label fw-semibold">Email ID</label>
                                <input type="email" name="email_id" class="form-control" value="<?php echo htmlspecialchars($m['email_id'] ?? ''); ?>"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Update Progress Modal -->
    <div class="modal fade" id="updateModal<?php echo $m['id']; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header" style="background:rgba(245,158,11,.1);">
                    <div>
                        <h5 class="modal-title fw-bold mb-0"><i class="bi bi-arrow-repeat me-2 text-warning"></i>Update Progress</h5>
                        <small class="text-muted">
                            <?php echo htmlspecialchars($m['distributor'] ?: 'Meeting'); ?>
                            <?php if ($m['partner_name']): ?>&nbsp;·&nbsp;<?php echo htmlspecialchars($m['partner_name']); ?><?php endif; ?>
                            &nbsp;·&nbsp;<?php echo date('d M Y', strtotime($m['meeting_date'])); ?>
                        </small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action"     value="update_meeting">
                        <input type="hidden" name="meeting_id" value="<?php echo $m['id']; ?>">
                        <div class="p-3 mb-3 rounded" style="background:rgba(245,158,11,.06);border:1px solid rgba(245,158,11,.15);">
                            <div class="small text-muted fw-semibold mb-2">Current Status</div>
                            <div class="d-flex flex-wrap gap-1">
                                <span class="badge <?php echo $m['meeting_done']==='Yes'?'yn-yes':'yn-no'; ?>">Done: <?php echo $m['meeting_done']; ?></span>
                                <span class="badge <?php echo d_mt_badge($m['meeting_type']); ?>"><?php echo htmlspecialchars($m['meeting_type']); ?></span>
                                <span class="badge <?php echo $m['promising']==='Yes'?'yn-yes':'yn-no'; ?>">Promising: <?php echo $m['promising']; ?></span>
                                <span class="badge <?php echo $m['case_identified']==='Yes'?'yn-yes':'yn-no'; ?>">Case: <?php echo $m['case_identified']; ?></span>
                                <span class="badge <?php echo d_ns_badge($m['next_steps']); ?>"><?php echo htmlspecialchars($m['next_steps']); ?></span>
                            </div>
                        </div>
                        <h6 class="fw-semibold mb-3 text-warning"><i class="bi bi-pencil-square me-1"></i>Log Today's Update</h6>
                        <div class="row g-3">
                            <div class="col-6 col-md-4"><label class="form-label fw-semibold">Meeting Done</label>
                                <select name="meeting_done" class="form-select">
                                    <option value="No"  <?php echo $m['meeting_done']==='No' ?'selected':'';?>>No</option>
                                    <option value="Yes" <?php echo $m['meeting_done']==='Yes'?'selected':'';?>>Yes</option>
                                </select></div>
                            <div class="col-6 col-md-4"><label class="form-label fw-semibold">Meeting Type</label>
                                <select name="meeting_type" class="form-select">
                                    <?php foreach (['Intro','Follow up','POC','Closure','Quote submitted'] as $mt): ?>
                                    <option value="<?php echo $mt;?>" <?php echo $m['meeting_type']===$mt?'selected':'';?>><?php echo $mt;?></option>
                                    <?php endforeach; ?>
                                </select></div>
                            <div class="col-6 col-md-4"><label class="form-label fw-semibold">Promising</label>
                                <select name="promising" class="form-select">
                                    <option value="No"  <?php echo $m['promising']==='No' ?'selected':'';?>>No</option>
                                    <option value="Yes" <?php echo $m['promising']==='Yes'?'selected':'';?>>Yes</option>
                                </select></div>
                            <div class="col-6 col-md-4"><label class="form-label fw-semibold">Case Identified</label>
                                <select name="case_identified" class="form-select">
                                    <option value="No"  <?php echo $m['case_identified']==='No' ?'selected':'';?>>No</option>
                                    <option value="Yes" <?php echo $m['case_identified']==='Yes'?'selected':'';?>>Yes</option>
                                </select></div>
                            <div class="col-12 col-md-8"><label class="form-label fw-semibold">Next Steps</label>
                                <select name="next_steps" class="form-select">
                                    <?php foreach (['Follow up','POC','Proposal','Closure','Virtual Meeting'] as $ns): ?>
                                    <option value="<?php echo $ns;?>" <?php echo $m['next_steps']===$ns?'selected':'';?>><?php echo $ns;?></option>
                                    <?php endforeach; ?>
                                </select></div>
                            <div class="col-12"><label class="form-label fw-semibold">Update Note <span class="text-muted fw-normal small">(optional)</span></label>
                                <input type="text" name="update_note" class="form-control" placeholder="e.g. Call done, demo scheduled…"></div>
                            <div class="col-12"><label class="form-label fw-semibold">Case Details</label>
                                <textarea name="case_details" class="form-control" rows="3"><?php echo htmlspecialchars($m['case_details'] ?? ''); ?></textarea></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning text-white"><i class="bi bi-save me-1"></i>Save &amp; Log Update</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- History Modal -->
    <div class="modal fade" id="historyModal<?php echo $m['id']; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header" style="background:rgba(245,158,11,.08);">
                    <div>
                        <h5 class="modal-title fw-bold mb-0"><i class="bi bi-clock-history me-2 text-warning"></i>Progress History</h5>
                        <small class="text-muted">
                            <?php echo htmlspecialchars($m['distributor'] ?: 'Meeting'); ?>
                            <?php if ($m['partner_name']): ?>&nbsp;·&nbsp;<?php echo htmlspecialchars($m['partner_name']); ?><?php endif; ?>
                            &nbsp;·&nbsp;<?php echo date('d M Y', strtotime($m['meeting_date'])); ?>
                            &nbsp;<span class="badge bg-secondary"><?php echo count($history); ?> entries</span>
                        </small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php if (empty($history)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="bi bi-clock-history fs-2 d-block mb-2"></i>
                            <p>No updates logged yet.</p>
                        </div>
                    <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($history as $idx => $h): ?>
                        <div class="tl-item <?php echo $idx === 0 ? 'tl-first' : ''; ?>">
                            <div class="tl-dot"></div>
                            <div class="tl-card">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                    <div class="d-flex flex-wrap gap-1">
                                        <span class="badge <?php echo $h['meeting_done']==='Yes'?'yn-yes':'yn-no'; ?>"><i class="bi bi-check-circle me-1"></i>Done: <?php echo $h['meeting_done']; ?></span>
                                        <span class="badge <?php echo d_mt_badge($h['meeting_type']); ?>"><i class="bi bi-diagram-3 me-1"></i><?php echo htmlspecialchars($h['meeting_type']); ?></span>
                                        <span class="badge <?php echo $h['promising']==='Yes'?'yn-yes':'yn-no'; ?>"><i class="bi bi-star me-1"></i>Promising: <?php echo $h['promising']; ?></span>
                                        <span class="badge <?php echo $h['case_identified']==='Yes'?'yn-yes':'yn-no'; ?>"><i class="bi bi-briefcase me-1"></i>Case: <?php echo $h['case_identified']; ?></span>
                                        <span class="badge <?php echo d_ns_badge($h['next_steps']); ?>"><i class="bi bi-arrow-right-circle me-1"></i><?php echo htmlspecialchars($h['next_steps']); ?></span>
                                    </div>
                                    <div class="text-end">
                                        <div class="tl-time"><i class="bi bi-calendar3 me-1"></i><?php echo date('d M Y', strtotime($h['updated_at'])); ?></div>
                                        <div class="tl-time"><i class="bi bi-clock me-1"></i><?php echo date('h:i A', strtotime($h['updated_at'])); ?></div>
                                        <?php if ($idx === count($history) - 1): ?><span class="badge bg-success mt-1">Initial Entry</span>
                                        <?php elseif ($idx === 0): ?><span class="badge bg-warning text-dark mt-1">Latest</span><?php endif; ?>
                                    </div>
                                </div>
                                <?php if (!empty($h['update_note'])): ?>
                                <div class="p-2 rounded mb-1" style="background:rgba(0,0,0,.04);">
                                    <i class="bi bi-chat-left-quote me-1 text-warning"></i>
                                    <span class="fw-semibold small"><?php echo htmlspecialchars($h['update_note']); ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($h['case_details'])): ?>
                                <div class="small mt-1" style="color:#4b5563;line-height:1.6;">
                                    <i class="bi bi-file-text me-1"></i><?php echo nl2br(htmlspecialchars($h['case_details'])); ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-warning text-white" data-bs-dismiss="modal"
                        onclick="setTimeout(()=>new bootstrap.Modal(document.getElementById('updateModal<?php echo $m['id'];?>')).show(),200)">
                        <i class="bi bi-arrow-repeat me-1"></i>Log New Update
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    <!-- ══════════════ PARTNERS ══════════════ -->
    <?php elseif ($section === 'partners'): ?>

    <div class="card dist-hero mb-4 p-3">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <div class="small opacity-75">Distributor Portal</div>
                <h2 class="fw-bold mb-0 fs-5"><i class="bi bi-building me-2"></i>My Partners</h2>
                <div class="small opacity-75 mt-1">Partners from your meetings</div>
            </div>
            <span class="badge bg-warning text-dark fs-6"><?php echo count($partners); ?> Partners</span>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <?php if (empty($partners)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-building fs-1 d-block mb-2 opacity-30"></i>
                    <p>No partners yet.<br><small>Add a meeting with a Partner Name to see them here.</small></p>
                </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th><th>Partner Name</th><th>Distributor</th>
                            <th>Contact Person</th><th>Contact No.</th><th>Email</th>
                            <th class="text-center">Meetings</th><th class="text-center">Done</th>
                            <th class="text-center">Promising</th><th class="text-center">Cases</th>
                            <th>Last Meeting</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($partners as $i => $p): ?>
                        <tr>
                            <td class="text-muted"><?php echo $i + 1; ?></td>
                            <td class="fw-semibold"><i class="bi bi-building text-warning me-1"></i><?php echo htmlspecialchars($p['name']); ?></td>
                            <td><?php echo htmlspecialchars($p['distributor'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($p['contact_person'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($p['contact_no'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($p['email_id'] ?? '-'); ?></td>
                            <td class="text-center"><span class="badge bg-secondary"><?php echo $p['meeting_count']; ?></span></td>
                            <td class="text-center"><span class="badge yn-yes"><?php echo $p['done_count']; ?></span></td>
                            <td class="text-center"><span class="badge bg-purple"><?php echo $p['promising_count']; ?></span></td>
                            <td class="text-center"><span class="badge bg-primary"><?php echo $p['case_count']; ?></span></td>
                            <td class="text-muted"><?php echo date('d M Y', strtotime($p['last_meeting'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ══════════════ CUSTOMERS ══════════════ -->
    <?php elseif ($section === 'customers'): ?>

    <div class="card dist-hero mb-4 p-3">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <div class="small opacity-75">Distributor Portal</div>
                <h2 class="fw-bold mb-0 fs-5"><i class="bi bi-people me-2"></i>My Customers</h2>
                <div class="small opacity-75 mt-1">Customers from your meetings</div>
            </div>
            <span class="badge bg-warning text-dark fs-6"><?php echo count($customers); ?> Customers</span>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <?php if (empty($customers)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-people fs-1 d-block mb-2 opacity-30"></i>
                    <p>No customers yet.<br><small>Add a meeting with a Customer Name to see them here.</small></p>
                </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th><th>Customer Name</th><th>Distributor</th>
                            <th>Contact Person</th><th>Contact No.</th><th>Email</th>
                            <th class="text-center">Meetings</th><th class="text-center">Done</th>
                            <th class="text-center">Promising</th><th class="text-center">Cases</th>
                            <th>Last Meeting</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($customers as $i => $c): ?>
                        <tr>
                            <td class="text-muted"><?php echo $i + 1; ?></td>
                            <td class="fw-semibold"><i class="bi bi-person-circle text-warning me-1"></i><?php echo htmlspecialchars($c['name']); ?></td>
                            <td><?php echo htmlspecialchars($c['distributor'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($c['contact_person'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($c['contact_no'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($c['email_id'] ?? '-'); ?></td>
                            <td class="text-center"><span class="badge bg-secondary"><?php echo $c['meeting_count']; ?></span></td>
                            <td class="text-center"><span class="badge yn-yes"><?php echo $c['done_count']; ?></span></td>
                            <td class="text-center"><span class="badge bg-purple"><?php echo $c['promising_count']; ?></span></td>
                            <td class="text-center"><span class="badge bg-primary"><?php echo $c['case_count']; ?></span></td>
                            <td class="text-muted"><?php echo date('d M Y', strtotime($c['last_meeting'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

</div><!-- /main-content -->

<!-- ══ ADD MEETING MODAL (global — available from any section) ══════════════ -->
<div class="modal fade" id="addMeetingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header" style="background:rgba(245,158,11,.1);">
                <h5 class="modal-title fw-bold"><i class="bi bi-plus-lg me-2 text-warning"></i>Add New Meeting</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action"     value="add_meeting">

                    <h6 class="fw-semibold text-muted mb-2 border-bottom pb-1">Contact Information</h6>
                    <div class="row g-3 mb-3">
                        <div class="col-md-2"><label class="form-label fw-semibold">Date <span class="text-danger">*</span></label>
                            <input type="date" name="meeting_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Distributor</label>
                            <input type="text" name="distributor" class="form-control" placeholder="Distributor name"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Partner Name</label>
                            <input type="text" name="partner_name" class="form-control" list="partnersList" autocomplete="off" placeholder="Partner name"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Customer Name</label>
                            <input type="text" name="customer_name" class="form-control" list="customersList" autocomplete="off" placeholder="Customer name"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Contact Person</label>
                            <input type="text" name="contact_person" class="form-control" placeholder="Name"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Contact No.</label>
                            <input type="text" name="contact_no" class="form-control" placeholder="Phone"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Email ID</label>
                            <input type="email" name="email_id" class="form-control" placeholder="Email"></div>
                    </div>

                    <h6 class="fw-semibold text-muted mb-2 border-bottom pb-1">Meeting Status</h6>
                    <div class="row g-3">
                        <div class="col-md-2"><label class="form-label fw-semibold">Meeting Done</label>
                            <select name="meeting_done" class="form-select">
                                <option value="No">No</option><option value="Yes">Yes</option>
                            </select></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Meeting Type</label>
                            <select name="meeting_type" class="form-select">
                                <option value="Intro">Intro</option><option value="Follow up">Follow up</option>
                                <option value="POC">POC</option><option value="Closure">Closure</option>
                                <option value="Quote submitted">Quote submitted</option>
                            </select></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Promising</label>
                            <select name="promising" class="form-select">
                                <option value="No">No</option><option value="Yes">Yes</option>
                            </select></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Case Identified</label>
                            <select name="case_identified" class="form-select">
                                <option value="No">No</option><option value="Yes">Yes</option>
                            </select></div>
                        <div class="col-md-4"><label class="form-label fw-semibold">Next Steps</label>
                            <select name="next_steps" class="form-select">
                                <option value="Follow up">Follow up</option><option value="POC">POC</option>
                                <option value="Proposal">Proposal</option><option value="Closure">Closure</option>
                                <option value="Virtual Meeting">Virtual Meeting</option>
                            </select></div>
                        <div class="col-12"><label class="form-label fw-semibold">Case Details</label>
                            <textarea name="case_details" class="form-control" rows="2" placeholder="Brief description of the case or deal…"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning text-white"><i class="bi bi-save me-1"></i>Save Meeting</button>
                </div>
            </form>
        </div>
    </div>
</div>

<datalist id="partnersList">
    <?php foreach ($partnersAC as $n): ?><option value="<?php echo htmlspecialchars($n); ?>">
    <?php endforeach; ?>
</datalist>
<datalist id="customersList">
    <?php foreach ($customersAC as $n): ?><option value="<?php echo htmlspecialchars($n); ?>">
    <?php endforeach; ?>
</datalist>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/theme-toggle.js"></script>
<script>
// Live clock
(function () {
    const el = document.getElementById('live-datetime');
    if (!el) return;
    function pad(n) { return String(n).padStart(2, '0'); }
    function tick() {
        const now = new Date();
        const days = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
        const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        let h = now.getHours(), ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        el.textContent = days[now.getDay()] + ', ' + pad(now.getDate()) + ' ' + months[now.getMonth()] + ' ' + now.getFullYear()
            + ' ' + pad(h) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds()) + ' ' + ampm;
    }
    tick(); setInterval(tick, 1000);
})();
</script>
</body>
</html>

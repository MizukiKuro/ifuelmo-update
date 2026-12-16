<?php
session_start();
require_once __DIR__ . '/BackEnd/config.php';
require_once __DIR__ . '/BackEnd/config/database.php';

// Protect the page (allow ?logout=1 to clear session cleanly even if token expired)
if (isset($_GET['logout'])) {
    if (!empty($_SESSION['user_id'])) {
        release_user_session_lock($pdo, (int)$_SESSION['user_id']);
    }
    $_SESSION = [];
    session_destroy();
    header('Location: index.php');
    exit;
}

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: index.php');
    exit;
}

// CSRF token for admin CRUD actions
if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
}

$currency = '₱';
try {
    $c = $pdo->query("SELECT value FROM settings WHERE key_name='currency_symbol'")->fetchColumn();
    if ($c) $currency = $c;
} catch (Throwable $e) {}

$adminName = $_SESSION['user_name'] ?? 'Admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - iFuelMo</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@500;600&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/FrontEnd/assets/css/style.css') ?: 1 ?>">
    <link rel="stylesheet" href="assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/FrontEnd/assets/css/admin.css') ?: 1 ?>">
    <style>
        /* ============================================================
           ADMIN PANEL — Inline styles
           ============================================================ */
        .menu-section { margin-bottom: 14px; }
        .menu-section-label { display: block; font-size: 10px; letter-spacing: 1px; text-transform: uppercase; color: var(--text-muted); padding: 8px 16px 4px; font-weight: 600; }
        .menu-badge { background: #ef4444; color: #fff; font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 10px; margin-left: auto; }
        .menu-item.logout-item { color: #ef4444; margin-top: 20px; }

        .top-header-right { display: flex; align-items: center; gap: 12px; }
        .top-user { font-size: 13px; font-weight: 600; color: var(--accent-green); }
        .notif-btn { position: relative; }

        .page-header-row { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
        
        .btn-sm { padding: 10px 14px; font-size: 13px; width: auto; display: inline-flex; align-items: center; gap: 6px; }
        .btn-ghost { background: transparent; border: 1px solid var(--border-light); color: var(--text-main); padding: 10px 14px; border-radius: var(--radius-btn); cursor: pointer; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; }
        .btn-ghost:hover { background: rgba(255,255,255,0.05); }

        @media (max-width: 600px) {
            .page-header-row > div:last-child { width: 100%; display: flex; flex-direction: column; gap: 10px; }
            .page-header-row > div:last-child select, .page-header-row > div:last-child button { width: 100%; justify-content: center; }
            .input-inline { width: 100% !important; }
        }

        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; }
        .stat-card { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--radius-card); padding: 16px; display: flex; align-items: center; gap: 12px; box-shadow: var(--shadow); }
        .stat-icon { width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0; }
        .stat-icon.green { background: rgba(31,168,85,0.15); color: #1fa855; }
        .stat-icon.blue { background: rgba(59,130,246,0.15); color: #3b82f6; }
        .stat-icon.purple { background: rgba(59,130,246,0.14); color: #60a5fa; }
        .stat-icon.yellow { background: rgba(229,160,13,0.15); color: #e5a00d; }
        .stat-icon.red { background: rgba(229,72,77,0.15); color: #e5484d; }
        .stat-card strong { display: block; font-size: 22px; font-weight: 700; line-height: 1; font-family: var(--font-mono); font-variant-numeric: tabular-nums; }
        .stat-card span { font-size: 11px; color: var(--text-muted); margin-top: 4px; display: block; }

        .table-scroll { overflow-x: auto; }
        .admin-table { width: 100%; border-collapse: collapse; font-size: 13px; margin-top: 12px; }
        .admin-table th { text-align: left; padding: 10px; background: var(--bg-input); color: var(--text-muted); font-weight: 600; text-transform: uppercase; font-size: 10px; letter-spacing: 0.5px; border-bottom: 1px solid var(--border-light); white-space: nowrap; }
        .admin-table td { padding: 12px 10px; border-bottom: 1px solid var(--border-light); vertical-align: middle; }
        .admin-table tr:hover { background: rgba(255,255,255,0.02); }
        .admin-table .empty-state { text-align: center; padding: 30px; color: var(--text-muted); }

        .badge { display: inline-block; padding: 3px 8px; border-radius: 6px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
        .badge-active { background: rgba(34,197,94,0.15); color: #22c55e; }
        .badge-inactive { background: rgba(139,146,165,0.15); color: var(--text-muted); }
        .badge-archived { background: rgba(139,146,165,0.15); color: var(--text-muted); }
        .badge-pending { background: rgba(234,179,8,0.15); color: #eab308; }
        .badge-approved { background: rgba(34,197,94,0.15); color: #22c55e; }
        .badge-declined { background: rgba(239,68,68,0.15); color: #ef4444; }
        
        .actions-cell { display: flex; gap: 6px; flex-wrap: wrap; }
        .btn-icon { background: var(--bg-input); border: 1px solid var(--border-light); color: var(--text-main); width: 32px; height: 32px; border-radius: 6px; cursor: pointer; font-size: 12px; display: inline-flex; align-items: center; justify-content: center; transition: 0.2s; }
        .btn-icon:hover { background: var(--bg-card); }
        .btn-icon.edit:hover { color: var(--accent-green); border-color: var(--accent-green); }
        .btn-icon.delete:hover { color: #ef4444; border-color: #ef4444; }
        .btn-icon.price:hover { color: #3b82f6; border-color: #3b82f6; }

        .filters-row { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
        .input-inline { background: var(--bg-input); border: 1px solid var(--border-light); color: var(--text-main); padding: 10px 12px; border-radius: 8px; font-size: 13px; font-family: inherit; outline: none; box-sizing: border-box; }
        .input-inline:focus { border-color: var(--accent-green); }

        .map-admin-wrapper { position: relative; height: 400px; border-radius: var(--radius-card); overflow: hidden; margin-bottom: 20px; background: #1a1e2d; }
        #adminStationMap { width: 100%; height: 100% !important; z-index: 1; }
        .leaflet-container { background: #1a1e2d !important; }
        
        .map-helper-text { position: absolute; bottom: 10px; left: 10px; background: rgba(24,28,39,0.9); color: var(--text-main); padding: 8px 12px; border-radius: 8px; font-size: 11px; z-index: 400; max-width: 280px; line-height: 1.4; pointer-events: none; }
        .map-helper-text i { color: var(--accent-green); margin-right: 4px; }

        .tab-row { display: flex; gap: 8px; margin-bottom: 16px; flex-wrap: wrap; }
        .tab { background: var(--bg-input); border: 1px solid var(--border-light); color: var(--text-muted); padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; transition: 0.2s; }
        .tab:hover { background: rgba(255,255,255,0.05); }
        .tab.active { background: var(--accent-green); color: #000; border-color: var(--accent-green); }

        .requests-list { display: flex; flex-direction: column; gap: 10px; }
        .request-card { background: var(--bg-input); border: 1px solid var(--border-light); border-radius: 10px; padding: 14px; display: flex; flex-direction: column; gap: 8px; }
        .request-card .req-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap; }
        .request-card .req-head strong { font-size: 14px; }
        .request-card .req-meta { font-size: 11px; color: var(--text-muted); }
        .request-card .req-body { display: flex; gap: 20px; flex-wrap: wrap; font-size: 13px; }
        .request-card .req-price { font-weight: 700; color: #3b82f6; }
        .request-card .req-price.suggested { color: var(--accent-green); }
        .request-card .req-actions { display: flex; gap: 8px; margin-top: 4px; }
        .request-card .req-comment { font-size: 12px; color: var(--text-muted); font-style: italic; margin-top: 4px; }

        .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.72); z-index: 20000; display: flex; align-items: center; justify-content: center; padding: 20px; opacity: 1; transition: opacity 0.2s ease; }
        .modal-overlay.hidden { opacity: 0; pointer-events: none; }
        .modal-card { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--radius-card); padding: 24px; width: 100%; max-width: 420px; box-shadow: var(--shadow-float); text-align: left; max-height: 90vh; overflow-y: auto; }
        .modal-lg { max-width: 560px; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; }
        .modal-header h3 { font-size: 18px; color: var(--text-main); }
        .modal-close { background: none; border: none; color: var(--text-muted); font-size: 24px; cursor: pointer; line-height: 1; padding: 0; }
        
        .form-grid { display: flex; flex-direction: column; gap: 12px; }
        .form-grid label { display: block; font-size: 12px; color: var(--text-muted); margin-bottom: 4px; font-weight: 600; }
        .form-grid input, .form-grid select, .form-grid textarea { width: 100%; background: var(--bg-input); border: 1px solid var(--border-light); color: var(--text-main); padding: 10px 12px; border-radius: 8px; font-size: 13px; font-family: inherit; outline: none; box-sizing: border-box; }
        .form-grid input:focus, .form-grid select:focus, .form-grid textarea:focus { border-color: var(--accent-green); }
        .form-grid .form-col-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        @media (max-width: 480px) { .form-grid .form-col-2 { grid-template-columns: 1fr; } }
        
        .form-help { font-size: 11px; color: var(--text-muted); display: flex; align-items: center; gap: 6px; padding: 6px 0; border-top: 1px solid var(--border-light); margin-top: 4px; padding-top: 10px; }
        .form-help i { color: var(--accent-green); }
        .form-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 8px; padding-top: 12px; border-top: 1px solid var(--border-light); }

        .activity-feed { font-size: 13px; }
        .activity-feed .activity-item { display: flex; gap: 12px; padding: 10px 0; border-bottom: 1px solid var(--border-light); }
        .activity-feed .activity-item:last-child { border-bottom: none; }
        .activity-feed .activity-icon { width: 28px; height: 28px; border-radius: 8px; background: var(--bg-input); display: flex; align-items: center; justify-content: center; font-size: 12px; color: var(--accent-green); flex-shrink: 0; }
        .activity-feed .activity-body { flex: 1; }
        .activity-feed .activity-body strong { font-size: 12px; display: block; }
        .activity-feed .activity-body span { font-size: 11px; color: var(--text-muted); }

        .toast { position: fixed; bottom: 24px; left: 50%; transform: translateX(-50%) translateY(100px); background: var(--bg-card); border: 1px solid var(--border-light); color: var(--text-main); padding: 12px 20px; border-radius: 10px; font-size: 13px; font-weight: 600; box-shadow: 0 10px 30px rgba(0,0,0,0.5); z-index: 99999; opacity: 0; transition: all 0.3s ease; pointer-events: none; max-width: 90vw; }
        .toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }
        .toast.success { border-color: var(--accent-green); color: var(--accent-green); }
        .toast.error { border-color: #ef4444; color: #ef4444; }

        .spinner { border: 4px solid rgba(255,255,255,0.1); border-top: 4px solid var(--accent-green); border-radius: 50%; width: 40px; height: 40px; animation: spin 1s linear infinite; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        #scanLoading { display: none !important; }
        #scanLoading:not(.hidden) { display: flex !important; }


        /* ============================================================
           ADMIN PRICE FORECAST MANAGEMENT
           ============================================================ */
        .forecast-admin-intro { display:flex; align-items:center; gap:14px; margin-bottom:16px; }
        .forecast-admin-icon { width:46px; height:46px; min-width:46px; display:flex; align-items:center; justify-content:center; border-radius:12px; background:rgba(34,197,94,.13); color:var(--accent-green); font-size:19px; }
        .forecast-admin-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; }
        .forecast-admin-card { display:flex; flex-direction:column; gap:10px; }
        .forecast-admin-card-head { display:flex; align-items:center; gap:11px; margin-bottom:4px; }
        .forecast-admin-card-head h3 { margin:0; }
        .forecast-admin-card label { display:block; font-size:12px; font-weight:600; color:var(--text-muted); }
        .forecast-admin-card input[type="number"], .forecast-admin-card input[type="date"], .forecast-admin-card select { width:100%; min-height:42px; box-sizing:border-box; padding:10px 12px; border:1px solid var(--border-light); border-radius:8px; background:var(--bg-input); color:var(--text-main); font:inherit; }
        .forecast-admin-card input:focus, .forecast-admin-card select:focus { outline:none; border-color:var(--accent-green); }
        .forecast-admin-card input:disabled { opacity:.55; cursor:not-allowed; }
        .forecast-admin-toggle { display:flex; align-items:center; gap:9px; padding:11px; border-radius:8px; background:var(--bg-input); color:var(--text-main); font-size:12px; }
        .forecast-admin-toggle input { width:17px; height:17px; accent-color:var(--accent-green); }
        .forecast-admin-actions { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px; margin-top:16px; }
        .forecast-admin-actions button { width:auto; }
        .forecast-admin-message { display:none; padding:12px 14px; margin:0 0 15px; border-radius:9px; font-size:13px; }
        .forecast-admin-message.show { display:block; }
        .forecast-admin-message.success { color:#22c55e; background:rgba(34,197,94,.12); border:1px solid rgba(34,197,94,.28); }
        .forecast-admin-message.error { color:#ef4444; background:rgba(239,68,68,.12); border:1px solid rgba(239,68,68,.28); }
        @media (max-width:900px) { .forecast-admin-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
        @media (max-width:600px) { .forecast-admin-grid { grid-template-columns:1fr; } .forecast-admin-actions { align-items:stretch; flex-direction:column; } .forecast-admin-actions button { width:100%; justify-content:center; } }
    </style>
</head>
<body class="logged-in">

<input type="hidden" id="csrfToken" value="<?= htmlspecialchars($_SESSION['admin_csrf']) ?>">
<input type="hidden" id="currencySymbol" value="<?= htmlspecialchars($currency) ?>">
<script> window.ADMIN_CSRF = <?= json_encode($_SESSION['admin_csrf']) ?>; window.CSRF_USER = window.ADMIN_CSRF; </script>

<div id="mainApp" class="app-container active">
    <aside id="sideMenu" class="side-menu admin-sidebar">
        <div class="menu-header"><div class="brand-logo"><img src="assets/imgs/iFuelMo_logo.png" alt="Logo" onerror="this.style.display='none'"><div class="brand-text"><h2>ADMIN</h2><span>IFUEL-MO</span></div></div></div>
        <nav class="menu-links">
            <div class="menu-section"><span class="menu-section-label">Overview</span><button class="menu-item active" data-target="pageDashboard"><i class="fa-solid fa-border-all"></i> Dashboard</button></div>
            <div class="menu-section"><span class="menu-section-label">Management</span><button class="menu-item" data-target="pageAccounts"><i class="fa-solid fa-users"></i> Account Management</button><button class="menu-item" data-target="pageDevices"><i class="fa-solid fa-microchip"></i> IoT Devices</button></div>
            <div class="menu-section"><span class="menu-section-label">Gas Stations</span><button class="menu-item" data-target="pageStations"><i class="fa-solid fa-gas-pump"></i> Station Management</button><button class="menu-item" data-target="pagePrices"><i class="fa-solid fa-tags"></i> Fuel Prices</button><button class="menu-item" data-target="pageRequests"><i class="fa-solid fa-inbox"></i> Price Requests<span id="pendingBadge" class="menu-badge" style="display:none;">0</span></button><button class="menu-item" data-target="pageForecast"><i class="fa-solid fa-chart-line"></i> Price Forecast</button></div>
            <div class="menu-section"><span class="menu-section-label">System</span><button class="menu-item" data-target="pageReports"><i class="fa-solid fa-file-invoice"></i> Reports</button><button class="menu-item" data-target="pageSettings"><i class="fa-solid fa-gear"></i> Settings</button></div>
            <a href="?logout=1" class="menu-item logout-item"><i class="fa-solid fa-sign-out-alt"></i> Logout</a>
        </nav>
    </aside>
    <div id="menuOverlay" class="menu-overlay"></div>

    <header class="top-header">
        <button id="menuToggle" class="icon-btn"><i class="fa-solid fa-bars"></i></button>
        <div class="top-header-right">
            <button class="icon-btn notif-btn" id="userNotifBtn" title="Notifications"><i class="fa-regular fa-bell"></i><span class="notif-dot" id="userNotifDot" style="display:none;"></span></button>
            <span class="top-user"><?= htmlspecialchars($adminName) ?></span>
        </div>
    </header>

    <!-- PAGES -->
    <div id="pageDashboard" class="page active">
        <div class="page-content">
            <h1 class="greeting">Dashboard Overview</h1>
            <div class="stats-grid">
                <div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-users"></i></div><div><strong id="kpiUsers">–</strong><span>Registered Users</span></div></div>
                <div class="stat-card"><div class="stat-icon blue"><i class="fa-solid fa-gas-pump"></i></div><div><strong id="kpiStations">–</strong><span>Gas Stations</span></div></div>
                <div class="stat-card"><div class="stat-icon purple"><i class="fa-solid fa-microchip"></i></div><div><strong id="kpiDevices">–</strong><span>Active IoT Devices</span></div></div>
                <div class="stat-card"><div class="stat-icon yellow"><i class="fa-solid fa-clock"></i></div><div><strong id="kpiPending">–</strong><span>Pending Requests</span></div></div>
                <div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-check"></i></div><div><strong id="kpiApproved">–</strong><span>Approved Requests</span></div></div>
                <div class="stat-card"><div class="stat-icon red"><i class="fa-solid fa-xmark"></i></div><div><strong id="kpiDeclined">–</strong><span>Declined Requests</span></div></div>
            </div>
            <div class="main-card" style="margin-top:20px;"><h3 class="card-title">7-Day Activity</h3><canvas id="activityChart" height="110"></canvas></div>
            <div class="main-card"><h3 class="card-title">Recent Activity</h3><div id="recentActivity" class="activity-feed"><p class="empty-state">Loading…</p></div></div>
        </div>
    </div>

    <div id="pageAccounts" class="page">
        <div class="page-content">
            <div class="page-header-row"><div><h1 class="greeting">Account Management</h1><p class="subtext">Manage user accounts</p></div><button class="btn-primary-green btn-sm" onclick="UserCRUD.openCreate()"><i class="fa-solid fa-plus"></i> Add User</button></div>
            <div class="main-card"><div class="filters-row"><input type="text" id="userSearchInput" class="input-inline" placeholder="Search by name or email…"><select id="userRoleFilter" class="input-inline"><option value="">All roles</option><option value="user">User</option><option value="admin">Admin</option></select></div>
            <div class="table-scroll"><table class="admin-table"><thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Joined</th><th>Actions</th></tr></thead><tbody id="usersTableBody"><tr><td colspan="6" class="empty-state">Loading…</td></tr></tbody></table></div></div>
        </div>
    </div>

    <div id="pageDevices" class="page">
        <div class="page-content">
            <div class="page-header-row"><div><h1 class="greeting">IoT Devices</h1><p class="subtext">Manage ESP32 devices</p></div><button class="btn-primary-green btn-sm" onclick="Admin.openProvision()"><i class="fa-solid fa-plus"></i> Provision Device</button></div>
            <div class="main-card"><div class="filters-row"><input type="text" id="deviceSearchInput" class="input-inline" placeholder="Search…"><select id="deviceStatusFilter" class="input-inline"><option value="all">All statuses</option><option value="unclaimed">Unclaimed</option><option value="registered">Registered</option></select></div>
            <div class="table-scroll"><table class="admin-table"><thead><tr><th>Device ID</th><th>Status</th><th>Owner</th><th>Station</th><th>Last Seen</th><th>Actions</th></tr></thead><tbody id="devicesTableBody"><tr><td colspan="6" class="empty-state">Loading…</td></tr></tbody></table></div><div id="devicesPager" class="pager"></div></div>
        </div>
    </div>

    <div id="pageStations" class="page">
        <div class="page-content">
            <div class="page-header-row">
                <div><h1 class="greeting">Gas Station Management</h1><p class="subtext">Scan nearby stations, save them, and set fuel prices</p></div>
                <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                    <button class="btn-ghost btn-sm" onclick="Admin.locateMe()" id="locateMeBtn">
                        <i class="fa-solid fa-location-crosshairs"></i> Locate Me
                    </button>
                    <select id="scanRadiusSelect" class="input-inline" style="width:auto; margin:0;">
                        <option value="3000">Within 3 km</option>
                        <option value="5000" selected>Within 5 km</option>
                        <option value="10000">Within 10 km</option>
                        <option value="50000">Within 50 km</option>
                        <option value="100000">Within 100 km</option>
                    </select>
                    <button class="btn-ghost btn-sm" onclick="Admin.scanMapCenter()"><i class="fa-solid fa-satellite-dish"></i> Scan Map Area</button>
                    <button class="btn-primary-green btn-sm" onclick="Admin.openStationModal()"><i class="fa-solid fa-plus"></i> Add Manually</button>
                </div>
            </div>
            <div class="main-card">
                <div class="map-admin-wrapper">
                    <div id="adminStationMap"></div>
                    <div class="map-helper-text"><i class="fa-solid fa-circle-info"></i> Move the map, choose a range, and click <b>Scan Map Area</b>.</div>
                </div>
            </div>
            
            <div class="main-card">
                <div class="filters-row"><input type="text" id="stationSearchAdmin" class="input-inline" placeholder="Search…"><select id="stationStatusFilter" class="input-inline"><option value="all">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
                <div class="table-scroll"><table class="admin-table"><thead><tr><th>Name</th><th>Brand</th><th>Address</th><th>Prices</th><th>Status</th><th>Actions</th></tr></thead><tbody id="stationsTable"><tr><td colspan="6" class="empty-state">Loading…</td></tr></tbody></table></div><div id="stationsPager" class="pager"></div>
            </div>
        </div>
    </div>

        <div id="pagePrices" class="page">
        <div class="page-content">
            <h1 class="greeting">Fuel Price Management</h1>

            <div class="main-card" style="margin-bottom:18px;">
                <style>
                    .hybrid-toolbar { display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end; margin-bottom:12px; padding:12px; border-radius:10px; background:rgba(148,163,184,0.08); border:1px solid var(--border-light, rgba(148,163,184,0.22)); }
                    .hybrid-field { display:flex; flex-direction:column; gap:4px; min-width:145px; flex:1; }
                    .hybrid-field label { font-size:0.75rem; font-weight:700; color:var(--text-muted, #64748b); text-transform:uppercase; letter-spacing:0.03em; }
                    .hybrid-tabs { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:12px; }
                    .hybrid-tab-btn { padding:7px 14px; border-radius:8px; border:1px solid var(--border-light, rgba(148,163,184,0.3)); background:transparent; color:var(--text-main, inherit); cursor:pointer; font-size:0.84rem; font-weight:600; transition:all .15s; }
                    .hybrid-tab-btn.active { background:#2563eb; color:#fff; border-color:#2563eb; }
                    .hybrid-brand-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(290px, 1fr)); gap:12px; margin-bottom:14px; }
                    .hybrid-brand-card { border:1px solid var(--border-light, rgba(148,163,184,0.25)); border-radius:10px; padding:12px; background:var(--bg-card, rgba(255,255,255,0.03)); }
                    .hybrid-brand-head { display:flex; justify-content:space-between; align-items:flex-start; gap:8px; margin-bottom:8px; }
                    .hybrid-brand-inputs { display:grid; grid-template-columns:repeat(2, minmax(0,1fr)); gap:8px; }
                    .hybrid-mini-field { display:flex; flex-direction:column; gap:3px; font-size:0.76rem; }
                    .hybrid-mini-field span { color:var(--text-muted,#64748b); display:flex; justify-content:space-between; gap:4px; }
                    .hybrid-num { width:100%; padding:5px 7px; border-radius:6px; border:1px solid var(--border-light, rgba(148,163,184,0.35)); background:var(--bg-input, rgba(15,23,42,0.04)); color:inherit; font-weight:600; font-size:0.85rem; }
                    .hybrid-pill { display:inline-flex; align-items:center; gap:4px; padding:2px 8px; border-radius:999px; font-size:0.72rem; font-weight:600; background:rgba(37,99,235,0.12); color:#3b82f6; }
                    .hybrid-pill.warn { background:rgba(245,158,11,0.16); color:#d97706; }
                    .hybrid-pill.partial { background:rgba(59,130,246,0.14); color:#2563eb; }
                    .hybrid-pill.ok { background:rgba(16,185,129,0.14); color:#10b981; }
                    .hybrid-branch-cell { display:flex; flex-direction:column; gap:3px; min-width:92px; }
                    .hybrid-branch-sub { font-size:0.72rem; color:var(--text-muted,#64748b); }
                    .hybrid-num.is-locked { background:rgba(245,158,11,0.08); border-color:rgba(245,158,11,0.45); color:var(--text-muted,#94a3b8); }
                    .hybrid-check { width:18px; height:18px; accent-color:#2563eb; cursor:pointer; vertical-align:middle; }
                    .hybrid-selection-bar { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; padding:12px 14px; margin-bottom:10px; border-radius:10px; background:rgba(37,99,235,0.12); border:1px solid rgba(37,99,235,0.4); }
                    .hybrid-selection-bar.hidden { display:none !important; }
                    .fc-brand-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(250px, 1fr)); gap:12px; margin-bottom:14px; }
                    .fc-brand-card { border:1px solid var(--border-light, rgba(148,163,184,0.25)); border-radius:10px; padding:12px; }
                    .fc-fuel-row { display:flex; justify-content:space-between; align-items:center; font-size:0.82rem; padding:4px 0; border-top:1px dashed rgba(148,163,184,0.2); }
                    .fc-delta-up { color:#dc2626; font-weight:700; }
                    .fc-delta-down { color:#16a34a; font-weight:700; }
                    .fc-delta-flat { color:var(--text-muted,#64748b); font-weight:600; }
                </style>

                <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:10px;">
                    <div>
                        <h3 style="margin:0 0 4px;">Online Baseline Price Sync (Hybrid)</h3>
                        <p style="margin:0; font-size:0.86rem; color:var(--text-muted,#64748b);">
                            Fetch Philippines benchmark pump prices, tune prices by <strong>Brand</strong>, <strong>Branch/Station</strong>, or <strong>Cebu Area</strong>, and sync without overwriting manual station overrides.
                        </p>
                    </div>
                    <button type="button" id="btnFetchOnlinePrices" class="btn-outline" onclick="Admin.fetchOnlinePricesPreview()">
                        <i class="fa-solid fa-cloud-arrow-down"></i> Fetch Online Prices
                    </button>
                </div>

                <div id="onlineSyncMeta" style="font-size:0.84rem; color:var(--text-muted,#64748b); padding:8px 12px; border-radius:8px; background:rgba(148,163,184,0.1); margin-bottom:12px;">
                    Click <strong>Fetch Online Prices</strong> to load Philippines benchmark prices, Cebu brand averages, and per-branch hybrid pricing.
                </div>

                <div id="onlineSyncInputs" style="display:grid; grid-template-columns:repeat(auto-fit,minmax(175px,1fr)); gap:12px; margin-bottom:14px;"></div>

                <div id="onlineSyncWorkbench" class="hidden">
                    <div class="hybrid-toolbar">
                        <div class="hybrid-field" style="flex:2; min-width:220px;">
                            <label for="onlineSyncStrategy">Hybrid Pricing Strategy</label>
                            <select id="onlineSyncStrategy" class="input-inline" onchange="Admin.setOnlineSyncStrategy(this.value)">
                                <option value="brand_hybrid">Brand-Tiered Hybrid (Online benchmark + each brand's Cebu spread)</option>
                                <option value="branch_hybrid">Branch-Specific Hybrid (Each branch's current price + market delta)</option>
                                <option value="global_flat">Uniform Global Benchmark (Same price per fuel type)</option>
                            </select>
                        </div>
                        <div class="hybrid-field" style="flex:1.4; min-width:190px;">
                            <label for="onlineSyncScope">Sync Scope Target</label>
                            <select id="onlineSyncScope" class="input-inline" onchange="Admin.onOnlineSyncFilterChange()">
                                <option value="all">All Active Stations</option>
                                <option value="brand">Filtered Brand Only</option>
                                <option value="area">Filtered Area / City Only</option>
                                <option value="branches">Checked Branches Only</option>
                            </select>
                        </div>
                        <div class="hybrid-field" style="max-width:220px;">
                            <label>Quick Offset (+/- View)</label>
                            <div style="display:flex; gap:6px;">
                                <input type="number" step="0.05" id="onlineSyncAdjustVal" class="hybrid-num" value="0.00" style="width:76px;" />
                                <select id="onlineSyncAdjustUnit" class="input-inline" style="width:62px;">
                                    <option value="php">₱</option>
                                    <option value="pct">%</option>
                                </select>
                                <button type="button" class="btn-outline btn-sm" onclick="Admin.applyOnlineSyncOffset()">Apply</button>
                            </div>
                        </div>
                    </div>

                    <div class="hybrid-toolbar" style="padding:10px 12px;">
                        <div class="hybrid-field">
                            <label for="onlineSyncBrandFilter">Filter Brand</label>
                            <select id="onlineSyncBrandFilter" class="input-inline" onchange="Admin.onOnlineSyncFilterChange()">
                                <option value="">All Brands</option>
                            </select>
                        </div>
                        <div class="hybrid-field">
                            <label for="onlineSyncAreaFilter">Filter Area / City</label>
                            <select id="onlineSyncAreaFilter" class="input-inline" onchange="Admin.onOnlineSyncFilterChange()">
                                <option value="">All Areas</option>
                            </select>
                        </div>
                        <div class="hybrid-field">
                            <label for="onlineSyncLockFilter">Lock Status</label>
                            <select id="onlineSyncLockFilter" class="input-inline" onchange="Admin.onOnlineSyncFilterChange()">
                                <option value="all">All (Locked &amp; Not Locked)</option>
                                <option value="unlocked">Not Locked Only</option>
                                <option value="partial">Partially Locked</option>
                                <option value="locked">Fully Locked Only</option>
                            </select>
                        </div>
                        <div class="hybrid-field" style="flex:1.5;">
                            <label for="onlineSyncSearch">Search Station / Branch</label>
                            <input type="text" id="onlineSyncSearch" class="input-inline" placeholder="Search name, brand, or barangay..." oninput="Admin.onOnlineSyncFilterChange()" />
                        </div>
                        <div style="display:flex; gap:6px;">
                            <button type="button" class="btn-ghost btn-sm" onclick="Admin.resetOnlineSyncSuggestions()" title="Recalculate brand & branch prices from fetched benchmark">
                                <i class="fa-solid fa-rotate-left"></i> Reset Suggestions
                            </button>
                        </div>
                    </div>

                    <div class="hybrid-tabs">
                        <button type="button" id="onlineSyncTabBranch" class="hybrid-tab-btn active" onclick="Admin.setOnlineSyncView('branch')">
                            <i class="fa-solid fa-gas-pump"></i> Stations / Lock Status (<span id="onlineSyncBranchCount">0</span>)
                        </button>
                        <button type="button" id="onlineSyncTabBrand" class="hybrid-tab-btn" onclick="Admin.setOnlineSyncView('brand')">
                            <i class="fa-solid fa-tags"></i> By Brand Matrix (<span id="onlineSyncBrandCount">0</span>)
                        </button>
                    </div>

                    <div id="onlineSyncBrandWrap" class="hidden">
                        <div id="onlineSyncBrandGrid" class="hybrid-brand-grid"></div>
                    </div>

                    <div id="onlineSyncBranchWrap">
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:8px; font-size:0.82rem; color:var(--text-muted,#64748b);">
                            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                <label style="cursor:pointer; font-weight:600; display:inline-flex; align-items:center; gap:6px;">
                                    <input type="checkbox" class="hybrid-check" id="onlineSyncCheckAll" onchange="Admin.toggleAllOnlineBranches(this.checked)" />
                                    Select / Unselect all visible
                                </label>
                                <button type="button" class="btn-ghost btn-sm" style="padding:5px 10px; font-size:0.78rem;" onclick="Admin.selectUnlockedBranches()">
                                    <i class="fa-solid fa-lock-open"></i> Select Not Locked
                                </button>
                                <span id="onlineSyncLockSummary" style="font-weight:600;"></span>
                            </div>
                            <span id="onlineSyncCheckedInfo">0 station(s) checked</span>
                        </div>

                        <div id="onlineSyncSelectionActions" class="hybrid-selection-bar hidden">
                            <div id="onlineSyncSelectionBarInfo" style="font-size:0.86rem; font-weight:600;"></div>
                            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                                <button type="button" id="btnApplyCheckedSkipLocked" class="btn-primary-green btn-sm" onclick="Admin.applyCheckedOnlineSync('update_unlocked')">
                                    <i class="fa-solid fa-check-double"></i> Apply Prices (Except Locked)
                                </button>
                                <button type="button" id="btnApplyCheckedFillMissing" class="btn-outline btn-sm" onclick="Admin.applyCheckedOnlineSync('fill_missing')">
                                    <i class="fa-solid fa-plus"></i> Fill Missing Only
                                </button>
                                <button type="button" class="btn-ghost btn-sm" onclick="Admin.clearBranchSelection()">
                                    <i class="fa-solid fa-xmark"></i> Clear
                                </button>
                            </div>
                        </div>

                        <div class="table-scroll" style="max-height:440px; overflow:auto; margin-bottom:12px;">
                            <table class="admin-table" id="onlineSyncBranchTable">
                                <thead>
                                    <tr>
                                        <th style="width:36px;"></th>
                                        <th>Branch / Station</th>
                                        <th>Area</th>
                                        <th>Lock Status</th>
                                        <th>Regular (₱)</th>
                                        <th>Premium (₱)</th>
                                        <th>Diesel (₱)</th>
                                        <th>Kerosene (₱)</th>
                                    </tr>
                                </thead>
                                <tbody id="onlineSyncBranchBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div id="onlineSyncSelectionSummary" style="font-size:0.82rem; color:var(--text-muted,#64748b); margin-bottom:10px;"></div>

                <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                    <select id="onlineSyncMode" class="input-inline" style="flex:1; min-width:240px;">
                        <option value="update_unlocked">Update online-synced &amp; missing rows (protect manual overrides)</option>
                        <option value="fill_missing">Fill missing station prices only (keep all existing)</option>
                        <option value="overwrite_all">Overwrite ALL stations &amp; unlock manual overrides</option>
                    </select>
                    <button type="button" id="btnApplyOnlineSync" class="btn-primary" onclick="Admin.applyOnlinePricesSync()">
                        <i class="fa-solid fa-rotate"></i> Apply Sync to Stations
                    </button>
                </div>
            </div>

            <div class="main-card">
                <h3 style="margin:0 0 6px;">Manual Station Price Override</h3>
                <p style="margin:0 0 12px; font-size:0.86rem; color:var(--text-muted,#64748b);">
                    Saving a price below locks that station fuel row as a manual override so online sync will not overwrite it unless you click <em>Allow Sync</em>.
                </p>
                <label>Select station</label>
                <!-- Ensure this ID is exactly priceStationSelect -->
                <select id="priceStationSelect" class="input-inline" style="width:100%; margin-bottom:16px;">
                    <option value="">— Choose a station —</option>
                </select>
                <div id="priceEditor"><p class="empty-state">Choose a station above to edit its prices.</p></div>
            </div>
        </div>
    </div>

    <div id="pageRequests" class="page">
        <div class="page-content">
            <h1 class="greeting">Price Requests</h1>
            <div class="tab-row">
                <button class="tab active" data-status="pending">Pending</button>
                <button class="tab" data-status="approved">Approved</button>
                <button class="tab" data-status="declined">Declined</button>
            </div>
            <div class="main-card"><div id="requestsList" class="requests-list"><p class="empty-state">Loading…</p></div><div id="requestsPager" class="pager"></div></div>
        </div>
    </div>

    <!-- ============================================================
         PAGE: AUTOMATED ARIMA PRICE FORECAST
         ============================================================ -->
    <div id="pageForecast" class="page">
        <div class="page-content">
            <div class="page-header-row">
                <div>
                    <h1 class="greeting">Automated ARIMA Price Forecast</h1>
                    <p class="subtext">Automatically computed from ARIMA time-series modeling and online market data &mdash; no manual input required.</p>
                </div>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <button type="button" id="runArimaForecastBtn" class="btn-primary-green btn-sm" onclick="runAdminArimaForecast(false)">
                        <i class="fa-solid fa-wand-magic-sparkles"></i> Sync ARIMA Now
                    </button>
                    <button type="button" class="btn-ghost btn-sm" onclick="loadAdminForecasts()">
                        <i class="fa-solid fa-rotate"></i> Refresh
                    </button>
                </div>
            </div>

            <div class="main-card forecast-admin-intro">
                <div class="forecast-admin-icon"><i class="fa-solid fa-robot"></i></div>
                <div>
                    <h3 class="card-title">Automatic Weekly Fuel Price Outlook (Direction Only)</h3>
                    <p class="subtext-sm">ARIMA automatically classifies <strong>Gasoline</strong>, <strong>Diesel</strong>, and <strong>Kerosene</strong> as <strong>Increase</strong>, <strong>Decrease</strong>, or <strong>Stable</strong> and publishes updates whenever data is stale (&gt;6 hours) or on schedule &mdash; zero manual entry needed.</p>
                </div>
            </div>

            <div id="adminForecastMessage" class="forecast-admin-message" role="status" aria-live="polite"></div>

            <div class="forecast-admin-grid">
                <section class="main-card forecast-admin-card">
                    <div class="forecast-admin-card-head">
                        <div class="forecast-admin-icon"><i class="fa-solid fa-gas-pump"></i></div>
                        <div style="flex:1;"><h3 class="card-title">Gasoline</h3><p class="subtext-sm">Regular &amp; Premium</p></div>
                        <span class="hybrid-pill ok">Auto ARIMA</span>
                    </div>
                    <div style="padding:10px 12px; border-radius:8px; background:var(--bg-input); display:flex; justify-content:space-between; align-items:center;">
                        <span style="font-size:12px; color:var(--text-muted); font-weight:600;">Forecast Direction</span>
                        <span id="forecastGasolineTrendBadge" class="fc-delta-flat">Loading...</span>
                    </div>
                    <div style="display:flex; justify-content:space-between; font-size:12px; color:var(--text-muted); padding:2px 2px;">
                        <span>Effective Date</span>
                        <strong id="forecastGasolineDateText" style="color:var(--text-main);">—</strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; font-size:12px; color:var(--text-muted); padding:2px 2px;">
                        <span>User Dashboard</span>
                        <strong id="forecastGasolineStatusText" style="color:#22c55e;">—</strong>
                    </div>
                </section>

                <section class="main-card forecast-admin-card">
                    <div class="forecast-admin-card-head">
                        <div class="forecast-admin-icon"><i class="fa-solid fa-gas-pump"></i></div>
                        <div style="flex:1;"><h3 class="card-title">Diesel</h3><p class="subtext-sm">Diesel fuel forecast</p></div>
                        <span class="hybrid-pill ok">Auto ARIMA</span>
                    </div>
                    <div style="padding:10px 12px; border-radius:8px; background:var(--bg-input); display:flex; justify-content:space-between; align-items:center;">
                        <span style="font-size:12px; color:var(--text-muted); font-weight:600;">Forecast Direction</span>
                        <span id="forecastDieselTrendBadge" class="fc-delta-flat">Loading...</span>
                    </div>
                    <div style="display:flex; justify-content:space-between; font-size:12px; color:var(--text-muted); padding:2px 2px;">
                        <span>Effective Date</span>
                        <strong id="forecastDieselDateText" style="color:var(--text-main);">—</strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; font-size:12px; color:var(--text-muted); padding:2px 2px;">
                        <span>User Dashboard</span>
                        <strong id="forecastDieselStatusText" style="color:#22c55e;">—</strong>
                    </div>
                </section>

                <section class="main-card forecast-admin-card">
                    <div class="forecast-admin-card-head">
                        <div class="forecast-admin-icon"><i class="fa-solid fa-gas-pump"></i></div>
                        <div style="flex:1;"><h3 class="card-title">Kerosene</h3><p class="subtext-sm">Kerosene fuel forecast</p></div>
                        <span class="hybrid-pill ok">Auto ARIMA</span>
                    </div>
                    <div style="padding:10px 12px; border-radius:8px; background:var(--bg-input); display:flex; justify-content:space-between; align-items:center;">
                        <span style="font-size:12px; color:var(--text-muted); font-weight:600;">Forecast Direction</span>
                        <span id="forecastKeroseneTrendBadge" class="fc-delta-flat">Loading...</span>
                    </div>
                    <div style="display:flex; justify-content:space-between; font-size:12px; color:var(--text-muted); padding:2px 2px;">
                        <span>Effective Date</span>
                        <strong id="forecastKeroseneDateText" style="color:var(--text-main);">—</strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; font-size:12px; color:var(--text-muted); padding:2px 2px;">
                        <span>User Dashboard</span>
                        <strong id="forecastKeroseneStatusText" style="color:#22c55e;">—</strong>
                    </div>
                </section>
            </div>

            <div class="main-card forecast-admin-actions">
                <div style="flex:1; min-width:240px;">
                    <h3 class="card-title">Automation Status</h3>
                    <p class="subtext-sm">Forecasts update automatically via Render ARIMA + online PH oil market feeds whenever missing/stale (&gt;6h) or triggered by cron.</p>
                    <p class="subtext-sm">Last ARIMA sync: <strong id="adminForecastLastUpdated">—</strong> &middot; <span id="adminForecastFreshnessStatus" style="color:var(--text-muted);">Checking...</span></p>
                </div>
            </div>

            <div class="main-card" id="adminForecastBreakdownCard" style="margin-top:18px;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
                    <div>
                        <h3 class="card-title" style="margin-bottom:4px;">Price Trend Outlook by Brand &amp; Branch</h3>
                        <p class="subtext-sm" style="margin:0;">Current Cebu pump prices alongside each fuel type's forecast direction (Increase / Decrease / Stable).</p>
                    </div>
                    <div id="fcBreakdownSummaryBadge" style="font-size:0.82rem; color:var(--text-muted,#64748b);"></div>
                </div>

                <div class="hybrid-toolbar" style="margin-bottom:14px;">
                    <div class="hybrid-field">
                        <label for="fcBrandFilter">Filter Brand</label>
                        <select id="fcBrandFilter" class="input-inline">
                            <option value="">All Brands</option>
                        </select>
                    </div>
                    <div class="hybrid-field">
                        <label for="fcAreaFilter">Filter Area / City</label>
                        <select id="fcAreaFilter" class="input-inline">
                            <option value="">All Areas</option>
                        </select>
                    </div>
                    <div class="hybrid-field" style="flex:1.5;">
                        <label for="fcBranchSearch">Search Branch</label>
                        <input type="text" id="fcBranchSearch" class="input-inline" placeholder="Search station or street..." />
                    </div>
                </div>

                <h4 style="margin:0 0 8px; font-size:0.9rem;">Brand Forecast Averages</h4>
                <div id="adminForecastBrandGrid" class="fc-brand-grid"></div>

                <h4 style="margin:12px 0 8px; font-size:0.9rem;">Branch Forecast Breakdown (<span id="fcBranchShownCount">0</span>)</h4>
                <div class="table-scroll" style="max-height:380px; overflow:auto;">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Branch / Station</th>
                                <th>Brand</th>
                                <th>Area</th>
                                <th>Regular</th>
                                <th>Premium</th>
                                <th>Diesel</th>
                                <th>Kerosene</th>
                            </tr>
                        </thead>
                        <tbody id="adminForecastBranchBody">
                            <tr><td colspan="7" style="text-align:center; color:var(--text-muted,#64748b);">Loading brand &amp; branch forecasts...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================
         PAGE 7: REPORTING MODULE (CHECKBOX PDF BUILDER & CSV EXPORT)
         ============================================================ -->
    <div id="pageReports" class="page">
        <div class="page-content">
            <h1 class="greeting">Whole-System Reporting Module</h1>
            <p class="subtext">Admin-only reporting hub compiling whole-system operations (Users, Riders, IoT Telemetry, Fuel Market, ARIMA Forecasts, and Audit Logs) into one customized PDF document.</p>

            <div class="main-card" style="margin-bottom:16px;">
                <h3 class="card-title">1. Report Coverage Filter (Optional)</h3>
                <p class="subtext-sm" style="margin-bottom:10px;">Select a date range to scope time-bound reports, or leave blank for all-time records.</p>
                <div class="form-col-2" style="margin-top:8px;">
                    <div><label>Start Date</label><input type="date" id="reportStartDate" class="input-inline"></div>
                    <div><label>End Date</label><input type="date" id="reportEndDate" class="input-inline"></div>
                </div>
            </div>

            <div class="main-card" style="margin-bottom:16px;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
                    <div>
                        <h3 class="card-title" style="margin-bottom:2px;"><i class="fa-solid fa-file-pdf" style="color:#ef4444;"></i> 2. Choose Sections for Your PDF Report</h3>
                        <p class="subtext-sm" style="margin:0;">Check one, several, or all sections below to compile them into <strong>one downloadable PDF file</strong>.</p>
                    </div>
                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                        <button type="button" class="btn-ghost btn-sm" style="padding:6px 10px; font-size:12px;" onclick="Admin.setReportPresets('management')">MIS + Executive</button>
                        <button type="button" class="btn-ghost btn-sm" style="padding:6px 10px; font-size:12px;" onclick="Admin.setReportPresets('all')">Select All</button>
                        <button type="button" class="btn-ghost btn-sm" style="padding:6px 10px; font-size:12px;" onclick="Admin.setReportPresets('none')">Clear</button>
                    </div>
                </div>

                <div style="font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:0.6px; color:var(--text-muted); margin:12px 0 8px;">By Business Purpose (Management Reports)</div>
                <div style="display:grid; grid-template-columns:1fr; gap:10px;">
                    <label style="display:flex; align-items:flex-start; gap:12px; background:var(--bg-input); padding:14px; border-radius:8px; border:1px solid var(--border-light); cursor:pointer;">
                        <input type="checkbox" class="report-module-chk" value="mis_report" checked onchange="Admin.updateReportSelectionUi()" style="width:19px; height:19px; margin-top:2px; accent-color:#22c55e; flex-shrink:0; cursor:pointer;">
                        <div>
                            <strong style="display:block; font-size:14px;">Management Information System (MIS) Report</strong>
                            <span style="font-size:12px; color:var(--text-muted);">Decision-support report covering station price benchmarks, brand averages, ARIMA market outlook, price request approval rate, IoT fleet, and rider telemetry efficiency.</span>
                        </div>
                    </label>

                    <label style="display:flex; align-items:flex-start; gap:12px; background:var(--bg-input); padding:14px; border-radius:8px; border:1px solid var(--border-light); cursor:pointer;">
                        <input type="checkbox" class="report-module-chk" value="executive_summary" checked onchange="Admin.updateReportSelectionUi()" style="width:19px; height:19px; margin-top:2px; accent-color:#22c55e; flex-shrink:0; cursor:pointer;">
                        <div>
                            <strong style="display:block; font-size:14px;">Executive Summary / Summary Report</strong>
                            <span style="font-size:12px; color:var(--text-muted);">High-level overview of system activities, user growth, telemetry volume, ML forecast throughput, acceptability scores, and performance KPIs.</span>
                        </div>
                    </label>

                    <label style="display:flex; align-items:flex-start; gap:12px; background:var(--bg-input); padding:14px; border-radius:8px; border:1px solid var(--border-light); cursor:pointer;">
                        <input type="checkbox" class="report-module-chk" value="audit_trail" onchange="Admin.updateReportSelectionUi()" style="width:19px; height:19px; margin-top:2px; accent-color:#22c55e; flex-shrink:0; cursor:pointer;">
                        <div>
                            <strong style="display:block; font-size:14px;">Audit Trail / System Activity Log</strong>
                            <span style="font-size:12px; color:var(--text-muted);">Detailed chronological log of admin actions, rider system events, and pump price change ledger (who did what and when).</span>
                        </div>
                    </label>
                </div>

                <div style="font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:0.6px; color:var(--text-muted); margin:16px 0 8px;">By Functional Category (Data Export Tables)</div>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:10px;">
                    <label style="display:flex; align-items:flex-start; gap:10px; background:var(--bg-input); padding:12px; border-radius:8px; border:1px solid var(--border-light); cursor:pointer;">
                        <input type="checkbox" class="report-module-chk" value="users" onchange="Admin.updateReportSelectionUi()" style="width:18px; height:18px; margin-top:2px; accent-color:#22c55e; flex-shrink:0; cursor:pointer;">
                        <div>
                            <strong style="display:block; font-size:13px;">Registered Users</strong>
                            <span style="font-size:11px; color:var(--text-muted);">Accounts, roles, verification &amp; status</span>
                        </div>
                    </label>

                    <label style="display:flex; align-items:flex-start; gap:10px; background:var(--bg-input); padding:12px; border-radius:8px; border:1px solid var(--border-light); cursor:pointer;">
                        <input type="checkbox" class="report-module-chk" value="stations" onchange="Admin.updateReportSelectionUi()" style="width:18px; height:18px; margin-top:2px; accent-color:#22c55e; flex-shrink:0; cursor:pointer;">
                        <div>
                            <strong style="display:block; font-size:13px;">Gas Stations &amp; Prices</strong>
                            <span style="font-size:11px; color:var(--text-muted);">Active stations, lock mode &amp; prices</span>
                        </div>
                    </label>

                    <label style="display:flex; align-items:flex-start; gap:10px; background:var(--bg-input); padding:12px; border-radius:8px; border:1px solid var(--border-light); cursor:pointer;">
                        <input type="checkbox" class="report-module-chk" value="requests" onchange="Admin.updateReportSelectionUi()" style="width:18px; height:18px; margin-top:2px; accent-color:#22c55e; flex-shrink:0; cursor:pointer;">
                        <div>
                            <strong style="display:block; font-size:13px;">Price Requests History</strong>
                            <span style="font-size:11px; color:var(--text-muted);">User price submissions &amp; outcomes</span>
                        </div>
                    </label>
                </div>

                <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-top:16px; padding-top:14px; border-top:1px solid var(--border-light);">
                    <div id="reportSelectionSummary" style="font-size:13px; color:var(--text-muted);">
                        <strong>2 section(s)</strong> selected &mdash; exports into <strong>1 PDF file</strong>
                    </div>
                    <button type="button" id="btnExportSelectedPdf" class="btn-primary-green" style="width:auto;" onclick="Admin.downloadSelectedPdfReport(this)">
                        <i class="fa-solid fa-file-pdf"></i> Export PDF Report
                    </button>
                </div>
            </div>

            <div class="main-card">
                <h3 class="card-title"><i class="fa-solid fa-file-csv" style="color:#3b82f6;"></i> Quick Spreadsheet Export (CSV)</h3>
                <p class="subtext-sm" style="margin-bottom:12px;">Optional raw CSV downloads for spreadsheet analysis.</p>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <button type="button" class="btn-ghost btn-sm" onclick="Admin.downloadReport('users')"><i class="fa-solid fa-download"></i> Registered Users CSV</button>
                    <button type="button" class="btn-ghost btn-sm" onclick="Admin.downloadReport('stations')"><i class="fa-solid fa-download"></i> Gas Stations &amp; Prices CSV</button>
                    <button type="button" class="btn-ghost btn-sm" onclick="Admin.downloadReport('requests')"><i class="fa-solid fa-download"></i> Price Requests CSV</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================
         PAGE 8: SYSTEM SETTINGS
         ============================================================ -->
    <div id="pageSettings" class="page">
        <div class="page-content">
            <h1 class="greeting">System Settings</h1>
            <p class="subtext">Manage application configuration and view admin activity</p>

            <div class="main-card">
                <h3 class="card-title">Global Configuration</h3>
                <form id="settingsForm" class="form-grid" style="margin-top:15px;">
                    <div class="form-col-2">
                        <div>
                            <label>Currency Symbol</label>
                            <input type="text" id="setCurrency" maxlength="5" required>
                        </div>
                        <div>
                            <label>Default Tank Capacity (Liters)</label>
                            <input type="number" id="setTankCap" step="0.1" required>
                        </div>
                    </div>
                    
<div style="display:flex; align-items:center; justify-content:space-between; margin-top:15px; padding:15px; background:var(--bg-input); border-radius:8px; border:1px solid var(--border-light);">
    <div>
        <strong style="font-size:14px; color:#fff;">Enable Maintenance Mode</strong>
        <p style="font-size:12px; color:var(--text-muted); margin-top:4px;">Blocks regular users from logging in.</p>
    </div>
    <label class="switch">
        <input type="checkbox" id="setMaintenance">
        <span class="slider"></span>
    </label>
</div>

                    <div class="form-actions">
                        <button type="submit" class="btn-primary-green">Save Settings</button>
                    </div>
                </form>
            </div>

            <div class="main-card">
                <h3 class="card-title">Admin Audit Log</h3>
                <p class="subtext-sm" style="margin-bottom:12px;">Recent actions performed by administrators</p>
                <div class="table-scroll">
                    <table class="admin-table">
                        <thead>
                            <tr><th>Date/Time</th><th>Admin</th><th>Action</th><th>Details</th></tr>
                        </thead>
                        <tbody id="auditLogBody">
                            <tr><td colspan="4" class="empty-state">Loading…</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODALS -->
<div id="scanLoading" class="hidden" style="position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:9999; display:flex; align-items:center; justify-content:center; flex-direction:column;">
    <div class="spinner"></div><p style="margin-top:15px; color:#fff; font-weight:bold;">Scanning Geoapify...</p>
</div>

<div id="stationModal" class="modal-overlay hidden">
    <div class="modal-card modal-lg">
        <div class="modal-header"><h3 id="stationModalTitle">Add Station</h3><button class="modal-close" onclick="Admin.closeStationModal()">&times;</button></div>
        <form id="stationForm" class="form-grid">
            <input type="hidden" id="stationId" value="">
            <div class="form-col-2">
                <div><label>Station Name *</label><input type="text" id="stationName" required maxlength="150"></div>
                <div><label>Brand</label><input type="text" id="stationBrand" maxlength="80"></div>
            </div>
            <label>Address *</label><input type="text" id="stationAddress" required maxlength="255">
            <div class="form-col-2">
                <div><label>Latitude *</label><input type="number" id="stationLat" step="0.0000001" required></div>
                <div><label>Longitude *</label><input type="number" id="stationLng" step="0.0000001" required></div>
            </div>
            <div class="form-help"><i class="fa-solid fa-tags"></i> Set Prices (Optional)</div>
            <div class="form-col-2" id="scannedPriceInputs">
                <div><label>Regular (₱)</label><input type="number" step="0.01" id="price_regular" placeholder="0.00"></div>
                <div><label>Premium (₱)</label><input type="number" step="0.01" id="price_premium" placeholder="0.00"></div>
                <div><label>Diesel (₱)</label><input type="number" step="0.01" id="price_diesel" placeholder="0.00"></div>
                <div><label>Kerosene (₱)</label><input type="number" step="0.01" id="price_kerosene" placeholder="0.00"></div>
            </div>
            <label>Status</label><select id="stationStatus"><option value="active">Active</option><option value="inactive">Inactive</option></select>
            <div class="form-actions"><button type="button" class="btn-ghost" onclick="Admin.closeStationModal()">Cancel</button><button type="submit" class="btn-primary-green">Save Station & Prices</button></div>
        </form>
    </div>
</div>

<div id="declineModal" class="modal-overlay hidden">
    <div class="modal-card">
        <div class="modal-header"><h3>Decline Request</h3><button class="modal-close" onclick="Admin.closeDecline()">&times;</button></div>
        <form id="declineForm">
            <input type="hidden" id="declineId" value="">
            <label>Reason (visible to the user)</label>
            <textarea id="declineReason" rows="3" required maxlength="1000" style="width:100%; background:var(--bg-input); border:1px solid var(--border-light); color:var(--text-main); padding:10px 12px; border-radius:8px; font-family:inherit; font-size:13px; outline:none; box-sizing:border-box;"></textarea>
            <div class="form-actions"><button type="button" class="btn-ghost" onclick="Admin.closeDecline()">Cancel</button><button type="submit" class="btn-danger">Decline Request</button></div>
        </form>
    </div>
</div>

<!-- Account CRUD Modals -->
<div id="userCreateModal" class="modal-overlay hidden"><div class="modal-card"><div class="modal-header"><h3>Add User</h3><button class="modal-close" onclick="UserCRUD.close('userCreateModal')">&times;</button></div><form id="userCreateForm" class="form-grid"><label>Name *</label><input type="text" id="cuName" required><label>Email *</label><input type="email" id="cuEmail" required><label>Password *</label><input type="password" id="cuPassword" minlength="6" required><label>Role</label><select id="cuRole"><option value="user">User</option><option value="admin">Admin</option></select><div id="cuMsg" class="form-msg"></div><div class="form-actions"><button type="button" class="btn-ghost" onclick="UserCRUD.close('userCreateModal')">Cancel</button><button type="submit" class="btn-primary-green">Create User</button></div></form></div></div>
<div id="userEditModal" class="modal-overlay hidden"><div class="modal-card"><div class="modal-header"><h3>Edit User</h3><button class="modal-close" onclick="UserCRUD.close('userEditModal')">&times;</button></div><form id="userEditForm" class="form-grid"><input type="hidden" id="euId"><label>Name *</label><input type="text" id="euName" required><label>Email *</label><input type="email" id="euEmail" required><label>Role</label><select id="euRole"><option value="user">User</option><option value="admin">Admin</option></select><label>New Password</label><input type="password" id="euPassword"><div id="euMsg" class="form-msg"></div><div class="form-actions"><button type="button" class="btn-ghost" onclick="UserCRUD.close('userEditModal')">Cancel</button><button type="submit" class="btn-primary-green">Save Changes</button></div></form></div></div>
<div id="userDeleteModal" class="modal-overlay hidden"><div class="modal-card"><div class="modal-header"><h3>Delete User</h3><button class="modal-close" onclick="UserCRUD.close('userDeleteModal')">&times;</button></div><p id="duText" style="font-size:13px; color:var(--text-muted); margin-bottom:16px;"></p><div class="form-actions"><button type="button" class="btn-ghost" onclick="UserCRUD.close('userDeleteModal')">Cancel</button><button type="button" class="btn-danger" id="duConfirmBtn">Delete</button></div></div></div>

<!-- Device Provision Modal -->
<div id="deviceProvisionModal" class="modal-overlay hidden">
    <div class="modal-card modal-lg">
        <div class="modal-header">
            <h3>Provision New Device</h3>
            <button class="modal-close" onclick="Admin.close('deviceProvisionModal')">&times;</button>
        </div>
        <form id="deviceProvisionForm" class="form-grid">
            <div class="form-col-2">
                <div><label>Device ID *</label><input type="text" id="provDeviceId" required maxlength="100" placeholder="IFUELMO-ESP32-002"></div>
                <div><label>Pairing Code *</label><input type="text" id="provPairingCode" required maxlength="20" placeholder="0129"></div>
            </div>

            <label>Assign to Station (optional)</label>
            <select id="provStationId"><option value="">— None —</option></select>

            <div class="form-col-2">
                <div><label>Data Channel ID</label><input type="text" id="provDataChannel"></div>
                <div><label>Data Read Key</label><input type="text" id="provDataRead"></div>
            </div>
            <div class="form-col-2">
                <div><label>Data Write Key</label><input type="text" id="provDataWrite"></div>
                <div><label>Command Channel ID</label><input type="text" id="provCmdChannel"></div>
            </div>
            <div class="form-col-2">
                <div><label>Command Read Key</label><input type="text" id="provCmdRead"></div>
                <div><label>Command Write Key</label><input type="text" id="provCmdWrite"></div>
            </div>

            <div class="form-actions">
                <button type="button" class="btn-ghost" onclick="Admin.close('deviceProvisionModal')">Cancel</button>
                <button type="submit" class="btn-primary-green">Create Device</button>
            </div>
        </form>
    </div>
</div>

<!-- Device Edit Modal -->
<div id="deviceEditModal" class="modal-overlay hidden">
    <div class="modal-card modal-lg">
        <div class="modal-header">
            <h3>Edit Device</h3>
            <button class="modal-close" onclick="Admin.close('deviceEditModal')">&times;</button>
        </div>
        <form id="deviceEditForm" class="form-grid">
            <input type="hidden" id="editDeviceId">
            <label>Device ID</label>
            <input type="text" id="editDeviceName" disabled>

            <label>Assign to Station</label>
            <select id="editStationId"><option value="">— None —</option></select>

            <label>Notes</label>
            <textarea id="editNotes" rows="2" maxlength="2000"></textarea>

            <div class="form-col-2">
                <div><label>Data Channel</label><input type="text" id="editDataChannel"></div>
                <div><label>Data Read Key</label><input type="text" id="editDataRead"></div>
            </div>
            <div class="form-col-2">
                <div><label>Data Write Key</label><input type="text" id="editDataWrite"></div>
                <div><label>Command Channel</label><input type="text" id="editCmdChannel"></div>
            </div>
            <div class="form-col-2">
                <div><label>Command Read Key</label><input type="text" id="editCmdRead"></div>
                <div><label>Command Write Key</label><input type="text" id="editCmdWrite"></div>
            </div>

            <div class="form-actions">
                <button type="button" class="btn-ghost" onclick="Admin.close('deviceEditModal')">Cancel</button>
                <button type="submit" class="btn-primary-green">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Telemetry Modal -->
<div id="telemetryModal" class="modal-overlay hidden">
    <div class="modal-card modal-lg">
        <div class="modal-header">
            <h3>Device Telemetry</h3>
            <button class="modal-close" onclick="Admin.close('telemetryModal')">&times;</button>
        </div>
        <div id="telemetryBody" style="text-align:left;">Loading…</div>
    </div>
</div>    

<!-- Toast -->
<div id="toast" class="toast"></div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
    window.IFUELMO_ML_HEALTH_URL = <?= json_encode((defined('ML_API_URL') && trim((string)ML_API_URL) !== '') ? rtrim(trim((string)ML_API_URL), '/') . '/health' : '') ?>;
    if (window.IFUELMO_ML_HEALTH_URL) {
        fetch(window.IFUELMO_ML_HEALTH_URL, { mode: 'no-cors', cache: 'no-store' }).catch(() => {});
    }
    const menuToggle = document.getElementById('menuToggle'); const sideMenu = document.getElementById('sideMenu'); const menuOverlay = document.getElementById('menuOverlay');
    function toggleMenu() { sideMenu.classList.toggle('open'); menuOverlay.classList.toggle('active'); }
    menuToggle.addEventListener('click', toggleMenu); menuOverlay.addEventListener('click', toggleMenu);

    document.querySelectorAll('.menu-item[data-target]').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.target;
            document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
            document.getElementById(id)?.classList.add('active');
            document.querySelectorAll('.menu-item').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            menuOverlay.classList.remove('active'); sideMenu.classList.remove('open');
            
            if (id === 'pageDashboard' && window.Admin) Admin.loadDashboard();
            if (id === 'pageStations' && window.Admin) { Admin.initMap(); Admin.loadStations(1); }
            if (id === 'pagePrices' && window.Admin) { Admin.loadPriceDropdown(); Admin.fetchOnlinePricesPreview(); }
            if (id === 'pageRequests' && window.Admin) Admin.loadRequests(1);
            if (id === 'pageAccounts' && window.UserCRUD) UserCRUD.reload();
            if (id === 'pageDevices' && window.Admin) Admin.loadDevices(1);
            if (id === 'pageSettings' && window.Admin) Admin.loadSettings();
            if (id === 'pageForecast') loadAdminForecasts();
        });
    });


    // ============================================================
    // AUTOMATED ARIMA PRICE FORECAST MANAGEMENT
    // Reads & auto-refreshes forecasts via api/admin/forecasts.php
    // and api/admin/run_price_forecast.php (no manual input required).
    // ============================================================
    const adminForecastGroups = [
        { key: 'gasoline', prefix: 'forecastGasoline' },
        { key: 'diesel', prefix: 'forecastDiesel' },
        { key: 'kerosene', prefix: 'forecastKerosene' }
    ];

    let cachedForecastData = null;
    let autoArimaInFlight = false;
    let autoArimaAttemptedThisLoad = false;

    function showAdminForecastMessage(message, type = 'success') {
        const box = document.getElementById('adminForecastMessage');
        if (!box) return;
        box.textContent = message;
        box.className = 'forecast-admin-message show ' + type;
    }

    function fcEsc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderAutoForecastCards(forecastsList) {
        const byGroup = {};
        (forecastsList || []).forEach(item => {
            if (item && item.fuel_group) {
                byGroup[String(item.fuel_group).toLowerCase()] = item;
            }
        });

        adminForecastGroups.forEach(group => {
            const item = byGroup[group.key] || null;
            const badgeEl = document.getElementById(group.prefix + 'TrendBadge');
            const dateEl = document.getElementById(group.prefix + 'DateText');
            const statusEl = document.getElementById(group.prefix + 'StatusText');
            const tr = item ? String(item.trend || 'STABLE').toUpperCase() : 'STABLE';
            const isActive = item ? Number(item.is_active) === 1 : false;

            if (badgeEl) {
                if (!item) {
                    badgeEl.className = 'fc-delta-flat';
                    badgeEl.textContent = 'Awaiting Auto-Sync';
                } else if (tr === 'INCREASE') {
                    badgeEl.className = 'fc-delta-up';
                    badgeEl.innerHTML = '<i class="fa-solid fa-arrow-trend-up"></i> INCREASE';
                } else if (tr === 'DECREASE') {
                    badgeEl.className = 'fc-delta-down';
                    badgeEl.innerHTML = '<i class="fa-solid fa-arrow-trend-down"></i> DECREASE';
                } else {
                    badgeEl.className = 'fc-delta-flat';
                    badgeEl.innerHTML = '<i class="fa-solid fa-minus"></i> STABLE';
                }
            }
            if (dateEl) {
                dateEl.textContent = (item && item.effective_date) ? item.effective_date : 'Auto-next rollout';
            }
            if (statusEl) {
                if (!item) {
                    statusEl.textContent = 'Pending ARIMA run';
                    statusEl.style.color = '#d97706';
                } else if (isActive) {
                    statusEl.textContent = 'Auto-Published (Active)';
                    statusEl.style.color = '#22c55e';
                } else {
                    statusEl.textContent = 'Inactive';
                    statusEl.style.color = '#94a3b8';
                }
            }
        });
    }

    function readLiveForecastGroupDeltas() {
        const deltas = { gasoline: 0, diesel: 0, kerosene: 0 };
        const trends = { gasoline: 'STABLE', diesel: 'STABLE', kerosene: 'STABLE' };
        (cachedForecastData?.forecasts || []).forEach(item => {
            const k = String(item.fuel_group || '').toLowerCase();
            if (!Object.prototype.hasOwnProperty.call(trends, k)) return;
            const active = Number(item.is_active) === 1;
            const tr = String(item.trend || 'STABLE').toUpperCase();
            trends[k] = active ? tr : 'STABLE';
        });
        return { deltas, trends };
    }

    function formatFcDeltaBadge(delta) {
        if (!Number.isFinite(delta) || Math.abs(delta) < 0.005) {
            return '<span class="fc-delta-flat">±₱0.00</span>';
        }
        const sign = delta > 0 ? '+' : '-';
        const cls = delta > 0 ? 'fc-delta-up' : 'fc-delta-down';
        return `<span class="${cls}">${sign}₱${Math.abs(delta).toFixed(2)}</span>`;
    }

    function renderForecastBreakdown() {
        const brandGrid = document.getElementById('adminForecastBrandGrid');
        const branchBody = document.getElementById('adminForecastBranchBody');
        const shownCountEl = document.getElementById('fcBranchShownCount');
        const summaryBadge = document.getElementById('fcBreakdownSummaryBadge');
        if (!brandGrid || !branchBody || !cachedForecastData) return;

        const branches = cachedForecastData.branch_forecasts || [];
        const fuelTypes = cachedForecastData.fuel_types || [
            { id: 1, key_name: 'regular', display_name: 'Regular' },
            { id: 2, key_name: 'premium', display_name: 'Premium' },
            { id: 3, key_name: 'diesel', display_name: 'Diesel' },
            { id: 4, key_name: 'kerosene', display_name: 'Kerosene' }
        ];

        const brandFilter = (document.getElementById('fcBrandFilter')?.value || '').toLowerCase();
        const areaFilter = (document.getElementById('fcAreaFilter')?.value || '').toLowerCase();
        const searchQuery = (document.getElementById('fcBranchSearch')?.value || '').trim().toLowerCase();

        const { deltas, trends } = readLiveForecastGroupDeltas();
        const isDirectionOnly = true;
        const groupForKey = (k) => (k === 'diesel' ? 'diesel' : (k === 'kerosene' ? 'kerosene' : 'gasoline'));

        const formatTrendBadge = (tr) => {
            if (tr === 'INCREASE') return '<span class="fc-delta-up">INCREASE</span>';
            if (tr === 'DECREASE') return '<span class="fc-delta-down">DECREASE</span>';
            return '<span class="fc-delta-flat">STABLE</span>';
        };

        const filteredBranches = branches.filter(b => {
            if (brandFilter && (b.brand || '').toLowerCase() !== brandFilter) return false;
            if (areaFilter && (b.area || '').toLowerCase() !== areaFilter) return false;
            if (searchQuery) {
                const hay = `${b.name || ''} ${b.brand || ''} ${b.area || ''} ${b.address || ''}`.toLowerCase();
                if (!hay.includes(searchQuery)) return false;
            }
            return true;
        });

        // Recompute brand cards cleanly from filtered/live branches so form edits preview instantaneously
        const brandBuckets = {};
        filteredBranches.forEach(b => {
            const brName = b.brand || 'Independent';
            if (!brandBuckets[brName]) {
                brandBuckets[brName] = { brand: brName, count: 0, areas: new Set(), sumsCur: {}, counts: {}, sumsFc: {} };
            }
            brandBuckets[brName].count += 1;
            if (b.area) brandBuckets[brName].areas.add(b.area);

            fuelTypes.forEach(ft => {
                const fid = String(ft.id);
                const cell = b.fuels?.[fid];
                if (cell && cell.current_price !== null && cell.current_price !== undefined) {
                    const cur = Number(cell.current_price);
                    const gKey = groupForKey((ft.key_name || '').toLowerCase());
                    const d = deltas[gKey] || 0;
                    const proj = Math.max(10, Math.min(500, Number((cur + d).toFixed(2))));
                    brandBuckets[brName].sumsCur[fid] = (brandBuckets[brName].sumsCur[fid] || 0) + cur;
                    brandBuckets[brName].sumsFc[fid] = (brandBuckets[brName].sumsFc[fid] || 0) + proj;
                    brandBuckets[brName].counts[fid] = (brandBuckets[brName].counts[fid] || 0) + 1;
                }
            });
        });

        const brandList = Object.values(brandBuckets).sort((a, b) => a.brand.localeCompare(b.brand));
        if (!brandList.length) {
            brandGrid.innerHTML = '<div style="grid-column:1/-1; color:var(--text-muted,#64748b); font-size:0.85rem;">No brands match the active filter.</div>';
        } else {
            brandGrid.innerHTML = brandList.map(bk => {
                const areaList = Array.from(bk.areas).slice(0, 3).join(', ') + (bk.areas.size > 3 ? '…' : '');
                const rowsHtml = fuelTypes.map(ft => {
                    const fid = String(ft.id);
                    const cnt = bk.counts[fid] || 0;
                    const gKey = groupForKey((ft.key_name || '').toLowerCase());
                    const d = deltas[gKey] || 0;
                    if (!cnt) {
                        return `<div class="fc-fuel-row"><span>${fcEsc(ft.display_name)}</span><span class="fc-delta-flat">No price data</span></div>`;
                    }
                    const avgCur = bk.sumsCur[fid] / cnt;
                    const avgFc = bk.sumsFc[fid] / cnt;
                    const tr = trends[gKey] || 'STABLE';
                    if (isDirectionOnly) {
                        return `<div class="fc-fuel-row">
                            <span>${fcEsc(ft.display_name)} (Avg ₱${avgCur.toFixed(2)})</span>
                            <span>${formatTrendBadge(tr)}</span>
                        </div>`;
                    }
                    return `<div class="fc-fuel-row">
                        <span>${fcEsc(ft.display_name)}</span>
                        <span>₱${avgCur.toFixed(2)} &rarr; <strong>₱${avgFc.toFixed(2)}</strong> ${formatFcDeltaBadge(d)}</span>
                    </div>`;
                }).join('');
                return `<div class="fc-brand-card">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:6px;">
                        <strong style="font-size:0.95rem;">${fcEsc(bk.brand)}</strong>
                        <span class="hybrid-pill">${bk.count} branch${bk.count === 1 ? '' : 'es'}</span>
                    </div>
                    <div style="font-size:0.75rem; color:var(--text-muted,#64748b); margin-bottom:6px;">${fcEsc(areaList || 'Cebu')}</div>
                    ${rowsHtml}
                </div>`;
            }).join('');
        }

        if (shownCountEl) shownCountEl.textContent = String(filteredBranches.length);
        if (summaryBadge) {
            if (isDirectionOnly) {
                summaryBadge.textContent = `${brandList.length} brand(s) · ${filteredBranches.length} branch(es) | Direction Only: Gas ${trends.gasoline}, Diesel ${trends.diesel}, Kerosene ${trends.kerosene}`;
            } else {
                summaryBadge.textContent = `${brandList.length} brand(s) · ${filteredBranches.length} branch(es) | Gas ${formatFcDeltaBadge(deltas.gasoline).replace(/<[^>]+>/g, '')}, Diesel ${formatFcDeltaBadge(deltas.diesel).replace(/<[^>]+>/g, '')}, Kerosene ${formatFcDeltaBadge(deltas.kerosene).replace(/<[^>]+>/g, '')}`;
            }
        }

        if (!filteredBranches.length) {
            branchBody.innerHTML = '<tr><td colspan="7" style="text-align:center; color:var(--text-muted,#64748b);">No matching branches found.</td></tr>';
            return;
        }

        const keyOrder = ['regular', 'premium', 'diesel', 'kerosene'];
        const ftByKey = {};
        fuelTypes.forEach(ft => { ftByKey[(ft.key_name || '').toLowerCase()] = ft; });

        branchBody.innerHTML = filteredBranches.map(b => {
            const cellsHtml = keyOrder.map(k => {
                const ft = ftByKey[k];
                if (!ft) return '<td>—</td>';
                const cell = b.fuels?.[String(ft.id)];
                if (!cell || cell.current_price === null || cell.current_price === undefined) {
                    return '<td style="color:var(--text-muted,#64748b);">—</td>';
                }
                const cur = Number(cell.current_price);
                const gKey = groupForKey(k);
                const d = deltas[gKey] || 0;
                const tr = trends[gKey] || 'STABLE';
                if (isDirectionOnly) {
                    return `<td>
                        <div style="font-weight:700;">₱${cur.toFixed(2)}</div>
                        <div style="font-size:0.72rem;">${formatTrendBadge(tr)}</div>
                    </td>`;
                }
                const proj = Math.max(10, Math.min(500, Number((cur + d).toFixed(2))));
                return `<td>
                    <div style="font-weight:700;">₱${proj.toFixed(2)}</div>
                    <div style="font-size:0.72rem; color:var(--text-muted,#64748b);">Now ₱${cur.toFixed(2)} (${formatFcDeltaBadge(d)})</div>
                </td>`;
            }).join('');

            return `<tr>
                <td><strong>${fcEsc(b.name)}</strong></td>
                <td><span class="hybrid-pill">${fcEsc(b.brand)}</span></td>
                <td>${fcEsc(b.area)}</td>
                ${cellsHtml}
            </tr>`;
        }).join('');
    }

    function populateForecastBreakdownFilters(data) {
        const brandSel = document.getElementById('fcBrandFilter');
        const areaSel = document.getElementById('fcAreaFilter');
        if (brandSel) {
            const prev = brandSel.value;
            const brands = (data.brand_forecasts || []).map(x => x.brand).filter(Boolean);
            brandSel.innerHTML = '<option value="">All Brands</option>' + brands.map(br => `<option value="${fcEsc(br)}">${fcEsc(br)}</option>`).join('');
            if (prev && brands.includes(prev)) brandSel.value = prev;
        }
        if (areaSel) {
            const prev = areaSel.value;
            const areas = data.areas || [];
            areaSel.innerHTML = '<option value="">All Areas</option>' + areas.map(ar => `<option value="${fcEsc(ar)}">${fcEsc(ar)}</option>`).join('');
            if (prev && areas.includes(prev)) areaSel.value = prev;
        }
    }

    async function loadAdminForecasts(skipAutoTrigger = false) {
        const message = document.getElementById('adminForecastMessage');
        const freshEl = document.getElementById('adminForecastFreshnessStatus');
        try {
            const response = await fetch('api/admin/forecasts.php?_t=' + Date.now(), {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json' }
            });
            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Unable to load forecasts.');
            }

            cachedForecastData = data;
            renderAutoForecastCards(data.forecasts || []);
            populateForecastBreakdownFilters(data);
            renderForecastBreakdown();

            const timestamps = (data.forecasts || []).map(item => item.updated_at).filter(Boolean).sort();
            document.getElementById('adminForecastLastUpdated').textContent = timestamps.length ? timestamps[timestamps.length - 1] : 'Not synced yet';
            if (freshEl) {
                freshEl.textContent = data.needs_auto_refresh
                    ? 'Stale / missing — auto-updating via ARIMA...'
                    : 'Up to date (Auto ARIMA active)';
                freshEl.style.color = data.needs_auto_refresh ? '#d97706' : '#22c55e';
            }
            if (message && !skipAutoTrigger) message.className = 'forecast-admin-message';

            if (!skipAutoTrigger && data.needs_auto_refresh && !autoArimaAttemptedThisLoad && !autoArimaInFlight) {
                autoArimaAttemptedThisLoad = true;
                runAdminArimaForecast(true);
            }
        } catch (error) {
            console.error('Admin forecast load error:', error);
            showAdminForecastMessage(error.message || 'Unable to load forecasts.', 'error');
        }
    }

    document.getElementById('fcBrandFilter')?.addEventListener('change', renderForecastBreakdown);
    document.getElementById('fcAreaFilter')?.addEventListener('change', renderForecastBreakdown);
    document.getElementById('fcBranchSearch')?.addEventListener('input', renderForecastBreakdown);

    async function runAdminArimaForecast(isAuto = false) {
        if (autoArimaInFlight) return;
        autoArimaInFlight = true;
        const btn = document.getElementById('runArimaForecastBtn');
        const freshEl = document.getElementById('adminForecastFreshnessStatus');
        const originalHTML = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = isAuto
                ? '<i class="fa-solid fa-spinner fa-spin"></i> Auto-Updating ARIMA...'
                : '<i class="fa-solid fa-spinner fa-spin"></i> Running ARIMA...';
        }
        if (freshEl) {
            freshEl.textContent = 'Running Render ARIMA forecast...';
            freshEl.style.color = '#3b82f6';
        }
        try {
            const response = await fetch('api/admin/run_price_forecast.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-Token': window.ADMIN_CSRF || document.getElementById('csrfToken').value
                }
            });
            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Unable to run ARIMA forecast.');
            }
            await loadAdminForecasts(true);
            showAdminForecastMessage(data.message || 'Automated ARIMA forecast updated.', 'success');
        } catch (error) {
            console.error('Admin ARIMA forecast error:', error);
            if (freshEl) {
                freshEl.textContent = isAuto ? 'Using last saved ARIMA (Render waking/offline)' : 'Sync failed';
                freshEl.style.color = '#d97706';
            }
            showAdminForecastMessage(error.message || 'Unable to run ARIMA forecast.', 'error');
        } finally {
            autoArimaInFlight = false;
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalHTML || '<i class="fa-solid fa-wand-magic-sparkles"></i> Sync ARIMA Now';
            }
        }
    }

</script>
<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.2/dist/jspdf.plugin.autotable.min.js"></script>
<script src="assets/js/pdf_reports.js?v=<?= @filemtime(__DIR__ . '/FrontEnd/assets/js/pdf_reports.js') ?: 1 ?>"></script>
<script src="assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/FrontEnd/assets/js/admin.js') ?: 1 ?>"></script>
<script src="assets/js/notifications.js"></script>
<script src="assets/js/admin_users_crud.js"></script>
</body>
</html>
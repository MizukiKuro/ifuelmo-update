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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/admin.css">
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
        .stat-icon.green { background: rgba(34,197,94,0.15); color: #22c55e; }
        .stat-icon.blue { background: rgba(59,130,246,0.15); color: #3b82f6; }
        .stat-icon.purple { background: rgba(139,92,246,0.15); color: #8b5cf6; }
        .stat-icon.yellow { background: rgba(234,179,8,0.15); color: #eab308; }
        .stat-icon.red { background: rgba(239,68,68,0.15); color: #ef4444; }
        .stat-card strong { display: block; font-size: 22px; font-weight: 800; line-height: 1; }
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

        .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.7); backdrop-filter: blur(4px); z-index: 20000; display: flex; align-items: center; justify-content: center; padding: 20px; opacity: 1; transition: opacity 0.2s ease; }
        .modal-overlay.hidden { opacity: 0; pointer-events: none; }
        .modal-card { background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--radius-card); padding: 24px; width: 100%; max-width: 420px; box-shadow: 0 20px 50px rgba(0,0,0,0.6); text-align: left; max-height: 90vh; overflow-y: auto; }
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
                <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:10px;">
                    <div>
                        <h3 style="margin:0 0 4px;">Online Baseline Price Sync (Hybrid)</h3>
                        <p style="margin:0; font-size:0.86rem; color:var(--text-muted,#64748b);">
                            Fetch Philippines benchmark pump prices online, adjust if needed for Cebu stations, and apply without overwriting manually edited station prices.
                        </p>
                    </div>
                    <button type="button" id="btnFetchOnlinePrices" class="btn-outline" onclick="Admin.fetchOnlinePricesPreview()">
                        <i class="fa-solid fa-cloud-arrow-down"></i> Fetch Online Prices
                    </button>
                </div>

                <div id="onlineSyncMeta" style="font-size:0.84rem; color:var(--text-muted,#64748b); padding:8px 12px; border-radius:8px; background:rgba(148,163,184,0.1); margin-bottom:12px;">
                    Click <strong>Fetch Online Prices</strong> to load online Philippines benchmark prices and Cebu station coverage.
                </div>

                <div id="onlineSyncInputs" style="display:grid; grid-template-columns:repeat(auto-fit,minmax(175px,1fr)); gap:12px; margin-bottom:14px;"></div>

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
         PAGE: PRICE FORECAST MANAGEMENT
         ============================================================ -->
    <div id="pageForecast" class="page">
        <div class="page-content">
            <div class="page-header-row">
                <div>
                    <h1 class="greeting">Price Forecast Management</h1>
                    <p class="subtext">Manage expected fuel price changes shown to users.</p>
                </div>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <button type="button" id="runArimaForecastBtn" class="btn-primary-green btn-sm" onclick="runAdminArimaForecast()">
                        <i class="fa-solid fa-wand-magic-sparkles"></i> Run ARIMA Forecast
                    </button>
                    <button type="button" class="btn-ghost btn-sm" onclick="loadAdminForecasts()">
                        <i class="fa-solid fa-rotate"></i> Refresh
                    </button>
                </div>
            </div>

            <div class="main-card forecast-admin-intro">
                <div class="forecast-admin-icon"><i class="fa-solid fa-chart-line"></i></div>
                <div>
                    <h3 class="card-title">Weekly Fuel Price Outlook</h3>
                    <p class="subtext-sm">Enter the expected rollback or increase amount per liter. These are forecast values and do not change actual station prices.</p>
                </div>
            </div>

            <div id="adminForecastMessage" class="forecast-admin-message" role="status" aria-live="polite"></div>

            <form id="adminForecastForm" autocomplete="off">
                <div class="forecast-admin-grid">
                    <section class="main-card forecast-admin-card">
                        <div class="forecast-admin-card-head">
                            <div class="forecast-admin-icon"><i class="fa-solid fa-gas-pump"></i></div>
                            <div><h3 class="card-title">Gasoline</h3><p class="subtext-sm">Regular and Premium</p></div>
                        </div>
                        <label for="forecastGasolineAmount">Change amount (₱ per liter)</label>
                        <input type="number" id="forecastGasolineAmount" min="0" max="999999.99" step="0.01" value="0.00" required>
                        <label for="forecastGasolineTrend">Forecast direction</label>
                        <select id="forecastGasolineTrend" required>
                            <option value="DECREASE">Rollback / Decrease</option>
                            <option value="INCREASE">Increase</option>
                            <option value="STABLE">Stable</option>
                        </select>
                        <label for="forecastGasolineDate">Effective date</label>
                        <input type="date" id="forecastGasolineDate" required>
                        <label class="forecast-admin-toggle"><input type="checkbox" id="forecastGasolineActive" checked> Display on user dashboard</label>
                    </section>

                    <section class="main-card forecast-admin-card">
                        <div class="forecast-admin-card-head">
                            <div class="forecast-admin-icon"><i class="fa-solid fa-gas-pump"></i></div>
                            <div><h3 class="card-title">Diesel</h3><p class="subtext-sm">Diesel fuel forecast</p></div>
                        </div>
                        <label for="forecastDieselAmount">Change amount (₱ per liter)</label>
                        <input type="number" id="forecastDieselAmount" min="0" max="999999.99" step="0.01" value="0.00" required>
                        <label for="forecastDieselTrend">Forecast direction</label>
                        <select id="forecastDieselTrend" required>
                            <option value="DECREASE">Rollback / Decrease</option>
                            <option value="INCREASE">Increase</option>
                            <option value="STABLE">Stable</option>
                        </select>
                        <label for="forecastDieselDate">Effective date</label>
                        <input type="date" id="forecastDieselDate" required>
                        <label class="forecast-admin-toggle"><input type="checkbox" id="forecastDieselActive" checked> Display on user dashboard</label>
                    </section>

                    <section class="main-card forecast-admin-card">
                        <div class="forecast-admin-card-head">
                            <div class="forecast-admin-icon"><i class="fa-solid fa-gas-pump"></i></div>
                            <div><h3 class="card-title">Kerosene</h3><p class="subtext-sm">Kerosene fuel forecast</p></div>
                        </div>
                        <label for="forecastKeroseneAmount">Change amount (₱ per liter)</label>
                        <input type="number" id="forecastKeroseneAmount" min="0" max="999999.99" step="0.01" value="0.00" required>
                        <label for="forecastKeroseneTrend">Forecast direction</label>
                        <select id="forecastKeroseneTrend" required>
                            <option value="DECREASE">Rollback / Decrease</option>
                            <option value="INCREASE">Increase</option>
                            <option value="STABLE">Stable</option>
                        </select>
                        <label for="forecastKeroseneDate">Effective date</label>
                        <input type="date" id="forecastKeroseneDate" required>
                        <label class="forecast-admin-toggle"><input type="checkbox" id="forecastKeroseneActive" checked> Display on user dashboard</label>
                    </section>
                </div>

                <div class="main-card forecast-admin-actions">
                    <div>
                        <h3 class="card-title">Save Forecast Changes</h3>
                        <p class="subtext-sm">All three fuel forecasts are saved together.</p>
                        <p class="subtext-sm">Last saved: <strong id="adminForecastLastUpdated">—</strong></p>
                    </div>
                    <button type="submit" id="saveAdminForecastBtn" class="btn-primary-green">
                        <i class="fa-solid fa-floppy-disk"></i> Save All Forecasts
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================
         PAGE 7: GENERATE REPORTS
         ============================================================ -->
    <div id="pageReports" class="page">
        <div class="page-content">
            <h1 class="greeting">Generate Reports</h1>
            <p class="subtext">Download system data in CSV format</p>

            <div class="main-card">
                <h3 class="card-title">Filter by Date (Optional)</h3>
                <div class="form-col-2" style="margin-top:10px; margin-bottom:20px;">
                    <div><label>Start Date</label><input type="date" id="reportStartDate" class="input-inline"></div>
                    <div><label>End Date</label><input type="date" id="reportEndDate" class="input-inline"></div>
                </div>

                <h3 class="card-title">Available Exports</h3>
                <div style="display:grid; grid-template-columns:1fr; gap:12px; margin-top:15px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; background:var(--bg-input); padding:16px; border-radius:8px; border:1px solid var(--border-light);">
                        <div>
                            <strong style="display:block; font-size:14px;">Registered Users</strong>
                            <span style="font-size:12px; color:var(--text-muted);">Name, Email, Role, Date Joined</span>
                        </div>
                        <button class="btn-primary-green btn-sm" onclick="Admin.downloadReport('users')"><i class="fa-solid fa-download"></i> Export</button>
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:center; background:var(--bg-input); padding:16px; border-radius:8px; border:1px solid var(--border-light);">
                        <div>
                            <strong style="display:block; font-size:14px;">Gas Stations & Prices</strong>
                            <span style="font-size:12px; color:var(--text-muted);">Station details and current fuel prices</span>
                        </div>
                        <button class="btn-primary-green btn-sm" onclick="Admin.downloadReport('stations')"><i class="fa-solid fa-download"></i> Export</button>
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:center; background:var(--bg-input); padding:16px; border-radius:8px; border:1px solid var(--border-light);">
                        <div>
                            <strong style="display:block; font-size:14px;">Price Requests History</strong>
                            <span style="font-size:12px; color:var(--text-muted);">All user suggestions, approved or declined</span>
                        </div>
                        <button class="btn-primary-green btn-sm" onclick="Admin.downloadReport('requests')"><i class="fa-solid fa-download"></i> Export</button>
                    </div>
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
    // ADMIN PRICE FORECAST MANAGEMENT
    // Uses api/admin/forecasts.php and the existing admin CSRF token.
    // ============================================================
    const adminForecastGroups = [
        { key: 'gasoline', prefix: 'forecastGasoline' },
        { key: 'diesel', prefix: 'forecastDiesel' },
        { key: 'kerosene', prefix: 'forecastKerosene' }
    ];

    function showAdminForecastMessage(message, type = 'success') {
        const box = document.getElementById('adminForecastMessage');
        if (!box) return;
        box.textContent = message;
        box.className = 'forecast-admin-message show ' + type;
    }

    function updateAdminForecastAmountState(group) {
        const trend = document.getElementById(group.prefix + 'Trend');
        const amount = document.getElementById(group.prefix + 'Amount');
        if (!trend || !amount) return;
        const stable = trend.value === 'STABLE';
        amount.disabled = stable;
        if (stable) amount.value = '0.00';
    }

    async function loadAdminForecasts() {
        const message = document.getElementById('adminForecastMessage');
        try {
            const response = await fetch('api/admin/forecasts.php', {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json' }
            });
            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Unable to load forecasts.');
            }

            (data.forecasts || []).forEach(item => {
                const group = adminForecastGroups.find(g => g.key === item.fuel_group);
                if (!group) return;
                document.getElementById(group.prefix + 'Amount').value = Number(item.amount).toFixed(2);
                document.getElementById(group.prefix + 'Trend').value = item.trend;
                document.getElementById(group.prefix + 'Date').value = item.effective_date || '';
                document.getElementById(group.prefix + 'Active').checked = Number(item.is_active) === 1;
                updateAdminForecastAmountState(group);
            });

            const timestamps = (data.forecasts || []).map(item => item.updated_at).filter(Boolean).sort();
            document.getElementById('adminForecastLastUpdated').textContent = timestamps.length ? timestamps[timestamps.length - 1] : 'Not saved yet';
            if (message) message.className = 'forecast-admin-message';
        } catch (error) {
            console.error('Admin forecast load error:', error);
            showAdminForecastMessage(error.message || 'Unable to load forecasts.', 'error');
        }
    }

    async function runAdminArimaForecast() {
        const btn = document.getElementById('runArimaForecastBtn');
        const originalHTML = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Running ARIMA...';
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
            await loadAdminForecasts();
            showAdminForecastMessage(data.message || 'ARIMA forecast updated.', 'success');
        } catch (error) {
            console.error('Admin ARIMA forecast error:', error);
            showAdminForecastMessage(error.message || 'Unable to run ARIMA forecast.', 'error');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalHTML;
            }
        }
    }

    adminForecastGroups.forEach(group => {
        const trend = document.getElementById(group.prefix + 'Trend');
        if (trend) trend.addEventListener('change', () => updateAdminForecastAmountState(group));
    });

    const adminForecastForm = document.getElementById('adminForecastForm');
    if (adminForecastForm) {
        adminForecastForm.addEventListener('submit', async function(event) {
            event.preventDefault();
            const button = document.getElementById('saveAdminForecastBtn');
            const originalHTML = button.innerHTML;
            const forecasts = [];

            for (const group of adminForecastGroups) {
                const amountInput = document.getElementById(group.prefix + 'Amount');
                const trendInput = document.getElementById(group.prefix + 'Trend');
                const dateInput = document.getElementById(group.prefix + 'Date');
                const activeInput = document.getElementById(group.prefix + 'Active');
                const amount = Number(amountInput.value);

                if (!Number.isFinite(amount) || amount < 0 || amount > 999999.99) {
                    showAdminForecastMessage('Enter a valid amount for ' + group.key + '.', 'error');
                    amountInput.focus();
                    return;
                }
                if (!dateInput.value) {
                    showAdminForecastMessage('Choose an effective date for ' + group.key + '.', 'error');
                    dateInput.focus();
                    return;
                }
                if (trendInput.value === 'STABLE' && amount !== 0) {
                    showAdminForecastMessage('Stable forecasts must have a zero amount.', 'error');
                    amountInput.focus();
                    return;
                }

                forecasts.push({
                    fuel_group: group.key,
                    trend: trendInput.value,
                    amount: amount,
                    effective_date: dateInput.value,
                    is_active: activeInput.checked ? 1 : 0
                });
            }

            button.disabled = true;
            button.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving...';

            try {
                const response = await fetch('api/admin/forecasts.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': window.ADMIN_CSRF || document.getElementById('csrfToken').value
                    },
                    body: JSON.stringify({ forecasts })
                });
                const data = await response.json();
                if (!response.ok || !data.success) {
                    throw new Error(data.message || 'Unable to save forecasts.');
                }
                showAdminForecastMessage(data.message || 'All forecasts saved successfully.', 'success');
                await loadAdminForecasts();
                showAdminForecastMessage(data.message || 'All forecasts saved successfully.', 'success');
            } catch (error) {
                console.error('Admin forecast save error:', error);
                showAdminForecastMessage(error.message || 'Unable to save forecasts.', 'error');
            } finally {
                button.disabled = false;
                button.innerHTML = originalHTML;
            }
        });
    }

</script>
<script src="assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/FrontEnd/assets/js/admin.js') ?: 1 ?>"></script>
<script src="assets/js/notifications.js"></script>
<script src="assets/js/admin_users_crud.js"></script>
</body>
</html>
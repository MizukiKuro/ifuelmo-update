<?php
// File: BackEnd/api/admin/reports.php
// Admin Reporting Module: Supports CSV (excel-compatible) & JSON payloads for PDF generation
// Report types: mis_report, executive_summary, audit_trail, users, stations, requests, evaluations
require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();

$type   = trim((string)($_GET['type'] ?? ''));
$format = strtolower(trim((string)($_GET['format'] ?? 'csv')));
$start  = trim((string)($_GET['start'] ?? ''));
$end    = trim((string)($_GET['end'] ?? ''));

if ($type === '') {
    if ($format === 'json') {
        admin_json(['success' => false, 'message' => 'Report type is required.'], 422);
    }
    die('Report type required.');
}

// Validate date range cleanly
$hasDateRange = ($start !== '' && $end !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end));
$startTs = $hasDateRange ? ($start . ' 00:00:00') : null;
$endTs   = $hasDateRange ? ($end . ' 23:59:59') : null;
$rangeLabel = $hasDateRange ? ($start . ' to ' . $end) : 'All-Time Records';

$dateWhere = static function (string $col) use ($hasDateRange): string {
    return $hasDateRange ? " AND {$col} >= ? AND {$col} <= ? " : "";
};
$dateParams = static function () use ($hasDateRange, $startTs, $endTs): array {
    return $hasDateRange ? [$startTs, $endTs] : [];
};

// ============================================================
// JSON MODE (Used by Admin PDF Reporting Module)
// ============================================================
if ($format === 'json') {
    try {
        $adminName = (string)($_SESSION['user_name'] ?? 'Administrator');
        $generatedAt = date('Y-m-d H:i:s');
        $meta = [
            'generated_at'  => $generatedAt,
            'generated_by'  => $adminName,
            'role'          => 'System Administrator',
            'date_range'    => $rangeLabel,
            'report_type'   => $type,
            'ref_id'        => 'IFM-ADM-' . strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $type), 0, 6)) . '-' . date('Ymd-His'),
        ];

        $buildReportModule = static function (string $moduleType) use (
            $pdo, $hasDateRange, $rangeLabel, $generatedAt, $dateWhere, $dateParams, $meta
        ): ?array {
            $meta['report_type'] = $moduleType;
            $meta['ref_id'] = 'IFM-ADM-' . strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $moduleType), 0, 6)) . '-' . date('Ymd-His');

            if ($moduleType === 'mis_report') {
            // 1. Station & Market Price Matrix
            $activeStations = (int)$pdo->query("SELECT COUNT(*) FROM stations WHERE status = 'active'")->fetchColumn();
            $totalStations  = (int)$pdo->query("SELECT COUNT(*) FROM stations")->fetchColumn();

            $fuelAverages = $pdo->query("
                SELECT ft.display_name AS fuel_name,
                       ROUND(AVG(fp.price), 2) AS avg_price,
                       ROUND(MIN(fp.price), 2) AS min_price,
                       ROUND(MAX(fp.price), 2) AS max_price,
                       COUNT(fp.id) AS station_rows,
                       SUM(CASE WHEN COALESCE(fp.is_manual_override, 1) = 1 THEN 1 ELSE 0 END) AS locked_rows
                FROM fuel_types ft
                LEFT JOIN fuel_prices fp ON fp.fuel_type_id = ft.id AND fp.price > 0
                WHERE ft.is_active = 1
                GROUP BY ft.id, ft.display_name, ft.sort_order
                ORDER BY ft.sort_order, ft.id
            ")->fetchAll(PDO::FETCH_ASSOC);

            $brandSummary = $pdo->query("
                SELECT COALESCE(NULLIF(TRIM(s.brand), ''), 'Independent') AS brand,
                       COUNT(DISTINCT s.id) AS branches,
                       ROUND(AVG(CASE WHEN LOWER(ft.key_name) = 'regular' THEN fp.price END), 2) AS avg_regular,
                       ROUND(AVG(CASE WHEN LOWER(ft.key_name) = 'premium' THEN fp.price END), 2) AS avg_premium,
                       ROUND(AVG(CASE WHEN LOWER(ft.key_name) = 'diesel' THEN fp.price END), 2) AS avg_diesel,
                       ROUND(AVG(CASE WHEN LOWER(ft.key_name) = 'kerosene' THEN fp.price END), 2) AS avg_kerosene
                FROM stations s
                LEFT JOIN fuel_prices fp ON fp.station_id = s.id AND fp.price > 0
                LEFT JOIN fuel_types ft ON ft.id = fp.fuel_type_id
                WHERE s.status = 'active'
                GROUP BY COALESCE(NULLIF(TRIM(s.brand), ''), 'Independent')
                ORDER BY branches DESC, brand ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            // 2. Crowd-Sourced Price Request Decisions
            $reqSql = "
                SELECT COUNT(*) AS total_req,
                       SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_req,
                       SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved_req,
                       SUM(CASE WHEN status = 'declined' THEN 1 ELSE 0 END) AS declined_req
                FROM fuel_price_requests
                WHERE 1=1 " . $dateWhere('created_at');
            $reqStmt = $pdo->prepare($reqSql);
            $reqStmt->execute($dateParams());
            $reqStats = $reqStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $totalReq = (int)($reqStats['total_req'] ?? 0);
            $appReq   = (int)($reqStats['approved_req'] ?? 0);
            $approvalRate = $totalReq > 0 ? round(($appReq / $totalReq) * 100, 1) : 0.0;

            // 3. Automated ARIMA Forecast Outlook
            $forecasts = $pdo->query("
                SELECT fuel_group, trend, effective_date, is_active, updated_at
                FROM fuel_forecasts
                ORDER BY FIELD(fuel_group, 'gasoline', 'diesel', 'kerosene')
            ")->fetchAll(PDO::FETCH_ASSOC);

            // 4. IoT Fleet Status
            $iotStats = $pdo->query("
                SELECT COUNT(*) AS total_devices,
                       SUM(CASE WHEN status = 'registered' THEN 1 ELSE 0 END) AS registered_devices,
                       SUM(CASE WHEN last_online_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 ELSE 0 END) AS active_24h
                FROM devices
            ")->fetch(PDO::FETCH_ASSOC) ?: [];

            // 5. Whole-System User Telemetry & ML Summary per Rider
            // Combines live GPS/IoT trip_segments and fuel_reading_history, rejecting slosh outliers outside 0.010-0.080 L/km
            $tsDateSql = $dateWhere('ts.created_at');
            $frDateSql = $dateWhere('created_at');
            $riderSummaryStmt = $pdo->prepare("
                SELECT u.name AS rider_name,
                       COALESCE(mc.vehicle, 'No Motorcycle') AS vehicle,
                       COALESCE(dv.iot_device, 'Unpaired') AS iot_device,
                       (COALESCE(ts_agg.readings, 0) + COALESCE(fr_agg.readings, 0)) AS readings,
                       ROUND(COALESCE(ts_agg.total_km, 0) + COALESCE(fr_agg.total_km, 0), 2) AS total_km,
                       ROUND(
                           (
                               COALESCE(ts_agg.rate_sum, 0) + COALESCE(fr_agg.rate_sum, 0)
                           ) / NULLIF(COALESCE(ts_agg.rate_cnt, 0) + COALESCE(fr_agg.rate_cnt, 0), 0),
                           4
                       ) AS avg_rate
                FROM users u
                LEFT JOIN (
                    SELECT userID,
                           MAX(CONCAT(brand, ' ', model)) AS vehicle,
                           MAX(NULLIF(tankCapacity, 0)) AS tank_cap
                    FROM motorcycles
                    GROUP BY userID
                ) mc ON mc.userID = u.id
                LEFT JOIN (
                    SELECT owner_id,
                           GROUP_CONCAT(DISTINCT device_id ORDER BY id DESC SEPARATOR ', ') AS iot_device
                    FROM devices
                    WHERE owner_id IS NOT NULL
                    GROUP BY owner_id
                ) dv ON dv.owner_id = u.id
                LEFT JOIN (
                    SELECT ts.user_id,
                           COUNT(*) AS readings,
                           COALESCE(SUM(ts.distance_km), 0) AS total_km,
                           COALESCE(SUM(
                               CASE WHEN ((ts.consumption_pct_per_km / 100.0) * COALESCE(m_cap.tank_cap, 4.2)) BETWEEN 0.010 AND 0.080
                                    THEN (ts.consumption_pct_per_km / 100.0) * COALESCE(m_cap.tank_cap, 4.2)
                                    ELSE 0 END
                           ), 0) AS rate_sum,
                           SUM(
                               CASE WHEN ((ts.consumption_pct_per_km / 100.0) * COALESCE(m_cap.tank_cap, 4.2)) BETWEEN 0.010 AND 0.080
                                    THEN 1 ELSE 0 END
                           ) AS rate_cnt
                    FROM trip_segments ts
                    LEFT JOIN (
                        SELECT userID, MAX(NULLIF(tankCapacity, 0)) AS tank_cap
                        FROM motorcycles
                        GROUP BY userID
                    ) m_cap ON m_cap.userID = ts.user_id
                    WHERE 1=1 {$tsDateSql}
                    GROUP BY ts.user_id
                ) ts_agg ON ts_agg.user_id = u.id
                LEFT JOIN (
                    SELECT user_id,
                           COUNT(*) AS readings,
                           COALESCE(SUM(segment_distance_km), 0) AS total_km,
                           COALESCE(SUM(CASE WHEN consumption_rate BETWEEN 0.010 AND 0.080 THEN consumption_rate ELSE 0 END), 0) AS rate_sum,
                           SUM(CASE WHEN consumption_rate BETWEEN 0.010 AND 0.080 THEN 1 ELSE 0 END) AS rate_cnt
                    FROM fuel_reading_history
                    WHERE 1=1 {$frDateSql}
                    GROUP BY user_id
                ) fr_agg ON fr_agg.user_id = u.id
                WHERE u.role = 'user'
                ORDER BY readings DESC, u.id DESC
                LIMIT 50
            ");
            $riderSummaryStmt->execute(array_merge($dateParams(), $dateParams()));
            $riderTelemetry = $riderSummaryStmt->fetchAll(PDO::FETCH_ASSOC);

            // Regular avg highlight
            $regAvg = '—';
            foreach ($fuelAverages as $fa) {
                if (strtolower((string)$fa['fuel_name']) === 'regular' && $fa['avg_price'] !== null) {
                    $regAvg = 'PHP ' . number_format((float)$fa['avg_price'], 2);
                    break;
                }
            }

            return [
                'meta'     => $meta,
                'category' => 'Whole-System Reporting Module · Management Information System (MIS) Report',
                'title'    => 'Whole-System Management Information System (MIS) Report',
                'subtitle' => 'Comprehensive decision-support overview across Admin operations and Rider telemetry: market benchmarks, ARIMA outlook, price governance, IoT fleet, and rider efficiency.',
                'kpis'     => [
                    ['label' => 'Active Stations', 'value' => $activeStations . ' / ' . $totalStations],
                    ['label' => 'Avg Regular Price', 'value' => $regAvg],
                    ['label' => 'Request Approval Rate', 'value' => $approvalRate . '% (' . $appReq . '/' . $totalReq . ')'],
                    ['label' => 'Registered IoT Units', 'value' => (int)($iotStats['registered_devices'] ?? 0) . ' / ' . (int)($iotStats['total_devices'] ?? 0)],
                ],
                'highlights' => [
                    "Market coverage spans {$activeStations} active gas stations monitored across brands and local branches.",
                    "Crowd-sourced pricing recorded {$totalReq} total submission(s) in range ({$appReq} approved, " . (int)($reqStats['pending_req'] ?? 0) . " pending review, " . (int)($reqStats['declined_req'] ?? 0) . " declined).",
                    "IoT fleet has " . (int)($iotStats['registered_devices'] ?? 0) . " paired ESP32 hardware unit(s), with " . (int)($iotStats['active_24h'] ?? 0) . " reporting telemetry within 24 hours across " . count($riderTelemetry) . " rider account(s).",
                ],
                'sections' => [
                    [
                        'heading' => '1. Fuel Market Benchmark Averages & Lock Protection',
                        'columns' => ['Fuel Type', 'Avg Price', 'Min Price', 'Max Price', 'Active Rows', 'Manual Locks'],
                        'rows'    => array_map(static fn($r) => [
                            (string)$r['fuel_name'],
                            $r['avg_price'] !== null ? 'PHP ' . number_format((float)$r['avg_price'], 2) : '—',
                            $r['min_price'] !== null ? 'PHP ' . number_format((float)$r['min_price'], 2) : '—',
                            $r['max_price'] !== null ? 'PHP ' . number_format((float)$r['max_price'], 2) : '—',
                            (string)(int)$r['station_rows'],
                            (string)(int)$r['locked_rows'],
                        ], $fuelAverages),
                    ],
                    [
                        'heading' => '2. Automated ARIMA Weekly Fuel Price Outlook',
                        'columns' => ['Fuel Group', 'Forecast Direction', 'Effective Date', 'Dashboard Status', 'Last Auto-Updated'],
                        'rows'    => array_map(static fn($r) => [
                            strtoupper((string)$r['fuel_group']),
                            strtoupper((string)$r['trend']),
                            (string)($r['effective_date'] ?: 'Next Rollout'),
                            ((int)($r['is_active'] ?? 0) === 1 ? 'Active' : 'Inactive'),
                            (string)($r['updated_at'] ?: '—'),
                        ], $forecasts),
                    ],
                    [
                        'heading' => '3. Station Network Averages by Brand',
                        'columns' => ['Brand', 'Branches', 'Avg Regular', 'Avg Premium', 'Avg Diesel', 'Avg Kerosene'],
                        'rows'    => array_map(static fn($r) => [
                            (string)$r['brand'],
                            (string)(int)$r['branches'],
                            $r['avg_regular'] !== null ? 'PHP ' . number_format((float)$r['avg_regular'], 2) : '—',
                            $r['avg_premium'] !== null ? 'PHP ' . number_format((float)$r['avg_premium'], 2) : '—',
                            $r['avg_diesel'] !== null ? 'PHP ' . number_format((float)$r['avg_diesel'], 2) : '—',
                            $r['avg_kerosene'] !== null ? 'PHP ' . number_format((float)$r['avg_kerosene'], 2) : '—',
                        ], $brandSummary),
                    ],
                    [
                        'heading' => '4. Rider Side Telemetry & IoT Utilization Summary',
                        'columns' => ['Rider', 'Motorcycle', 'IoT Device', 'Readings', 'Distance (km)', 'Avg Rate (L/km)'],
                        'rows'    => array_map(static fn($r) => [
                            (string)$r['rider_name'],
                            (string)$r['vehicle'],
                            (string)$r['iot_device'],
                            number_format((int)$r['readings']),
                            number_format((float)$r['total_km'], 2),
                            $r['avg_rate'] !== null ? number_format((float)$r['avg_rate'], 4) : '—',
                        ], $riderTelemetry),
                    ],
                ],
            ];
        }

        if ($moduleType === 'executive_summary') {
            $userStats = $pdo->query("
                SELECT COUNT(*) AS total_users,
                       SUM(CASE WHEN role = 'user' THEN 1 ELSE 0 END) AS riders,
                       SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) AS admins,
                       SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) AS verified
                FROM users
            ")->fetch(PDO::FETCH_ASSOC) ?: [];

            $newUsersStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE 1=1 " . $dateWhere('created_at'));
            $newUsersStmt->execute($dateParams());
            $newUsers = (int)$newUsersStmt->fetchColumn();

            $motoCount = (int)$pdo->query("SELECT COUNT(*) FROM motorcycles")->fetchColumn();

            $tsExecStmt = $pdo->prepare("
                SELECT COUNT(*) AS readings,
                       COALESCE(SUM(ts.distance_km), 0) AS total_km,
                       COALESCE(SUM(
                           CASE WHEN ((ts.consumption_pct_per_km / 100.0) * COALESCE(mc.tank_cap, 4.2)) BETWEEN 0.010 AND 0.080
                                THEN (ts.consumption_pct_per_km / 100.0) * COALESCE(mc.tank_cap, 4.2)
                                ELSE 0 END
                       ), 0) AS rate_sum,
                       SUM(
                           CASE WHEN ((ts.consumption_pct_per_km / 100.0) * COALESCE(mc.tank_cap, 4.2)) BETWEEN 0.010 AND 0.080
                                THEN 1 ELSE 0 END
                       ) AS rate_cnt
                FROM trip_segments ts
                LEFT JOIN (
                    SELECT userID, MAX(NULLIF(tankCapacity, 0)) AS tank_cap
                    FROM motorcycles
                    GROUP BY userID
                ) mc ON mc.userID = ts.user_id
                WHERE 1=1 " . $dateWhere('ts.created_at')
            );
            $tsExecStmt->execute($dateParams());
            $tsExec = $tsExecStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $frExecStmt = $pdo->prepare("
                SELECT COUNT(*) AS readings,
                       COALESCE(SUM(segment_distance_km), 0) AS total_km,
                       COALESCE(SUM(CASE WHEN consumption_rate BETWEEN 0.010 AND 0.080 THEN consumption_rate ELSE 0 END), 0) AS rate_sum,
                       SUM(CASE WHEN consumption_rate BETWEEN 0.010 AND 0.080 THEN 1 ELSE 0 END) AS rate_cnt
                FROM fuel_reading_history
                WHERE 1=1 " . $dateWhere('created_at')
            );
            $frExecStmt->execute($dateParams());
            $frExec = $frExecStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $totalReadings = (int)($tsExec['readings'] ?? 0) + (int)($frExec['readings'] ?? 0);
            $totalTrackedKm = (float)($tsExec['total_km'] ?? 0) + (float)($frExec['total_km'] ?? 0);
            $totalRateCnt = (int)($tsExec['rate_cnt'] ?? 0) + (int)($frExec['rate_cnt'] ?? 0);
            $combinedAvgRate = $totalRateCnt > 0
                ? round(((float)($tsExec['rate_sum'] ?? 0) + (float)($frExec['rate_sum'] ?? 0)) / $totalRateCnt, 4)
                : null;

            $telStats = [
                'readings' => $totalReadings,
                'total_km' => $totalTrackedKm,
                'avg_rate' => $combinedAvgRate,
            ];

            $mlStmt = $pdo->prepare("SELECT COUNT(*) FROM ml_predictions WHERE 1=1 " . $dateWhere('created_at'));
            $mlStmt->execute($dateParams());
            $mlRuns = (int)$mlStmt->fetchColumn();

            $reqStmt = $pdo->prepare("
                SELECT COUNT(*) AS total,
                       SUM(CASE WHEN status='approved' THEN 1 ELSE 0 END) AS approved,
                       SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pending,
                       SUM(CASE WHEN status='declined' THEN 1 ELSE 0 END) AS declined
                FROM fuel_price_requests
                WHERE 1=1 " . $dateWhere('created_at')
            );
            $reqStmt->execute($dateParams());
            $reqStats = $reqStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $evalSummary = null;
            try {
                $evalSummary = $pdo->query("
                    SELECT COUNT(*) AS respondents,
                           ROUND(AVG(reliability), 2) AS rel,
                           ROUND(AVG(accuracy), 2) AS acc,
                           ROUND(AVG(usability), 2) AS usa,
                           ROUND(AVG(usefulness), 2) AS usef,
                           ROUND(AVG(overall_acceptability), 2) AS overall
                    FROM system_evaluations
                ")->fetch(PDO::FETCH_ASSOC);
            } catch (Throwable $ignore) {
            }

            $recentActivityStmt = $pdo->prepare("
                SELECT a.action, COUNT(*) AS hits, MAX(a.created_at) AS last_event
                FROM activity_logs a
                WHERE 1=1 " . $dateWhere('a.created_at') . "
                GROUP BY a.action
                ORDER BY hits DESC
                LIMIT 15
            ");
            $recentActivityStmt->execute($dateParams());
            $activityBreakdown = $recentActivityStmt->fetchAll(PDO::FETCH_ASSOC);

            $sections = [
                [
                    'heading' => '1. Executive Performance Metrics Summary',
                    'columns' => ['System Domain', 'Key Performance Indicator', 'Observed Value'],
                    'rows'    => [
                        ['User Base', 'Total Accounts (Verified)', (int)($userStats['total_users'] ?? 0) . ' (' . (int)($userStats['verified'] ?? 0) . ' verified)'],
                        ['User Growth', 'Registrations in Selected Period', (string)$newUsers],
                        ['Vehicle Registry', 'Registered Motorcycles', (string)$motoCount],
                        ['Telemetry Pipeline', 'Fuel Telemetry Readings Logged', number_format((int)($telStats['readings'] ?? 0))],
                        ['Telemetry Distance', 'Total Distance Tracked (km)', number_format((float)($telStats['total_km'] ?? 0), 2) . ' km'],
                        ['Machine Learning', 'Random Forest Consumption Predictions', number_format($mlRuns)],
                        ['Price Governance', 'Approved / Pending / Declined Requests', (int)($reqStats['approved'] ?? 0) . ' / ' . (int)($reqStats['pending'] ?? 0) . ' / ' . (int)($reqStats['declined'] ?? 0)],
                    ],
                ],
                [
                    'heading' => '2. Top System Activity Events Breakdown',
                    'columns' => ['Event Action', 'Total Occurrences', 'Most Recent Event'],
                    'rows'    => array_map(static fn($r) => [
                        (string)$r['action'],
                        number_format((int)$r['hits']),
                        (string)($r['last_event'] ?: '—'),
                    ], $activityBreakdown),
                ],
            ];

            if ($evalSummary && (int)($evalSummary['respondents'] ?? 0) > 0) {
                $sections[] = [
                    'heading' => '3. User Acceptability Evaluation Summary (n=' . (int)$evalSummary['respondents'] . ')',
                    'columns' => ['Metric', 'Mean Rating (1-5 Scale)'],
                    'rows'    => [
                        ['Reliability', (string)$evalSummary['rel']],
                        ['Accuracy', (string)$evalSummary['acc']],
                        ['Usability', (string)$evalSummary['usa']],
                        ['Usefulness', (string)$evalSummary['usef']],
                        ['Overall Acceptability', (string)$evalSummary['overall']],
                    ],
                ];
            }

            return [
                'meta'     => $meta,
                'category' => 'Whole-System Reporting Module · Executive Summary / Summary Report',
                'title'    => 'Executive Summary Report',
                'subtitle' => 'High-level management overview of system adoption, IoT telemetry volume, AI prediction activity, and operational performance.',
                'kpis'     => [
                    ['label' => 'Registered Users', 'value' => (int)($userStats['total_users'] ?? 0) . ' (' . $newUsers . ' in range)'],
                    ['label' => 'Motorcycles Tracked', 'value' => (string)$motoCount],
                    ['label' => 'Telemetry Readings', 'value' => number_format((int)($telStats['readings'] ?? 0))],
                    ['label' => 'ML Forecasts Run', 'value' => number_format($mlRuns)],
                ],
                'highlights' => [
                    "Platform serves " . (int)($userStats['riders'] ?? 0) . " motorcycle rider(s) and " . (int)($userStats['admins'] ?? 0) . " administrator(s).",
                    "Telemetry pipeline captured " . number_format((float)($telStats['total_km'] ?? 0), 2) . " km across " . number_format((int)($telStats['readings'] ?? 0)) . " sensor/app log entries.",
                    "Average tracked fuel consumption rate: " . ($telStats['avg_rate'] !== null ? number_format((float)$telStats['avg_rate'], 4) . ' L/km' : 'N/A') . ".",
                ],
                'sections' => $sections,
            ];
        }

        if ($moduleType === 'audit_trail') {
            $admStmt = $pdo->prepare("
                SELECT l.id, l.created_at, COALESCE(u.name, CONCAT('Admin #', l.admin_id)) AS actor,
                       l.action, CONCAT(COALESCE(l.target_type, ''), CASE WHEN l.target_id IS NOT NULL THEN CONCAT(' #', l.target_id) ELSE '' END) AS target_label,
                       l.ip_address, l.details_json
                FROM admin_audit_log l
                LEFT JOIN users u ON u.id = l.admin_id
                WHERE 1=1 " . $dateWhere('l.created_at') . "
                ORDER BY l.created_at DESC, l.id DESC
                LIMIT 200
            ");
            $admStmt->execute($dateParams());
            $adminLogs = $admStmt->fetchAll(PDO::FETCH_ASSOC);

            $actStmt = $pdo->prepare("
                SELECT a.id, a.created_at, COALESCE(u.name, 'System / Guest') AS actor,
                       a.action, a.description, a.ip_address
                FROM activity_logs a
                LEFT JOIN users u ON u.id = a.user_id
                WHERE 1=1 " . $dateWhere('a.created_at') . "
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT 200
            ");
            $actStmt->execute($dateParams());
            $userLogs = $actStmt->fetchAll(PDO::FETCH_ASSOC);

            $priceChangeStmt = $pdo->prepare("
                SELECT fph.changed_at, s.name AS station_name, ft.display_name AS fuel_name,
                       fph.old_price, fph.new_price, fph.change_source, COALESCE(u.name, 'System') AS changed_by_name
                FROM fuel_price_history fph
                JOIN stations s ON s.id = fph.station_id
                JOIN fuel_types ft ON ft.id = fph.fuel_type_id
                LEFT JOIN users u ON u.id = fph.changed_by
                WHERE 1=1 " . $dateWhere('fph.changed_at') . "
                ORDER BY fph.changed_at DESC, fph.id DESC
                LIMIT 150
            ");
            $priceChangeStmt->execute($dateParams());
            $priceHistoryRows = $priceChangeStmt->fetchAll(PDO::FETCH_ASSOC);

            $formatJsonSummary = static function (?string $json): string {
                if (!$json) return '—';
                $dec = json_decode($json, true);
                if (!is_array($dec)) return substr($json, 0, 80);
                $parts = [];
                foreach ($dec as $k => $v) {
                    if (is_scalar($v)) {
                        $parts[] = $k . ': ' . $v;
                    }
                    if (count($parts) >= 3) break;
                }
                return $parts ? implode(', ', $parts) : substr($json, 0, 80);
            };

            return [
                'meta'     => $meta,
                'category' => 'Whole-System Reporting Module · Audit Trail & Activity Log',
                'title'    => 'Whole-System Audit Trail & Activity Log',
                'subtitle' => 'Detailed chronological record of administrator actions, rider system events, and fuel pump price updates (who did what and when).',
                'kpis'     => [
                    ['label' => 'Admin Audit Entries', 'value' => (string)count($adminLogs)],
                    ['label' => 'User Activity Events', 'value' => (string)count($userLogs)],
                    ['label' => 'Price Change Records', 'value' => (string)count($priceHistoryRows)],
                    ['label' => 'Filter Scope', 'value' => $rangeLabel],
                ],
                'highlights' => [
                    "Covers whole-system accountability across Admin actions (" . count($adminLogs) . "), Rider/User events (" . count($userLogs) . "), and Fuel Price ledger mutations (" . count($priceHistoryRows) . ").",
                    "Every administrative price sync, crowd-sourced request approval, device action, and user account event is attributed by actor, IP, and timestamp.",
                ],
                'sections' => [
                    [
                        'heading' => '1. Administrative Audit Trail (admin_audit_log)',
                        'columns' => ['Timestamp', 'Administrator', 'Action', 'Target', 'Summary Details', 'IP Address'],
                        'rows'    => array_map(static fn($r) => [
                            (string)$r['created_at'],
                            (string)$r['actor'],
                            (string)$r['action'],
                            trim((string)$r['target_label']) !== '' ? trim((string)$r['target_label']) : '—',
                            $formatJsonSummary($r['details_json'] ?? null),
                            (string)($r['ip_address'] ?: '—'),
                        ], $adminLogs),
                    ],
                    [
                        'heading' => '2. User & Rider System Activity Log (activity_logs)',
                        'columns' => ['Timestamp', 'User / Actor', 'Action', 'Description', 'IP Address'],
                        'rows'    => array_map(static fn($r) => [
                            (string)$r['created_at'],
                            (string)$r['actor'],
                            (string)$r['action'],
                            (string)($r['description'] ?: '—'),
                            (string)($r['ip_address'] ?: '—'),
                        ], $userLogs),
                    ],
                    [
                        'heading' => '3. Pump Price Change Audit Ledger (fuel_price_history)',
                        'columns' => ['Changed At', 'Station', 'Fuel', 'Old -> New', 'Source', 'Changed By'],
                        'rows'    => array_map(static fn($r) => [
                            (string)$r['changed_at'],
                            (string)$r['station_name'],
                            (string)$r['fuel_name'],
                            ($r['old_price'] !== null ? 'PHP ' . number_format((float)$r['old_price'], 2) : 'New') . ' -> PHP ' . number_format((float)$r['new_price'], 2),
                            (string)$r['change_source'],
                            (string)$r['changed_by_name'],
                        ], $priceHistoryRows),
                    ],
                ],
            ];
        }

        if ($moduleType === 'users') {
            $stmt = $pdo->prepare("SELECT id, name, email, role, status, is_verified, created_at FROM users WHERE 1=1 " . $dateWhere('created_at') . " ORDER BY id DESC LIMIT 500");
            $stmt->execute($dateParams());
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'meta'     => $meta,
                'category' => 'Data Export / PDF Export Feature · Account Directory',
                'title'    => 'Registered Users Report',
                'subtitle' => 'Directory of registered platform accounts, verification status, roles, and registration dates.',
                'kpis'     => [
                    ['label' => 'Users Exported', 'value' => (string)count($rows)],
                    ['label' => 'Verified', 'value' => (string)count(array_filter($rows, static fn($r) => (int)($r['is_verified'] ?? 0) === 1))],
                    ['label' => 'Administrators', 'value' => (string)count(array_filter($rows, static fn($r) => ($r['role'] ?? '') === 'admin'))],
                    ['label' => 'Date Range', 'value' => $rangeLabel],
                ],
                'highlights' => ["Compiled directly from live database account records for management review."],
                'sections' => [[
                    'heading' => 'Registered System Accounts',
                    'columns' => ['ID', 'Name', 'Email', 'Role', 'Status', 'Verified', 'Date Joined'],
                    'rows'    => array_map(static fn($r) => [
                        (string)$r['id'],
                        (string)$r['name'],
                        (string)$r['email'],
                        strtoupper((string)$r['role']),
                        ucfirst((string)($r['status'] ?? 'active')),
                        ((int)($r['is_verified'] ?? 0) === 1 ? 'Yes' : 'No'),
                        (string)$r['created_at'],
                    ], $rows),
                ]],
            ];
        }

        if ($moduleType === 'stations') {
            $rows = $pdo->query("
                SELECT s.id, s.name, COALESCE(NULLIF(TRIM(s.brand), ''), 'Independent') AS brand,
                       s.address, ft.display_name AS fuel_name, fp.price,
                       COALESCE(fp.is_manual_override, 0) AS is_locked, fp.updated_at
                FROM stations s
                LEFT JOIN fuel_prices fp ON fp.station_id = s.id
                LEFT JOIN fuel_types ft ON ft.id = fp.fuel_type_id
                WHERE s.status = 'active'
                ORDER BY s.name ASC, ft.sort_order ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            $uniqueStations = count(array_unique(array_column($rows, 'id')));
            return [
                'meta'     => $meta,
                'category' => 'Data Export / PDF Export Feature · Fuel Market Catalog',
                'title'    => 'Gas Stations & Fuel Prices Report',
                'subtitle' => 'Active monitored fuel stations, current pump prices, lock status, and last sync timestamps.',
                'kpis'     => [
                    ['label' => 'Active Stations', 'value' => (string)$uniqueStations],
                    ['label' => 'Fuel Price Rows', 'value' => (string)count($rows)],
                    ['label' => 'Protected Locks', 'value' => (string)count(array_filter($rows, static fn($r) => $r['price'] !== null && (int)$r['is_locked'] === 1))],
                    ['label' => 'Snapshot Time', 'value' => $generatedAt],
                ],
                'highlights' => ["Reflects current active station prices and manual override protection flags."],
                'sections' => [[
                    'heading' => 'Active Stations & Pump Price Schedule',
                    'columns' => ['Station', 'Brand', 'Fuel Type', 'Current Price', 'Lock Mode', 'Updated At'],
                    'rows'    => array_map(static fn($r) => [
                        (string)$r['name'],
                        (string)$r['brand'],
                        (string)($r['fuel_name'] ?: '—'),
                        $r['price'] !== null ? 'PHP ' . number_format((float)$r['price'], 2) : 'Not set',
                        $r['price'] !== null ? ((int)$r['is_locked'] === 1 ? 'Locked' : 'Auto Sync') : '—',
                        (string)($r['updated_at'] ?: '—'),
                    ], $rows),
                ]],
            ];
        }

        if ($moduleType === 'requests') {
            $stmt = $pdo->prepare("
                SELECT r.id, r.created_at, u.name AS user_name, s.name AS station_name,
                       ft.display_name AS fuel_name, r.current_price_at_submit, r.suggested_price,
                       r.status, r.decline_reason
                FROM fuel_price_requests r
                JOIN users u ON u.id = r.user_id
                JOIN stations s ON s.id = r.station_id
                JOIN fuel_types ft ON ft.id = r.fuel_type_id
                WHERE 1=1 " . $dateWhere('r.created_at') . "
                ORDER BY r.id DESC
                LIMIT 500
            ");
            $stmt->execute($dateParams());
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'meta'     => $meta,
                'category' => 'Data Export / PDF Export Feature · Price Governance Log',
                'title'    => 'Crowd-Sourced Price Requests Report',
                'subtitle' => 'History of user-submitted fuel price suggestions, review decisions, and remarks.',
                'kpis'     => [
                    ['label' => 'Total Requests', 'value' => (string)count($rows)],
                    ['label' => 'Approved', 'value' => (string)count(array_filter($rows, static fn($r) => $r['status'] === 'approved'))],
                    ['label' => 'Pending', 'value' => (string)count(array_filter($rows, static fn($r) => $r['status'] === 'pending'))],
                    ['label' => 'Declined', 'value' => (string)count(array_filter($rows, static fn($r) => $r['status'] === 'declined'))],
                ],
                'highlights' => ["Summarizes rider-submitted pump price verifications and administrative moderation outcomes."],
                'sections' => [[
                    'heading' => 'Price Request Moderation Records',
                    'columns' => ['ID', 'Submitted', 'Rider', 'Station', 'Fuel', 'Prev -> Suggested', 'Status'],
                    'rows'    => array_map(static fn($r) => [
                        '#' . (int)$r['id'],
                        (string)$r['created_at'],
                        (string)$r['user_name'],
                        (string)$r['station_name'],
                        (string)$r['fuel_name'],
                        'PHP ' . number_format((float)$r['current_price_at_submit'], 2) . ' -> PHP ' . number_format((float)$r['suggested_price'], 2),
                        strtoupper((string)$r['status']) . ($r['status'] === 'declined' && !empty($r['decline_reason']) ? ' (' . substr((string)$r['decline_reason'], 0, 35) . ')' : ''),
                    ], $rows),
                ]],
            ];
        }

            return null;
        };

        if ($type === 'combined') {
            $allowed = ['mis_report', 'executive_summary', 'audit_trail', 'users', 'stations', 'requests'];
            $requestedRaw = explode(',', (string)($_GET['modules'] ?? ''));
            $selectedModules = [];
            foreach ($requestedRaw as $rawM) {
                $cleanM = trim($rawM);
                if (in_array($cleanM, $allowed, true) && !in_array($cleanM, $selectedModules, true)) {
                    $selectedModules[] = $cleanM;
                }
            }
            if (empty($selectedModules)) {
                admin_json(['success' => false, 'message' => 'Select at least one report section to generate a PDF.'], 422);
            }
            $compiledReports = [];
            foreach ($selectedModules as $mod) {
                $built = $buildReportModule($mod);
                if ($built !== null) {
                    $compiledReports[] = $built;
                }
            }
            if (count($compiledReports) === 1) {
                admin_json(['success' => true, 'combined' => false, 'report' => $compiledReports[0]]);
            }
            admin_json([
                'success'  => true,
                'combined' => true,
                'meta'     => $meta,
                'reports'  => $compiledReports,
            ]);
        }

        $singleReport = $buildReportModule($type);
        if ($singleReport !== null) {
            admin_json(['success' => true, 'combined' => false, 'report' => $singleReport]);
        }

        admin_json(['success' => false, 'message' => 'Unknown report type.'], 422);
    } catch (Throwable $e) {
        admin_json(['success' => false, 'message' => 'Unable to compile report: ' . $e->getMessage()], 500);
    }
}

// ============================================================
// CSV DOWNLOAD MODE (Preserved for spreadsheet compatibility)
// ============================================================
$dateSql = $hasDateRange ? " AND created_at >= ? AND created_at <= ?" : "";
$params = $dateParams();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="report_' . preg_replace('/[^a-z0-9_-]/i', '', $type) . '_' . date('Ymd') . '.csv"');

$output = fopen('php://output', 'w');

try {
    if ($type === 'users') {
        fputcsv($output, ['ID', 'Name', 'Email', 'Role', 'Date Joined']);
        $sql = "SELECT id, name, email, role, created_at FROM users WHERE 1=1 $dateSql ORDER BY id DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($output, $row);
        }
    } elseif ($type === 'stations') {
        fputcsv($output, ['Station ID', 'Name', 'Brand', 'Address', 'Fuel Type', 'Current Price', 'Last Updated']);
        $sql = "
            SELECT s.id, s.name, s.brand, s.address, ft.display_name, fp.price, fp.updated_at
            FROM stations s
            LEFT JOIN fuel_prices fp ON fp.station_id = s.id
            LEFT JOIN fuel_types ft ON ft.id = fp.fuel_type_id
            WHERE s.status = 'active'
            ORDER BY s.name ASC, ft.sort_order ASC
        ";
        $stmt = $pdo->query($sql);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($output, $row);
        }
    } elseif ($type === 'requests') {
        fputcsv($output, ['Request ID', 'Date', 'User', 'Station', 'Fuel Type', 'Current Price', 'Suggested Price', 'Status', 'Decline Reason']);
        $reqDateSql = $hasDateRange ? " AND r.created_at >= ? AND r.created_at <= ?" : "";
        $sql = "
            SELECT r.id, r.created_at, u.name AS user_name, s.name AS station_name, 
                   ft.display_name AS fuel_name, r.current_price_at_submit, r.suggested_price, 
                   r.status, r.decline_reason
            FROM fuel_price_requests r
            JOIN users u ON u.id = r.user_id
            JOIN stations s ON s.id = r.station_id
            JOIN fuel_types ft ON ft.id = r.fuel_type_id
            WHERE 1=1 $reqDateSql
            ORDER BY r.id DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($output, $row);
        }
    } elseif ($type === 'evaluations') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS system_evaluations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                respondent_role VARCHAR(60) NOT NULL DEFAULT 'Motorcycle Rider (Gun-ob)',
                reliability TINYINT NOT NULL,
                accuracy TINYINT NOT NULL,
                usability TINYINT NOT NULL,
                usefulness TINYINT NOT NULL,
                overall_acceptability DECIMAL(4,2) NOT NULL,
                comments TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_eval_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        fputcsv($output, ['Eval ID', 'Submitted At', 'Rider Name', 'Role / Location', 'Reliability (1-5)', 'Accuracy (1-5)', 'Usability (1-5)', 'Usefulness (1-5)', 'Overall Acceptability', 'Comments']);
        $evalDateSql = $hasDateRange ? " AND e.created_at >= ? AND e.created_at <= ?" : "";
        $sql = "
            SELECT e.id, e.created_at, COALESCE(u.name, CONCAT('User #', e.user_id)) AS rider_name,
                   e.respondent_role, e.reliability, e.accuracy, e.usability, e.usefulness,
                   e.overall_acceptability, e.comments
            FROM system_evaluations e
            LEFT JOIN users u ON u.id = e.user_id
            WHERE 1=1 $evalDateSql
            ORDER BY e.id DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($output, $row);
        }
    }

    fclose($output);
    exit;
} catch (Throwable $e) {
    fputcsv($output, ['Error generating report', $e->getMessage()]);
    fclose($output);
    exit;
}

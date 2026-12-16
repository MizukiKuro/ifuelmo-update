<?php
// File: BackEnd/api/admin/sync_online_prices.php
// Hybrid Online Baseline Fuel Price Preview & Sync with Manual Override Protection
require_once __DIR__ . '/../../includes/admin_helpers.php';
$adminId = require_admin();
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/ml_client.php';

$method = $_SERVER['REQUEST_METHOD'];

function check_sync_csrf(): void
{
    $sentToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ($_GET['csrf_token'] ?? ''));
    if (!empty($_SESSION['admin_csrf']) && !empty($sentToken)) {
        if (!hash_equals($_SESSION['admin_csrf'], $sentToken)) {
            admin_json(['success' => false, 'message' => 'CSRF token invalid.'], 419);
        }
    }
}

try {
    ensure_ifuelmo_schema_integrity($pdo);

    if ($method === 'GET') {
        $fuelTypes = $pdo->query(
            "SELECT id, key_name, display_name FROM fuel_types WHERE is_active = 1 ORDER BY sort_order, id"
        )->fetchAll(PDO::FETCH_ASSOC);

        $stations = $pdo->query(
            "SELECT id, name, brand, address FROM stations WHERE status = 'active' ORDER BY name ASC, id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
        $activeStations = count($stations);

        $priceRows = $pdo->query(
            "SELECT station_id, fuel_type_id, price, price_source, is_manual_override, updated_at
             FROM fuel_prices"
        )->fetchAll(PDO::FETCH_ASSOC);

        $activeStationIdSet = [];
        foreach ($stations as $st) {
            $activeStationIdSet[(int)$st['id']] = true;
        }

        $priceMap = [];
        $totalRows = 0;
        $manualOverrides = 0;
        $onlineSynced = 0;
        foreach ($priceRows as $pr) {
            $sid = (int)$pr['station_id'];
            $fid = (int)$pr['fuel_type_id'];
            $pVal = round((float)$pr['price'], 2);
            if ($pVal <= 0) {
                continue;
            }
            $isManual = (int)($pr['is_manual_override'] ?? 1);
            $priceMap[$sid][$fid] = [
                'price'              => $pVal,
                'price_source'       => (string)($pr['price_source'] ?? 'admin_manual'),
                'is_manual_override' => $isManual,
                'updated_at'         => $pr['updated_at'] ?? null,
            ];
            if (isset($activeStationIdSet[$sid])) {
                $totalRows++;
                if ($isManual === 1) {
                    $manualOverrides++;
                } else {
                    $onlineSynced++;
                }
            }
        }
        $expectedPairs = $activeStations * count($fuelTypes);

        $market = ml_fetch_ph_market_prices($pdo);
        $onlinePrices = is_array($market['prices'] ?? null) ? $market['prices'] : [];
        $localAvgs = is_array($market['local_averages'] ?? null) ? $market['local_averages'] : [];
        $marketPct = isset($market['market_pct_change']) && is_numeric($market['market_pct_change'])
            ? (float)$market['market_pct_change']
            : null;

        $mergedTypes = [];
        $typeById = [];
        foreach ($fuelTypes as $ft) {
            $fid = (int)$ft['id'];
            $k = strtolower((string)$ft['key_name']);
            $onlineVal = isset($onlinePrices[$k]) ? round((float)$onlinePrices[$k], 2) : null;
            $localVal = isset($localAvgs[$k]) ? round((float)$localAvgs[$k], 2) : null;
            $row = [
                'id'              => $fid,
                'key_name'        => $ft['key_name'],
                'display_name'    => $ft['display_name'],
                'online_price'    => $onlineVal,
                'local_average'   => $localVal,
                'suggested_price' => $onlineVal ?? $localVal,
            ];
            $mergedTypes[] = $row;
            $typeById[$fid] = $row;
        }

        // Normalize brands & areas and accumulate brand-level stats
        $brandBuckets = [];
        $stationMeta = [];
        $areasSet = [];

        foreach ($stations as $st) {
            $sid = (int)$st['id'];
            $name = (string)$st['name'];
            $normBrand = ifuelmo_normalize_station_brand($st['brand'] ?? null, $name);
            $area = ifuelmo_extract_station_area($st['address'] ?? null, $name);
            $areasSet[$area] = true;

            $stationMeta[$sid] = [
                'id'        => $sid,
                'name'      => $name,
                'brand'     => $normBrand,
                'raw_brand' => $st['brand'] ?? null,
                'area'      => $area,
                'address'   => $st['address'] ?? '',
            ];

            if (!isset($brandBuckets[$normBrand])) {
                $brandBuckets[$normBrand] = [
                    'brand'              => $normBrand,
                    'station_count'      => 0,
                    'manual_overrides'   => 0,
                    'online_synced_rows' => 0,
                    'present_pairs'      => 0,
                    'areas'              => [],
                    'sums'               => [],
                    'counts'             => [],
                ];
            }

            $brandBuckets[$normBrand]['station_count']++;
            $brandBuckets[$normBrand]['areas'][$area] = true;

            foreach ($typeById as $fid => $ftMeta) {
                $existing = $priceMap[$sid][$fid] ?? null;
                if ($existing !== null) {
                    $brandBuckets[$normBrand]['present_pairs']++;
                    $brandBuckets[$normBrand]['sums'][$fid] = ($brandBuckets[$normBrand]['sums'][$fid] ?? 0.0) + $existing['price'];
                    $brandBuckets[$normBrand]['counts'][$fid] = ($brandBuckets[$normBrand]['counts'][$fid] ?? 0) + 1;
                    if ($existing['is_manual_override'] === 1) {
                        $brandBuckets[$normBrand]['manual_overrides']++;
                    } else {
                        $brandBuckets[$normBrand]['online_synced_rows']++;
                    }
                }
            }
        }

        // Build Brand-Tiered Hybrid summaries
        ksort($brandBuckets, SORT_NATURAL | SORT_FLAG_CASE);
        $brandSummaries = [];
        $brandFuelLookup = [];

        foreach ($brandBuckets as $brandName => $bucket) {
            $areasForBrand = array_keys($bucket['areas']);
            sort($areasForBrand, SORT_NATURAL | SORT_FLAG_CASE);
            $brandFuelList = [];

            foreach ($typeById as $fid => $ftMeta) {
                $cnt = (int)($bucket['counts'][$fid] ?? 0);
                $brandAvg = $cnt > 0 ? round($bucket['sums'][$fid] / $cnt, 2) : null;
                $onlineVal = $ftMeta['online_price'];
                $localVal = $ftMeta['local_average'];

                // Preserve each brand's Cebu spread around the local average
                $spread = 0.0;
                if ($brandAvg !== null && $localVal !== null) {
                    $spread = round(max(-8.0, min(8.0, $brandAvg - $localVal)), 2);
                }

                if ($onlineVal !== null) {
                    if ($brandAvg !== null && $localVal !== null) {
                        $brandHybrid = round(max(10.0, min(500.0, $onlineVal + $spread)), 2);
                    } elseif ($brandAvg !== null && $marketPct !== null) {
                        $brandHybrid = round(max(10.0, min(500.0, $brandAvg * (1.0 + ($marketPct / 100.0)))), 2);
                    } else {
                        $brandHybrid = $onlineVal;
                    }
                } elseif ($brandAvg !== null) {
                    $brandHybrid = $marketPct !== null
                        ? round(max(10.0, min(500.0, $brandAvg * (1.0 + ($marketPct / 100.0)))), 2)
                        : $brandAvg;
                } else {
                    $brandHybrid = $localVal;
                }

                $brandFuelEntry = [
                    'fuel_type_id'    => $fid,
                    'key_name'        => $ftMeta['key_name'],
                    'display_name'    => $ftMeta['display_name'],
                    'brand_average'   => $brandAvg,
                    'cebu_spread'     => $spread,
                    'uniform_price'   => $ftMeta['suggested_price'],
                    'suggested_price' => $brandHybrid,
                ];
                $brandFuelList[(string)$fid] = $brandFuelEntry;
                $brandFuelLookup[$brandName][$fid] = $brandFuelEntry;
            }

            $expectedBrandPairs = $bucket['station_count'] * count($typeById);
            $brandSummaries[] = [
                'brand'              => $brandName,
                'station_count'      => $bucket['station_count'],
                'areas'              => $areasForBrand,
                'manual_overrides'   => $bucket['manual_overrides'],
                'online_synced_rows' => $bucket['online_synced_rows'],
                'missing_pairs'      => max(0, $expectedBrandPairs - $bucket['present_pairs']),
                'fuels'              => $brandFuelList,
            ];
        }

        // Build per-branch preview rows with brand & branch hybrid suggestions
        $branches = [];
        foreach ($stationMeta as $sid => $meta) {
            $brandName = $meta['brand'];
            $fuelsForBranch = [];

            foreach ($typeById as $fid => $ftMeta) {
                $existing = $priceMap[$sid][$fid] ?? null;
                $currentPrice = $existing ? $existing['price'] : null;
                $brandSuggested = $brandFuelLookup[$brandName][$fid]['suggested_price'] ?? $ftMeta['suggested_price'];
                $uniformSuggested = $ftMeta['suggested_price'];

                $onlineVal = $ftMeta['online_price'];
                $localVal = $ftMeta['local_average'];
                if ($currentPrice !== null) {
                    if ($onlineVal !== null && $localVal !== null) {
                        $marketDelta = max(-8.0, min(8.0, $onlineVal - $localVal));
                        $branchSuggested = round(max(10.0, min(500.0, $currentPrice + $marketDelta)), 2);
                    } elseif ($marketPct !== null) {
                        $branchSuggested = round(max(10.0, min(500.0, $currentPrice * (1.0 + ($marketPct / 100.0)))), 2);
                    } else {
                        $branchSuggested = $brandSuggested ?? $currentPrice;
                    }
                } else {
                    $branchSuggested = $brandSuggested ?? $uniformSuggested;
                }

                $fuelsForBranch[(string)$fid] = [
                    'fuel_type_id'       => $fid,
                    'key_name'           => $ftMeta['key_name'],
                    'current_price'      => $currentPrice,
                    'price_source'       => $existing['price_source'] ?? null,
                    'is_manual_override' => $existing ? $existing['is_manual_override'] : null,
                    'updated_at'         => $existing['updated_at'] ?? null,
                    'brand_suggested'    => $brandSuggested,
                    'branch_suggested'   => $branchSuggested,
                    'uniform_suggested'  => $uniformSuggested,
                ];
            }

            $meta['fuels'] = $fuelsForBranch;
            $branches[] = $meta;
        }

        $areasList = array_keys($areasSet);
        sort($areasList, SORT_NATURAL | SORT_FLAG_CASE);

        admin_json([
            'success'           => true,
            'online_available'  => (bool)($market['online_available'] ?? false),
            'source'            => $market['source'] ?? 'unavailable',
            'fetched_at_utc'    => $market['fetched_at_utc'] ?? null,
            'market_pct_change' => $market['market_pct_change'] ?? null,
            'error'             => $market['error'] ?? null,
            'fuel_types'        => $mergedTypes,
            'areas'             => $areasList,
            'brand_summaries'   => $brandSummaries,
            'branches'          => $branches,
            'stats'             => [
                'active_stations'    => $activeStations,
                'total_rows'         => $totalRows,
                'manual_overrides'   => $manualOverrides,
                'online_synced_rows' => $onlineSynced,
                'missing_pairs'      => max(0, $expectedPairs - $totalRows),
            ],
        ]);
    }

    if ($method === 'POST') {
        check_sync_csrf();
        $b = body();
        $mode = (string)($b['mode'] ?? 'fill_missing');
        if (!in_array($mode, ['fill_missing', 'update_unlocked', 'overwrite_all'], true)) {
            admin_json(['success' => false, 'message' => 'Invalid sync mode'], 422);
        }

        $scopeType = (string)($b['scope_type'] ?? 'all');
        if (!in_array($scopeType, ['all', 'brand', 'area', 'branches'], true)) {
            admin_json(['success' => false, 'message' => 'Invalid scope type'], 422);
        }

        $fuelTypes = $pdo->query(
            "SELECT id, key_name FROM fuel_types WHERE is_active = 1"
        )->fetchAll(PDO::FETCH_ASSOC);

        $idByKey = [];
        $validIds = [];
        foreach ($fuelTypes as $ft) {
            $fid = (int)$ft['id'];
            $validIds[$fid] = true;
            $idByKey[strtolower((string)$ft['key_name'])] = $fid;
        }

        $normalizeFuelPriceMap = static function ($rawMap) use ($validIds, $idByKey): array {
            $out = [];
            if (!is_array($rawMap)) {
                return $out;
            }
            foreach ($rawMap as $k => $val) {
                if ($val === '' || $val === null || !is_numeric($val)) {
                    continue;
                }
                $num = round((float)$val, 2);
                if ($num < 10.0 || $num > 500.0) {
                    continue;
                }
                $fid = is_numeric($k) ? (int)$k : ($idByKey[strtolower((string)$k)] ?? 0);
                if ($fid > 0 && isset($validIds[$fid])) {
                    $out[$fid] = $num;
                }
            }
            return $out;
        };

        $priceByTypeId = $normalizeFuelPriceMap($b['prices'] ?? []);

        $brandPricesMap = [];
        if (is_array($b['brand_prices'] ?? null)) {
            foreach ($b['brand_prices'] as $brandKey => $rawMap) {
                $brandClean = strtolower(trim((string)$brandKey));
                if ($brandClean === '') {
                    continue;
                }
                $normMap = $normalizeFuelPriceMap($rawMap);
                if (!empty($normMap)) {
                    $brandPricesMap[$brandClean] = $normMap;
                }
            }
        }

        $stationPricesMap = [];
        if (is_array($b['station_prices'] ?? null)) {
            foreach ($b['station_prices'] as $sidKey => $rawMap) {
                $sid = (int)$sidKey;
                if ($sid <= 0) {
                    continue;
                }
                $normMap = $normalizeFuelPriceMap($rawMap);
                if (!empty($normMap)) {
                    $stationPricesMap[$sid] = $normMap;
                }
            }
        }

        if (empty($priceByTypeId) && empty($brandPricesMap) && empty($stationPricesMap)) {
            admin_json(['success' => false, 'message' => 'Please enter at least one valid fuel price (₱10–₱500).'], 422);
        }

        $allStations = $pdo->query(
            "SELECT id, name, brand, address FROM stations WHERE status = 'active' ORDER BY id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        if (empty($allStations)) {
            admin_json(['success' => false, 'message' => 'No active stations found to sync.'], 404);
        }

        $targetBrands = [];
        if (is_array($b['brands'] ?? null)) {
            foreach ($b['brands'] as $br) {
                $clean = strtolower(trim((string)$br));
                if ($clean !== '') {
                    $targetBrands[$clean] = true;
                }
            }
        }
        $targetAreas = [];
        if (is_array($b['areas'] ?? null)) {
            foreach ($b['areas'] as $ar) {
                $clean = strtolower(trim((string)$ar));
                if ($clean !== '') {
                    $targetAreas[$clean] = true;
                }
            }
        }
        $targetStationSet = [];
        if (is_array($b['station_ids'] ?? null)) {
            foreach ($b['station_ids'] as $sidRaw) {
                $sid = (int)$sidRaw;
                if ($sid > 0) {
                    $targetStationSet[$sid] = true;
                }
            }
        }

        if ($scopeType === 'brand' && empty($targetBrands)) {
            admin_json(['success' => false, 'message' => 'Select at least one brand to sync.'], 422);
        }
        if ($scopeType === 'area' && empty($targetAreas)) {
            admin_json(['success' => false, 'message' => 'Select at least one area to sync.'], 422);
        }
        if ($scopeType === 'branches' && empty($targetStationSet)) {
            admin_json(['success' => false, 'message' => 'Select at least one branch/station to sync.'], 422);
        }

        $targetStations = [];
        foreach ($allStations as $st) {
            $sid = (int)$st['id'];
            $normBrand = ifuelmo_normalize_station_brand($st['brand'] ?? null, (string)$st['name']);
            $area = ifuelmo_extract_station_area($st['address'] ?? null, (string)$st['name']);

            if ($scopeType === 'brand' && !isset($targetBrands[strtolower($normBrand)])) {
                continue;
            }
            if ($scopeType === 'area' && !isset($targetAreas[strtolower($area)])) {
                continue;
            }
            if ($scopeType === 'branches' && !isset($targetStationSet[$sid])) {
                continue;
            }

            $targetStations[] = [
                'id'    => $sid,
                'brand' => strtolower($normBrand),
            ];
        }

        if (empty($targetStations)) {
            admin_json(['success' => false, 'message' => 'No active stations matched your selected scope.'], 404);
        }

        $existingRows = $pdo->query(
            "SELECT station_id, fuel_type_id, price, price_source, is_manual_override FROM fuel_prices"
        )->fetchAll(PDO::FETCH_ASSOC);

        $existingMap = [];
        foreach ($existingRows as $r) {
            $existingMap[(int)$r['station_id'] . ':' . (int)$r['fuel_type_id']] = [
                'price'              => (float)$r['price'],
                'price_source'       => (string)($r['price_source'] ?? 'admin_manual'),
                'is_manual_override' => (int)($r['is_manual_override'] ?? 1),
            ];
        }

        $inserted = 0;
        $updated = 0;
        $skippedManual = 0;
        $skippedExisting = 0;
        $unchanged = 0;

        $pdo->beginTransaction();

        $insStmt = $pdo->prepare("
            INSERT INTO fuel_prices (station_id, fuel_type_id, price, price_source, is_manual_override, updated_by)
            VALUES (?, ?, ?, 'online_sync', 0, ?)
            ON DUPLICATE KEY UPDATE
                price = VALUES(price),
                price_source = 'online_sync',
                is_manual_override = 0,
                updated_by = VALUES(updated_by)
        ");
        $histStmt = $pdo->prepare("
            INSERT INTO fuel_price_history
                (station_id, fuel_type_id, old_price, new_price, changed_by, change_source)
            VALUES (?, ?, ?, ?, ?, 'online_sync')
        ");

        $fuelIdsList = array_keys($validIds);
        foreach ($targetStations as $stTarget) {
            $sid = $stTarget['id'];
            $brandKey = $stTarget['brand'];

            foreach ($fuelIdsList as $fid) {
                if (isset($stationPricesMap[$sid][$fid])) {
                    $newPrice = $stationPricesMap[$sid][$fid];
                } elseif (isset($brandPricesMap[$brandKey][$fid])) {
                    $newPrice = $brandPricesMap[$brandKey][$fid];
                } elseif (isset($priceByTypeId[$fid])) {
                    $newPrice = $priceByTypeId[$fid];
                } else {
                    continue;
                }

                $key = $sid . ':' . $fid;
                $existing = $existingMap[$key] ?? null;

                if ($existing === null) {
                    $insStmt->execute([$sid, $fid, $newPrice, $adminId]);
                    $histStmt->execute([$sid, $fid, null, $newPrice, $adminId]);
                    $inserted++;
                    continue;
                }

                if ($mode === 'fill_missing') {
                    $skippedExisting++;
                    continue;
                }

                if ($mode === 'update_unlocked' && $existing['is_manual_override'] === 1) {
                    $skippedManual++;
                    continue;
                }

                $priceChanged = abs($existing['price'] - $newPrice) > 0.001;
                $wasLockedOrOther = ($existing['is_manual_override'] !== 0 || $existing['price_source'] !== 'online_sync');

                if (!$priceChanged && !$wasLockedOrOther) {
                    $unchanged++;
                    continue;
                }

                $insStmt->execute([$sid, $fid, $newPrice, $adminId]);
                if ($priceChanged) {
                    $histStmt->execute([$sid, $fid, $existing['price'], $newPrice, $adminId]);
                }
                $updated++;
            }
        }

        $pdo->commit();

        $affectedStations = count($targetStations);
        $strategy = substr(trim((string)($b['strategy'] ?? 'hybrid')), 0, 40);
        $sourceNote = substr(trim((string)($b['source_note'] ?? 'online_benchmark')), 0, 80);
        audit_log($pdo, $adminId, 'price.online_sync', 'fuel_prices', null, [
            'mode'              => $mode,
            'scope_type'        => $scopeType,
            'strategy'          => $strategy,
            'affected_stations' => $affectedStations,
            'source'            => $sourceNote,
            'inserted'          => $inserted,
            'updated'           => $updated,
            'skipped_manual'    => $skippedManual,
            'skipped_existing'  => $skippedExisting,
            'unchanged'         => $unchanged,
        ]);

        admin_json([
            'success'           => true,
            'mode'              => $mode,
            'scope_type'        => $scopeType,
            'affected_stations' => $affectedStations,
            'inserted'          => $inserted,
            'updated'           => $updated,
            'skipped_manual'    => $skippedManual,
            'skipped_existing'  => $skippedExisting,
            'unchanged'         => $unchanged,
            'message'           => "Synced across {$affectedStations} station(s): {$inserted} added, {$updated} updated, {$skippedManual} manual overrides protected.",
        ]);
    }

    admin_json(['success' => false, 'message' => 'Method not allowed'], 405);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    admin_json(['success' => false, 'message' => 'Sync error: ' . $e->getMessage()], 500);
}

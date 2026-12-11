<?php
// ============================================================
// File: BackEnd/includes/trip_repair.php
// Repairs trip_segments rows if id=0 (missing AUTO_INCREMENT / PK)
// and backfills distance_km on previously unchained id=0 segments.
// ============================================================

function ensure_trip_segments_integrity(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $col = $pdo->query("SHOW COLUMNS FROM trip_segments LIKE 'id'")->fetch(PDO::FETCH_ASSOC);
        if (!$col) {
            return;
        }
        $hasAutoInc = stripos((string)($col['Extra'] ?? ''), 'auto_increment') !== false;
        $zeroCount  = (int)$pdo->query("SELECT COUNT(*) FROM trip_segments WHERE id = 0")->fetchColumn();

        if ($hasAutoInc && $zeroCount === 0) {
            return;
        }

        // 1. Assign unique sequential IDs to any id=0 rows in chronological order
        if ($zeroCount > 0) {
            $maxId = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM trip_segments")->fetchColumn();
            $pdo->exec("SET @ifuel_next_id := " . $maxId);
            $pdo->exec("UPDATE trip_segments SET id = (@ifuel_next_id := @ifuel_next_id + 1) WHERE id = 0 ORDER BY created_at ASC");

            // Backfill missing distance_km for rows after the previous maxId
            $stmt = $pdo->prepare("
                SELECT id, device_id, gps_lat, gps_lng, fuel_percentage, distance_km, consumption_pct_per_km, created_at
                FROM trip_segments
                WHERE id > ?
                ORDER BY device_id ASC, created_at ASC, id ASC
            ");
            $stmt->execute([$maxId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $prevByDevice = [];
            $upd = $pdo->prepare("UPDATE trip_segments SET distance_km = ? WHERE id = ?");
            foreach ($rows as $r) {
                $devId = (int)$r['device_id'];
                if ($r['distance_km'] === null && isset($prevByDevice[$devId])) {
                    $p = $prevByDevice[$devId];
                    $gapSec = strtotime($r['created_at']) - strtotime($p['created_at']);
                    if ($gapSec >= 0 && $gapSec <= 1800) {
                        $R = 6371.0;
                        $lat1 = deg2rad((float)$p['gps_lat']);
                        $lat2 = deg2rad((float)$r['gps_lat']);
                        $dLat = $lat2 - $lat1;
                        $dLng = deg2rad((float)$r['gps_lng'] - (float)$p['gps_lng']);
                        $a = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLng / 2) ** 2;
                        $distKm = $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
                        if ($distKm <= 10.0) {
                            $upd->execute([round($distKm, 4), (int)$r['id']]);
                        }
                    }
                }
                $prevByDevice[$devId] = $r;
            }
        }

        // 2. Ensure PRIMARY KEY + AUTO_INCREMENT on trip_segments.id
        if (!$hasAutoInc) {
            $pk = $pdo->query("SHOW KEYS FROM trip_segments WHERE Key_name = 'PRIMARY'")->fetch();
            if (!$pk) {
                $pdo->exec("ALTER TABLE trip_segments ADD PRIMARY KEY (id)");
            }
            $pdo->exec("ALTER TABLE trip_segments MODIFY id INT NOT NULL AUTO_INCREMENT");
        }
    } catch (Throwable $e) {
        error_log('ensure_trip_segments_integrity: ' . $e->getMessage());
    }
}

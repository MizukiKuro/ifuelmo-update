<?php
/**
 * Runtime schema & id=0 auto-repair helper for tables missing PRIMARY KEY / AUTO_INCREMENT.
 * Fast no-op once repaired; safe on InfinityFree MariaDB/MySQL.
 */

if (!function_exists('ifuelmo_table_needs_auto_inc_repair')) {
    function ifuelmo_table_needs_auto_inc_repair(PDO $pdo, string $table): array
    {
        $colStmt = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE 'id'");
        $col = $colStmt ? $colStmt->fetch(PDO::FETCH_ASSOC) : null;
        if (!$col) {
            return ['exists' => false, 'has_pk' => true, 'has_ai' => true, 'has_zero' => false];
        }
        $pkStmt = $pdo->query("SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'");
        $hasPk = (bool)($pkStmt && $pkStmt->fetch(PDO::FETCH_ASSOC));
        $hasAi = stripos((string)($col['Extra'] ?? ''), 'auto_increment') !== false;
        $hasZero = false;
        if (!$hasPk || !$hasAi) {
            $hasZero = (bool)$pdo->query("SELECT 1 FROM `{$table}` WHERE id <= 0 LIMIT 1")->fetchColumn();
        }
        return ['exists' => true, 'has_pk' => $hasPk, 'has_ai' => $hasAi, 'has_zero' => $hasZero];
    }

    function ifuelmo_repair_stations_table(PDO $pdo): void
    {
        $info = ifuelmo_table_needs_auto_inc_repair($pdo, 'stations');
        if (!$info['exists'] || ($info['has_pk'] && $info['has_ai'] && !$info['has_zero'])) {
            return;
        }

        if ($info['has_zero']) {
            $maxId = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM stations WHERE id > 0")->fetchColumn();
            $zeroRows = $pdo->query("
                SELECT name, address, lat, lng, created_at, updated_at
                FROM stations
                WHERE id <= 0
                ORDER BY created_at ASC, name ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            $upd = $pdo->prepare("
                UPDATE stations
                SET id = ?
                WHERE id <= 0 AND name = ? AND lat = ? AND lng = ?
                LIMIT 1
            ");
            $lastCanjulaoId = null;
            foreach ($zeroRows as $zr) {
                $maxId++;
                $upd->execute([$maxId, $zr['name'], $zr['lat'], $zr['lng']]);
                if (strcasecmp(trim((string)$zr['name']), 'Petron Canjulao') === 0) {
                    $lastCanjulaoId = $maxId;
                }
            }

            // Re-attach any station_id = 0 prices to the latest Petron Canjulao row (or remove orphaned 0 rows)
            $hasZeroPrices = (int)$pdo->query("SELECT COUNT(*) FROM fuel_prices WHERE station_id = 0")->fetchColumn();
            if ($hasZeroPrices > 0) {
                if ($lastCanjulaoId && $lastCanjulaoId > 0) {
                    $pdo->prepare("UPDATE IGNORE fuel_prices SET station_id = ? WHERE station_id = 0")->execute([$lastCanjulaoId]);
                }
                $pdo->exec("DELETE FROM fuel_prices WHERE station_id = 0");
            }
        }

        if (!$info['has_pk']) {
            $pdo->exec("ALTER TABLE `stations` ADD PRIMARY KEY (`id`)");
        }
        if (!$info['has_ai']) {
            $pdo->exec("ALTER TABLE `stations` MODIFY `id` int(11) NOT NULL AUTO_INCREMENT");
        }
    }

    function ifuelmo_repair_simple_pk_table(PDO $pdo, string $table): void
    {
        $info = ifuelmo_table_needs_auto_inc_repair($pdo, $table);
        if (!$info['exists'] || ($info['has_pk'] && $info['has_ai'] && !$info['has_zero'])) {
            return;
        }

        if ($info['has_zero']) {
            $maxId = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM `{$table}` WHERE id > 0")->fetchColumn();
            $zeroCount = (int)$pdo->query("SELECT COUNT(*) FROM `{$table}` WHERE id <= 0")->fetchColumn();
            $upd = $pdo->prepare("UPDATE `{$table}` SET id = ? WHERE id <= 0 LIMIT 1");
            for ($i = 0; $i < $zeroCount; $i++) {
                $maxId++;
                $upd->execute([$maxId]);
            }
        }

        if (!$info['has_pk']) {
            $pdo->exec("ALTER TABLE `{$table}` ADD PRIMARY KEY (`id`)");
        }
        if (!$info['has_ai']) {
            $pdo->exec("ALTER TABLE `{$table}` MODIFY `id` int(11) NOT NULL AUTO_INCREMENT");
        }
    }

    function ifuelmo_ensure_fuel_prices_override_columns(PDO $pdo): void
    {
        $hasSource = $pdo->query("SHOW COLUMNS FROM `fuel_prices` LIKE 'price_source'")->fetch();
        if (!$hasSource) {
            $pdo->exec("ALTER TABLE `fuel_prices` ADD COLUMN `price_source` VARCHAR(30) NOT NULL DEFAULT 'admin_manual'");
        }
        $hasOverride = $pdo->query("SHOW COLUMNS FROM `fuel_prices` LIKE 'is_manual_override'")->fetch();
        if (!$hasOverride) {
            $pdo->exec("ALTER TABLE `fuel_prices` ADD COLUMN `is_manual_override` TINYINT(1) NOT NULL DEFAULT 1");
        }
        $histCol = $pdo->query("SHOW COLUMNS FROM `fuel_price_history` LIKE 'change_source'")->fetch(PDO::FETCH_ASSOC);
        if ($histCol && isset($histCol['Type']) && stripos((string)$histCol['Type'], 'online_sync') === false) {
            $pdo->exec("ALTER TABLE `fuel_price_history` MODIFY `change_source` ENUM('admin_direct','request_approved','online_sync') NOT NULL DEFAULT 'admin_direct'");
        }
    }

    function ensure_ifuelmo_schema_integrity(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            ifuelmo_repair_stations_table($pdo);
            foreach (['ml_predictions', 'activity_logs', 'devices', 'fuel_types', 'fuel_reading_history'] as $tbl) {
                ifuelmo_repair_simple_pk_table($pdo, $tbl);
            }
            ifuelmo_ensure_fuel_prices_override_columns($pdo);
        } catch (Throwable $e) {
            error_log('ensure_ifuelmo_schema_integrity: ' . $e->getMessage());
        }
    }
}

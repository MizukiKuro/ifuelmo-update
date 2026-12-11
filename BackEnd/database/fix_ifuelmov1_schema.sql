-- ============================================================
-- Migration / Repair Script for if0_43515587_ifuelmov1
-- Fixes missing PRIMARY KEY & AUTO_INCREMENT on stations,
-- ml_predictions, activity_logs, devices, fuel_types, and
-- fuel_reading_history, and repairs existing id=0 rows.
-- Safe to run once in phpMyAdmin on InfinityFree.
-- ============================================================

START TRANSACTION;

-- 1. Repair stations rows stuck at id = 0 using sequential unique IDs
SET @next_station_id := (SELECT COALESCE(MAX(id), 0) FROM `stations` WHERE `id` > 0);
UPDATE `stations`
SET `id` = (@next_station_id := @next_station_id + 1)
WHERE `id` <= 0
ORDER BY `created_at` ASC, `name` ASC;

-- Move orphaned station_id = 0 fuel_prices (saved 2026-12-01 08:14:55) onto the matching latest station
SET @canjulao_id := (
    SELECT `id` FROM `stations`
    WHERE `name` = 'Petron Canjulao'
    ORDER BY `id` DESC
    LIMIT 1
);
UPDATE IGNORE `fuel_prices`
SET `station_id` = @canjulao_id
WHERE `station_id` = 0 AND @canjulao_id IS NOT NULL AND @canjulao_id > 0;
DELETE FROM `fuel_prices` WHERE `station_id` = 0;

ALTER TABLE `stations`
    ADD PRIMARY KEY (`id`),
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

-- 2. Repair ml_predictions rows stuck at id = 0 + add PK & AUTO_INCREMENT
SET @next_ml_id := (SELECT COALESCE(MAX(id), 0) FROM `ml_predictions` WHERE `id` > 0);
UPDATE `ml_predictions`
SET `id` = (@next_ml_id := @next_ml_id + 1)
WHERE `id` <= 0
ORDER BY `created_at` ASC;

ALTER TABLE `ml_predictions`
    ADD PRIMARY KEY (`id`),
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

-- 3. Repair activity_logs id = 0 + restore AUTO_INCREMENT
SET @next_act_id := (SELECT COALESCE(MAX(id), 0) FROM `activity_logs` WHERE `id` > 0);
UPDATE `activity_logs`
SET `id` = (@next_act_id := @next_act_id + 1)
WHERE `id` <= 0;

ALTER TABLE `activity_logs`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

-- 4. Restore AUTO_INCREMENT on remaining core tables
ALTER TABLE `devices`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `fuel_types`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `fuel_reading_history`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

-- 5. Hybrid online sync & manual override tracking on fuel_prices & history
ALTER TABLE `fuel_prices`
    ADD COLUMN IF NOT EXISTS `price_source` VARCHAR(30) NOT NULL DEFAULT 'admin_manual',
    ADD COLUMN IF NOT EXISTS `is_manual_override` TINYINT(1) NOT NULL DEFAULT 1;

ALTER TABLE `fuel_price_history`
    MODIFY `change_source` ENUM('admin_direct','request_approved','online_sync') NOT NULL DEFAULT 'admin_direct';

COMMIT;

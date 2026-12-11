-- phpMyAdmin SQL Dump
-- version 4.9.0.1
-- https://www.phpmyadmin.net/
--
-- Host: sql301.infinityfree.com
-- Generation Time: Dec 01, 2026 at 05:08 AM
-- Server version: 11.4.14-MariaDB
-- PHP Version: 7.2.22

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `if0_43515587_ifuelmov1`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `description` text DEFAULT NULL,
  `meta_json` longtext DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`id`, `user_id`, `action`, `description`, `meta_json`, `ip_address`, `created_at`) VALUES
(0, 0, 'profile.update', 'Updated profile info', NULL, '143.44.164.72', '2026-11-24 09:23:32'),
(1, 11, 'profile.password_change', 'Changed password', NULL, '210.23.161.134', '2026-11-22 15:30:07');

-- --------------------------------------------------------

--
-- Table structure for table `admin_audit_log`
--

CREATE TABLE `admin_audit_log` (
  `id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `action` varchar(80) NOT NULL,
  `target_type` varchar(40) DEFAULT NULL,
  `target_id` int(11) DEFAULT NULL,
  `details_json` longtext DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_audit_log`
--

INSERT INTO `admin_audit_log` (`id`, `admin_id`, `action`, `target_type`, `target_id`, `details_json`, `ip_address`, `created_at`) VALUES
(1, 2, 'station.update', 'station', 7, '{\"name\":\"Shell\"}', '210.23.161.134', '2026-11-13 12:18:32'),
(2, 2, 'device.delete', 'device', 1, '{\"device_id\":\"IFUELMO-ESP32-001\"}', '143.44.165.53', '2026-11-13 12:54:43'),
(3, 2, 'station.update', 'station', 6, '{\"name\":\"Shell\"}', '143.44.165.53', '2026-11-13 14:28:07'),
(4, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\",\"default_tank_liters\":\"\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-26 18:27:05'),
(5, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"4.2\",\"maintenance_mode\":\"0\"}', '143.44.165.53', '2026-11-26 18:27:26'),
(6, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"4.2\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-26 18:27:26'),
(7, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"4.2\",\"maintenance_mode\":\"0\"}', '143.44.165.53', '2026-11-26 18:27:30'),
(8, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\",\"default_tank_liters\":\"\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-26 18:30:17'),
(9, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"4.2\",\"maintenance_mode\":\"0\"}', '143.44.165.53', '2026-11-26 18:30:37'),
(10, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"5\",\"maintenance_mode\":\"0\"}', '143.44.165.53', '2026-11-26 18:30:49'),
(11, 2, 'price_request.approve', 'request', 4, '{\"station_id\":7,\"suggested_price\":\"69.00\"}', '143.44.165.53', '2026-11-26 18:41:34'),
(12, 2, 'price_request.decline', 'request', 6, '{\"station_id\":11,\"reason\":\"test ra\"}', '143.44.165.53', '2026-11-26 18:41:53'),
(13, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\",\"default_tank_liters\":\"\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-26 18:43:05'),
(14, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\",\"default_tank_liters\":\"\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-26 18:46:58'),
(15, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\",\"default_tank_liters\":\"\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-26 18:48:05'),
(16, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\",\"default_tank_liters\":\"\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-26 18:55:15'),
(17, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"4.2\",\"maintenance_mode\":\"0\"}', '143.44.165.53', '2026-11-26 18:55:25'),
(18, 2, 'price_request.approve', 'request', 3, '{\"station_id\":7,\"suggested_price\":\"71.00\"}', '143.44.165.53', '2026-11-26 18:56:56'),
(19, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"4.2\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-26 19:03:21'),
(20, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"4.2\",\"maintenance_mode\":\"0\"}', '143.44.165.53', '2026-11-26 19:03:54'),
(21, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"4.2\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-27 17:42:45'),
(22, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"5\",\"maintenance_mode\":\"0\"}', '143.44.165.53', '2026-11-27 17:42:51'),
(23, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\",\"default_tank_liters\":\"\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-27 18:26:29'),
(24, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"5\",\"maintenance_mode\":\"0\"}', '143.44.165.53', '2026-11-27 18:26:45'),
(25, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\",\"default_tank_liters\":\"5\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-27 18:36:36'),
(26, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"5\",\"maintenance_mode\":\"0\"}', '143.44.165.53', '2026-11-27 18:37:31'),
(27, 2, 'station.update', 'station', 1, '{\"name\":\"Seaoil Looc\"}', '210.23.160.6', '2026-11-28 00:47:00'),
(28, 2, 'station.update', 'station', 12, '{\"name\":\"Blu Energy Pajo\"}', '210.23.160.6', '2026-11-28 00:49:38'),
(29, 2, 'station.update', 'station', 10, '{\"name\":\"Seaoil - Lapu-Lapu City Hall\"}', '210.23.160.6', '2026-11-28 00:50:16'),
(30, 2, 'station.update', 'station', 8, '{\"name\":\"Lights Fuel Cambaro\"}', '210.23.160.6', '2026-11-28 00:50:59'),
(31, 2, 'forecast.update', 'fuel_forecast', NULL, '{\"forecasts\":[{\"fuel_group\":\"gasoline\",\"trend\":\"DECREASE\",\"amount\":\"3.00\",\"effective_date\":\"2026-12-01\",\"is_active\":1},{\"fuel_group\":\"diesel\",\"trend\":\"DECREASE\",\"amount\":\"4.00\",\"effective_date\":\"2026-12-01\",\"is_active\":1},{\"fuel_group\":\"kerosene\",\"trend\":\"DECREASE\",\"amount\":\"3.70\",\"effective_date\":\"2026-12-01\",\"is_active\":1}]}', '143.44.165.53', '2026-11-28 04:53:26'),
(32, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\",\"default_tank_liters\":\"\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-28 06:45:50'),
(33, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\",\"default_tank_liters\":\"\",\"maintenance_mode\":\"0\"}', '143.44.165.53', '2026-11-28 06:45:50'),
(34, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"4.2\",\"maintenance_mode\":\"1\"}', '143.44.165.53', '2026-11-28 06:46:18'),
(35, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"4.2\",\"maintenance_mode\":\"0\"}', '143.44.165.53', '2026-11-28 06:46:47'),
(36, 2, 'station.archive', 'station', 1, NULL, '210.23.160.6', '2026-11-28 06:57:12'),
(37, 2, 'forecast.update', 'fuel_forecast', NULL, '{\"forecasts\":[{\"fuel_group\":\"gasoline\",\"trend\":\"DECREASE\",\"amount\":\"3.00\",\"effective_date\":\"2026-12-01\",\"is_active\":1},{\"fuel_group\":\"diesel\",\"trend\":\"DECREASE\",\"amount\":\"4.00\",\"effective_date\":\"2026-12-01\",\"is_active\":0},{\"fuel_group\":\"kerosene\",\"trend\":\"DECREASE\",\"amount\":\"3.70\",\"effective_date\":\"2026-12-01\",\"is_active\":1}]}', '210.23.160.6', '2026-11-28 23:31:46'),
(38, 2, 'forecast.update', 'fuel_forecast', NULL, '{\"forecasts\":[{\"fuel_group\":\"gasoline\",\"trend\":\"DECREASE\",\"amount\":\"3.00\",\"effective_date\":\"2026-12-01\",\"is_active\":1},{\"fuel_group\":\"diesel\",\"trend\":\"DECREASE\",\"amount\":\"4.00\",\"effective_date\":\"2026-12-01\",\"is_active\":1},{\"fuel_group\":\"kerosene\",\"trend\":\"DECREASE\",\"amount\":\"3.70\",\"effective_date\":\"2026-12-01\",\"is_active\":1}]}', '210.23.160.6', '2026-11-28 23:32:30'),
(39, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"5\",\"maintenance_mode\":\"0\"}', '210.23.160.6', '2026-11-28 23:35:23'),
(40, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"5\",\"maintenance_mode\":\"1\"}', '210.23.160.6', '2026-11-28 23:36:27'),
(41, 2, 'update_settings', 'system', NULL, '{\"currency_symbol\":\"\\u20b1\",\"default_tank_liters\":\"5\",\"maintenance_mode\":\"0\"}', '210.23.160.6', '2026-11-28 23:36:54'),
(42, 2, 'forecast.update', 'fuel_forecast', NULL, '{\"forecasts\":[{\"fuel_group\":\"gasoline\",\"trend\":\"DECREASE\",\"amount\":\"2.28\",\"effective_date\":\"2026-12-01\",\"is_active\":1},{\"fuel_group\":\"diesel\",\"trend\":\"DECREASE\",\"amount\":\"2.70\",\"effective_date\":\"2026-12-01\",\"is_active\":1},{\"fuel_group\":\"kerosene\",\"trend\":\"DECREASE\",\"amount\":\"37.47\",\"effective_date\":\"2026-12-01\",\"is_active\":1}]}', '210.23.160.6', '2026-12-01 10:04:29');

-- --------------------------------------------------------

--
-- Table structure for table `devices`
--

CREATE TABLE `devices` (
  `id` int(11) NOT NULL,
  `device_id` varchar(100) NOT NULL,
  `owner_id` int(11) DEFAULT NULL,
  `station_id` int(11) DEFAULT NULL,
  `last_seen_at` timestamp NULL DEFAULT NULL,
  `last_online_at` timestamp NULL DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `pairing_code_hash` varchar(255) NOT NULL,
  `data_channel_id` varchar(30) NOT NULL,
  `data_read_key` varchar(255) NOT NULL,
  `data_write_key` varchar(255) NOT NULL,
  `command_channel_id` varchar(30) NOT NULL,
  `command_read_key` varchar(255) NOT NULL,
  `command_write_key` varchar(255) NOT NULL,
  `status` enum('unclaimed','registered','disabled') NOT NULL DEFAULT 'unclaimed',
  `alert_threshold_pct` decimal(5,2) NOT NULL DEFAULT 25.00,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `registered_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `devices`
--

INSERT INTO `devices` (`id`, `device_id`, `owner_id`, `station_id`, `last_seen_at`, `last_online_at`, `notes`, `pairing_code_hash`, `data_channel_id`, `data_read_key`, `data_write_key`, `command_channel_id`, `command_read_key`, `command_write_key`, `status`, `alert_threshold_pct`, `created_at`, `registered_at`) VALUES
(2, 'IFUELMO-ESP32-001', 1, NULL, NULL, NULL, NULL, '$2y$12$8KRLucQEGwagSU4ibUhePOl.wH.8uosmVNC5kWb8FC7GLaowQl9Nq', '3564649', 'BGKL49J9WE7K8B4S', '2K08O2XAUUYXU5W8', '', '', '', 'registered', '25.00', '2026-11-13 12:57:08', '2026-11-25 02:53:05');

-- --------------------------------------------------------

--
-- Table structure for table `fuel_forecasts`
--

CREATE TABLE `fuel_forecasts` (
  `id` int(11) NOT NULL,
  `fuel_group` enum('gasoline','diesel','kerosene') NOT NULL,
  `trend` enum('DECREASE','INCREASE','STABLE') NOT NULL DEFAULT 'STABLE',
  `amount` decimal(8,2) NOT NULL DEFAULT 0.00,
  `effective_date` date NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `fuel_forecasts`
--

INSERT INTO `fuel_forecasts` (`id`, `fuel_group`, `trend`, `amount`, `effective_date`, `is_active`, `updated_by`, `updated_at`) VALUES
(1, 'gasoline', 'DECREASE', '2.28', '2026-12-01', 1, 2, '2026-12-01 10:04:29'),
(2, 'diesel', 'DECREASE', '2.70', '2026-12-01', 1, 2, '2026-12-01 10:04:29'),
(3, 'kerosene', 'DECREASE', '37.47', '2026-12-01', 1, 2, '2026-12-01 10:04:29');

-- --------------------------------------------------------

--
-- Table structure for table `fuel_prices`
--

CREATE TABLE `fuel_prices` (
  `id` int(11) NOT NULL,
  `station_id` int(11) NOT NULL,
  `fuel_type_id` int(11) NOT NULL,
  `price` decimal(6,2) NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `fuel_prices`
--

INSERT INTO `fuel_prices` (`id`, `station_id`, `fuel_type_id`, `price`, `updated_by`, `updated_at`) VALUES
(1, 1, 1, '65.10', 2, '2026-11-24 08:37:19'),
(2, 1, 2, '66.10', 2, '2026-11-24 08:37:50'),
(3, 1, 3, '73.00', 2, '2026-11-26 14:52:45'),
(4, 2, 1, '74.10', 2, '2026-11-26 13:59:50'),
(5, 2, 2, '76.00', 2, '2026-11-13 08:00:34'),
(6, 2, 3, '80.00', 2, '2026-11-13 07:48:04'),
(7, 3, 1, '69.20', 2, '2026-11-13 07:48:49'),
(8, 3, 2, '70.20', 2, '2026-11-13 07:48:49'),
(9, 3, 3, '78.20', 2, '2026-11-13 07:48:49'),
(10, 3, 4, '1200.00', 2, '2026-11-13 07:48:49'),
(11, 4, 1, '66.00', 2, '2026-11-28 06:44:11'),
(12, 4, 2, '70.40', 2, '2026-11-13 07:49:55'),
(13, 4, 3, '77.20', 2, '2026-11-13 07:49:55'),
(16, 5, 1, '68.50', 2, '2026-11-17 17:09:50'),
(17, 5, 2, '69.40', 2, '2026-11-13 12:13:55'),
(18, 5, 3, '92.20', 2, '2026-11-13 12:13:55'),
(19, 6, 1, '75.20', 2, '2026-11-13 12:16:16'),
(20, 6, 2, '83.30', 2, '2026-11-13 12:16:16'),
(21, 6, 3, '95.50', 2, '2026-11-13 12:16:16'),
(22, 7, 1, '71.00', 2, '2026-11-26 18:56:56'),
(23, 7, 2, '69.00', 2, '2026-11-26 18:41:34'),
(24, 7, 3, '70.00', 2, '2026-11-14 03:19:25'),
(28, 8, 1, '64.20', 2, '2026-11-28 00:50:59'),
(29, 8, 2, '65.20', 2, '2026-11-28 00:50:59'),
(30, 8, 3, '83.10', 2, '2026-11-28 00:50:59'),
(31, 9, 1, '67.90', 2, '2026-11-13 12:21:05'),
(32, 9, 2, '68.90', 2, '2026-11-13 12:21:05'),
(33, 9, 3, '88.90', 2, '2026-11-13 12:21:05'),
(34, 10, 1, '68.20', 2, '2026-11-13 14:26:28'),
(35, 10, 2, '69.20', 2, '2026-11-13 14:26:28'),
(36, 10, 3, '74.20', 2, '2026-11-13 14:26:28'),
(40, 11, 1, '66.50', 2, '2026-11-13 14:26:58'),
(41, 11, 2, '67.50', 2, '2026-11-13 14:26:58'),
(42, 11, 3, '72.00', 2, '2026-11-13 14:26:58'),
(43, 12, 1, '68.30', 2, '2026-11-13 14:27:40'),
(44, 12, 2, '69.30', 2, '2026-11-13 14:27:40'),
(45, 12, 3, '74.00', 2, '2026-11-13 14:27:40'),
(49, 13, 1, '69.20', 2, '2026-11-13 14:28:26'),
(50, 13, 2, '70.20', 2, '2026-11-13 14:28:26'),
(51, 13, 3, '78.00', 2, '2026-11-13 14:28:26'),
(52, 14, 1, '72.40', 2, '2026-11-13 14:29:02'),
(53, 14, 2, '73.40', 2, '2026-11-13 14:29:02'),
(54, 14, 3, '80.00', 2, '2026-11-13 14:29:02'),
(55, 15, 1, '70.40', 2, '2026-11-13 14:29:25'),
(56, 15, 2, '70.40', 2, '2026-11-13 14:29:25'),
(57, 15, 3, '78.00', 2, '2026-11-13 14:29:25'),
(58, 16, 1, '68.10', 2, '2026-11-13 15:25:58'),
(59, 16, 2, '69.10', 2, '2026-11-13 15:25:58'),
(60, 16, 3, '74.00', 2, '2026-11-13 15:25:58'),
(64, 0, 1, '60.67', 2, '2026-12-01 08:14:55'),
(65, 0, 2, '61.67', 2, '2026-12-01 08:14:55'),
(66, 0, 3, '70.67', 2, '2026-12-01 08:14:55');

-- --------------------------------------------------------

--
-- Table structure for table `fuel_price_history`
--

CREATE TABLE `fuel_price_history` (
  `id` int(11) NOT NULL,
  `station_id` int(11) NOT NULL,
  `fuel_type_id` int(11) NOT NULL,
  `old_price` decimal(6,2) DEFAULT NULL,
  `new_price` decimal(6,2) NOT NULL,
  `changed_by` int(11) DEFAULT NULL,
  `change_source` enum('admin_direct','request_approved') NOT NULL DEFAULT 'admin_direct',
  `request_id` int(11) DEFAULT NULL,
  `changed_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `fuel_price_history`
--

INSERT INTO `fuel_price_history` (`id`, `station_id`, `fuel_type_id`, `old_price`, `new_price`, `changed_by`, `change_source`, `request_id`, `changed_at`) VALUES
(1, 1, 1, NULL, '68.10', 2, 'admin_direct', NULL, '2026-11-13 07:47:24'),
(2, 1, 2, NULL, '69.10', 2, 'admin_direct', NULL, '2026-11-13 07:47:24'),
(3, 1, 3, NULL, '75.10', 2, 'admin_direct', NULL, '2026-11-13 07:47:24'),
(4, 2, 1, NULL, '74.00', 2, 'admin_direct', NULL, '2026-11-13 07:48:04'),
(5, 2, 2, NULL, '75.00', 2, 'admin_direct', NULL, '2026-11-13 07:48:04'),
(6, 2, 3, NULL, '80.00', 2, 'admin_direct', NULL, '2026-11-13 07:48:04'),
(7, 3, 1, NULL, '69.20', 2, 'admin_direct', NULL, '2026-11-13 07:48:49'),
(8, 3, 2, NULL, '70.20', 2, 'admin_direct', NULL, '2026-11-13 07:48:49'),
(9, 3, 3, NULL, '78.20', 2, 'admin_direct', NULL, '2026-11-13 07:48:49'),
(10, 3, 4, NULL, '1200.00', 2, 'admin_direct', NULL, '2026-11-13 07:48:49'),
(11, 4, 1, NULL, '69.40', 2, 'admin_direct', NULL, '2026-11-13 07:49:55'),
(12, 4, 2, NULL, '70.40', 2, 'admin_direct', NULL, '2026-11-13 07:49:55'),
(13, 4, 3, NULL, '77.20', 2, 'admin_direct', NULL, '2026-11-13 07:49:55'),
(14, 2, 1, '74.00', '75.00', 2, 'request_approved', 1, '2026-11-13 07:56:28'),
(15, 2, 2, '75.00', '76.00', 2, 'request_approved', 2, '2026-11-13 08:00:34'),
(16, 5, 1, NULL, '68.40', 2, 'admin_direct', NULL, '2026-11-13 12:13:55'),
(17, 5, 2, NULL, '69.40', 2, 'admin_direct', NULL, '2026-11-13 12:13:55'),
(18, 5, 3, NULL, '92.20', 2, 'admin_direct', NULL, '2026-11-13 12:13:55'),
(19, 6, 1, NULL, '75.20', 2, 'admin_direct', NULL, '2026-11-13 12:16:16'),
(20, 6, 2, NULL, '83.30', 2, 'admin_direct', NULL, '2026-11-13 12:16:16'),
(21, 6, 3, NULL, '95.50', 2, 'admin_direct', NULL, '2026-11-13 12:16:16'),
(22, 7, 1, NULL, '82.00', 2, 'admin_direct', NULL, '2026-11-13 12:17:47'),
(23, 7, 2, NULL, '83.00', 2, 'admin_direct', NULL, '2026-11-13 12:17:47'),
(24, 7, 3, NULL, '94.10', 2, 'admin_direct', NULL, '2026-11-13 12:17:47'),
(25, 7, 1, NULL, '87.10', 2, 'admin_direct', NULL, '2026-11-13 12:18:32'),
(26, 7, 2, NULL, '93.40', 2, 'admin_direct', NULL, '2026-11-13 12:18:32'),
(27, 7, 3, NULL, '99.00', 2, 'admin_direct', NULL, '2026-11-13 12:18:32'),
(28, 8, 1, NULL, '82.00', 2, 'admin_direct', NULL, '2026-11-13 12:19:05'),
(29, 8, 2, NULL, '83.00', 2, 'admin_direct', NULL, '2026-11-13 12:19:05'),
(30, 8, 3, NULL, '93.10', 2, 'admin_direct', NULL, '2026-11-13 12:19:05'),
(31, 9, 1, NULL, '67.90', 2, 'admin_direct', NULL, '2026-11-13 12:21:05'),
(32, 9, 2, NULL, '68.90', 2, 'admin_direct', NULL, '2026-11-13 12:21:05'),
(33, 9, 3, NULL, '88.90', 2, 'admin_direct', NULL, '2026-11-13 12:21:05'),
(34, 10, 1, NULL, '68.20', 2, 'admin_direct', NULL, '2026-11-13 14:26:28'),
(35, 10, 2, NULL, '69.20', 2, 'admin_direct', NULL, '2026-11-13 14:26:28'),
(36, 10, 3, NULL, '74.20', 2, 'admin_direct', NULL, '2026-11-13 14:26:28'),
(37, 10, 1, NULL, '68.20', 2, 'admin_direct', NULL, '2026-11-13 14:26:28'),
(38, 10, 2, NULL, '69.20', 2, 'admin_direct', NULL, '2026-11-13 14:26:28'),
(39, 10, 3, NULL, '74.20', 2, 'admin_direct', NULL, '2026-11-13 14:26:28'),
(40, 11, 1, NULL, '66.50', 2, 'admin_direct', NULL, '2026-11-13 14:26:58'),
(41, 11, 2, NULL, '67.50', 2, 'admin_direct', NULL, '2026-11-13 14:26:58'),
(42, 11, 3, NULL, '72.00', 2, 'admin_direct', NULL, '2026-11-13 14:26:58'),
(43, 12, 1, NULL, '68.30', 2, 'admin_direct', NULL, '2026-11-13 14:27:40'),
(44, 12, 2, NULL, '69.30', 2, 'admin_direct', NULL, '2026-11-13 14:27:40'),
(45, 12, 3, NULL, '74.00', 2, 'admin_direct', NULL, '2026-11-13 14:27:40'),
(46, 6, 1, NULL, '75.20', 2, 'admin_direct', NULL, '2026-11-13 14:28:07'),
(47, 6, 2, NULL, '83.30', 2, 'admin_direct', NULL, '2026-11-13 14:28:07'),
(48, 6, 3, NULL, '95.50', 2, 'admin_direct', NULL, '2026-11-13 14:28:07'),
(49, 13, 1, NULL, '69.20', 2, 'admin_direct', NULL, '2026-11-13 14:28:26'),
(50, 13, 2, NULL, '70.20', 2, 'admin_direct', NULL, '2026-11-13 14:28:26'),
(51, 13, 3, NULL, '78.00', 2, 'admin_direct', NULL, '2026-11-13 14:28:26'),
(52, 14, 1, NULL, '72.40', 2, 'admin_direct', NULL, '2026-11-13 14:29:02'),
(53, 14, 2, NULL, '73.40', 2, 'admin_direct', NULL, '2026-11-13 14:29:02'),
(54, 14, 3, NULL, '80.00', 2, 'admin_direct', NULL, '2026-11-13 14:29:02'),
(55, 15, 1, NULL, '70.40', 2, 'admin_direct', NULL, '2026-11-13 14:29:25'),
(56, 15, 2, NULL, '70.40', 2, 'admin_direct', NULL, '2026-11-13 14:29:25'),
(57, 15, 3, NULL, '78.00', 2, 'admin_direct', NULL, '2026-11-13 14:29:25'),
(58, 16, 1, NULL, '68.10', 2, 'admin_direct', NULL, '2026-11-13 15:25:58'),
(59, 16, 2, NULL, '69.10', 2, 'admin_direct', NULL, '2026-11-13 15:25:58'),
(60, 16, 3, NULL, '74.00', 2, 'admin_direct', NULL, '2026-11-13 15:25:58'),
(61, 7, 3, '99.00', '70.00', 2, 'request_approved', 5, '2026-11-14 03:19:25'),
(62, 8, 1, '82.00', '68.70', 2, 'admin_direct', NULL, '2026-11-15 10:10:06'),
(63, 8, 2, '83.00', '69.70', 2, 'admin_direct', NULL, '2026-11-15 10:10:17'),
(64, 8, 3, '93.10', '89.50', 2, 'admin_direct', NULL, '2026-11-15 10:10:24'),
(65, 5, 1, '68.40', '68.50', 2, 'request_approved', 7, '2026-11-17 17:09:50'),
(68, 1, 1, '68.10', '65.10', 2, 'request_approved', 9, '2026-11-24 08:37:19'),
(69, 1, 2, '69.10', '66.10', 2, 'request_approved', 10, '2026-11-24 08:37:50'),
(70, 1, 3, '75.10', '72.10', 2, 'request_approved', 11, '2026-11-24 08:37:53'),
(71, 0, 1, NULL, '64.80', 2, 'admin_direct', NULL, '2026-11-24 09:02:24'),
(72, 0, 2, NULL, '65.80', 2, 'admin_direct', NULL, '2026-11-24 09:02:24'),
(73, 0, 3, NULL, '84.50', 2, 'admin_direct', NULL, '2026-11-24 09:02:24'),
(74, 0, 1, NULL, '75.70', 2, 'admin_direct', NULL, '2026-11-24 09:03:02'),
(75, 0, 2, NULL, '83.70', 2, 'admin_direct', NULL, '2026-11-24 09:03:02'),
(76, 0, 3, NULL, '88.00', 2, 'admin_direct', NULL, '2026-11-24 09:03:02'),
(77, 0, 1, NULL, '68.10', 2, 'admin_direct', NULL, '2026-11-24 09:03:52'),
(78, 0, 2, NULL, '69.10', 2, 'admin_direct', NULL, '2026-11-24 09:03:52'),
(79, 0, 3, NULL, '84.99', 2, 'admin_direct', NULL, '2026-11-24 09:03:52'),
(80, 0, 1, NULL, '75.50', 2, 'admin_direct', NULL, '2026-11-24 09:05:47'),
(81, 0, 2, NULL, '82.60', 2, 'admin_direct', NULL, '2026-11-24 09:05:47'),
(82, 0, 3, NULL, '87.20', 2, 'admin_direct', NULL, '2026-11-24 09:05:47'),
(83, 0, 1, NULL, '75.50', 2, 'admin_direct', NULL, '2026-11-24 09:06:43'),
(84, 0, 2, NULL, '82.60', 2, 'admin_direct', NULL, '2026-11-24 09:06:43'),
(85, 0, 3, NULL, '87.20', 2, 'admin_direct', NULL, '2026-11-24 09:06:43'),
(86, 2, 1, '75.00', '74.10', 2, 'request_approved', 13, '2026-11-26 13:59:50'),
(87, 1, 3, '72.10', '73.00', 2, 'request_approved', 12, '2026-11-26 14:52:45'),
(88, 7, 2, '93.40', '69.00', 2, 'request_approved', 4, '2026-11-26 18:41:34'),
(89, 7, 1, '87.10', '71.00', 2, 'request_approved', 3, '2026-11-26 18:56:56'),
(90, 1, 1, NULL, '65.10', 2, 'admin_direct', NULL, '2026-11-28 00:47:00'),
(91, 1, 2, NULL, '66.10', 2, 'admin_direct', NULL, '2026-11-28 00:47:00'),
(92, 1, 3, NULL, '73.00', 2, 'admin_direct', NULL, '2026-11-28 00:47:00'),
(93, 0, 1, NULL, '64.40', 2, 'admin_direct', NULL, '2026-11-28 00:49:20'),
(94, 0, 2, NULL, '65.50', 2, 'admin_direct', NULL, '2026-11-28 00:49:20'),
(95, 0, 3, NULL, '83.30', 2, 'admin_direct', NULL, '2026-11-28 00:49:20'),
(96, 12, 1, NULL, '68.30', 2, 'admin_direct', NULL, '2026-11-28 00:49:38'),
(97, 12, 2, NULL, '69.30', 2, 'admin_direct', NULL, '2026-11-28 00:49:38'),
(98, 12, 3, NULL, '74.00', 2, 'admin_direct', NULL, '2026-11-28 00:49:38'),
(99, 10, 1, NULL, '68.20', 2, 'admin_direct', NULL, '2026-11-28 00:50:16'),
(100, 10, 2, NULL, '69.20', 2, 'admin_direct', NULL, '2026-11-28 00:50:16'),
(101, 10, 3, NULL, '74.20', 2, 'admin_direct', NULL, '2026-11-28 00:50:16'),
(102, 8, 1, NULL, '64.20', 2, 'admin_direct', NULL, '2026-11-28 00:50:59'),
(103, 8, 2, NULL, '65.20', 2, 'admin_direct', NULL, '2026-11-28 00:50:59'),
(104, 8, 3, NULL, '83.10', 2, 'admin_direct', NULL, '2026-11-28 00:50:59'),
(105, 0, 1, NULL, '71.80', 2, 'admin_direct', NULL, '2026-11-28 00:51:29'),
(106, 0, 2, NULL, '78.30', 2, 'admin_direct', NULL, '2026-11-28 00:51:29'),
(107, 0, 3, NULL, '85.10', 2, 'admin_direct', NULL, '2026-11-28 00:51:29'),
(108, 0, 1, NULL, '63.90', 2, 'admin_direct', NULL, '2026-11-28 00:53:07'),
(109, 0, 2, NULL, '64.90', 2, 'admin_direct', NULL, '2026-11-28 00:53:07'),
(110, 0, 3, NULL, '83.00', 2, 'admin_direct', NULL, '2026-11-28 00:53:07'),
(111, 0, 1, NULL, '63.90', 2, 'admin_direct', NULL, '2026-11-28 00:55:23'),
(112, 0, 2, NULL, '64.90', 2, 'admin_direct', NULL, '2026-11-28 00:55:23'),
(113, 0, 3, NULL, '82.70', 2, 'admin_direct', NULL, '2026-11-28 00:55:23'),
(114, 0, 1, NULL, '78.70', 2, 'admin_direct', NULL, '2026-11-28 00:55:55'),
(115, 0, 2, NULL, '85.20', 2, 'admin_direct', NULL, '2026-11-28 00:55:55'),
(116, 0, 3, NULL, '91.80', 2, 'admin_direct', NULL, '2026-11-28 00:55:55'),
(117, 0, 1, NULL, '65.10', 2, 'admin_direct', NULL, '2026-11-28 00:56:57'),
(118, 0, 2, NULL, '66.10', 2, 'admin_direct', NULL, '2026-11-28 00:56:57'),
(119, 0, 3, NULL, '82.80', 2, 'admin_direct', NULL, '2026-11-28 00:56:57'),
(120, 0, 1, NULL, '64.59', 2, 'admin_direct', NULL, '2026-11-28 00:57:55'),
(121, 0, 2, NULL, '65.59', 2, 'admin_direct', NULL, '2026-11-28 00:57:55'),
(122, 0, 3, NULL, '82.69', 2, 'admin_direct', NULL, '2026-11-28 00:57:55'),
(123, 0, 1, NULL, '67.97', 2, 'admin_direct', NULL, '2026-11-28 00:58:32'),
(124, 0, 2, NULL, '70.98', 2, 'admin_direct', NULL, '2026-11-28 00:58:32'),
(125, 0, 3, NULL, '85.65', 2, 'admin_direct', NULL, '2026-11-28 00:58:32'),
(126, 0, 1, NULL, '65.60', 2, 'admin_direct', NULL, '2026-11-28 00:59:31'),
(127, 0, 2, NULL, '66.60', 2, 'admin_direct', NULL, '2026-11-28 00:59:31'),
(128, 0, 3, NULL, '83.30', 2, 'admin_direct', NULL, '2026-11-28 00:59:31'),
(129, 0, 1, NULL, '65.30', 2, 'admin_direct', NULL, '2026-11-28 01:01:10'),
(130, 0, 2, NULL, '66.30', 2, 'admin_direct', NULL, '2026-11-28 01:01:10'),
(131, 0, 3, NULL, '83.10', 2, 'admin_direct', NULL, '2026-11-28 01:01:10'),
(132, 0, 1, NULL, '65.70', 2, 'admin_direct', NULL, '2026-11-28 01:01:43'),
(133, 0, 2, NULL, '66.70', 2, 'admin_direct', NULL, '2026-11-28 01:01:43'),
(134, 0, 3, NULL, '85.00', 2, 'admin_direct', NULL, '2026-11-28 01:01:43'),
(135, 0, 1, NULL, '62.35', 2, 'admin_direct', NULL, '2026-11-28 01:02:46'),
(136, 0, 2, NULL, '62.85', 2, 'admin_direct', NULL, '2026-11-28 01:02:46'),
(137, 0, 3, NULL, '81.60', 2, 'admin_direct', NULL, '2026-11-28 01:02:46'),
(138, 0, 1, NULL, '71.80', 2, 'admin_direct', NULL, '2026-11-28 01:03:57'),
(139, 0, 2, NULL, '78.30', 2, 'admin_direct', NULL, '2026-11-28 01:03:57'),
(140, 0, 3, NULL, '84.60', 2, 'admin_direct', NULL, '2026-11-28 01:03:57'),
(141, 0, 1, NULL, '65.30', 2, 'admin_direct', NULL, '2026-11-28 01:04:51'),
(142, 0, 2, NULL, '66.30', 2, 'admin_direct', NULL, '2026-11-28 01:04:51'),
(143, 0, 3, NULL, '82.20', 2, 'admin_direct', NULL, '2026-11-28 01:04:51'),
(144, 0, 1, NULL, '71.60', 2, 'admin_direct', NULL, '2026-11-28 01:05:44'),
(145, 0, 2, NULL, '78.10', 2, 'admin_direct', NULL, '2026-11-28 01:05:44'),
(146, 0, 3, NULL, '84.70', 2, 'admin_direct', NULL, '2026-11-28 01:05:44'),
(147, 0, 1, NULL, '63.90', 2, 'admin_direct', NULL, '2026-11-28 02:53:41'),
(148, 0, 2, NULL, '64.90', 2, 'admin_direct', NULL, '2026-11-28 02:53:41'),
(149, 0, 3, NULL, '83.00', 2, 'admin_direct', NULL, '2026-11-28 02:53:41'),
(150, 4, 1, '69.40', '66.00', 2, 'request_approved', 15, '2026-11-28 06:44:11'),
(151, 0, 1, NULL, '65.30', 2, 'admin_direct', NULL, '2026-11-29 12:15:26'),
(152, 0, 2, NULL, '65.30', 2, 'admin_direct', NULL, '2026-11-29 12:15:26'),
(153, 0, 3, NULL, '77.80', 2, 'admin_direct', NULL, '2026-11-29 12:15:26'),
(154, 0, 1, NULL, '60.67', 2, 'admin_direct', NULL, '2026-12-01 08:14:55'),
(155, 0, 2, NULL, '61.67', 2, 'admin_direct', NULL, '2026-12-01 08:14:55'),
(156, 0, 3, NULL, '70.67', 2, 'admin_direct', NULL, '2026-12-01 08:14:55');

-- --------------------------------------------------------

--
-- Table structure for table `fuel_price_requests`
--

CREATE TABLE `fuel_price_requests` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `station_id` int(11) NOT NULL,
  `fuel_type_id` int(11) NOT NULL,
  `current_price_at_submit` decimal(6,2) NOT NULL,
  `suggested_price` decimal(6,2) NOT NULL,
  `comment` text DEFAULT NULL,
  `evidence_path` varchar(255) DEFAULT NULL,
  `evidence_size_kb` int(11) DEFAULT NULL,
  `evidence_mime` varchar(50) DEFAULT NULL,
  `status` enum('pending','approved','declined') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `decline_reason` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `fuel_price_requests`
--

INSERT INTO `fuel_price_requests` (`id`, `user_id`, `station_id`, `fuel_type_id`, `current_price_at_submit`, `suggested_price`, `comment`, `evidence_path`, `evidence_size_kb`, `evidence_mime`, `status`, `reviewed_by`, `reviewed_at`, `decline_reason`, `created_at`) VALUES
(1, 1, 2, 1, '74.00', '75.00', 'test1', 'uploads/evidence/ev_219aefcf1bec77d7.jpg', NULL, NULL, 'approved', 2, '2026-11-13 07:56:28', NULL, '2026-11-13 07:55:05'),
(2, 1, 2, 2, '75.00', '76.00', NULL, NULL, NULL, NULL, 'approved', 2, '2026-11-13 08:00:34', NULL, '2026-11-13 08:00:02'),
(3, 1, 7, 1, '87.10', '71.00', 'hi', NULL, NULL, NULL, 'approved', 2, '2026-11-26 18:56:56', NULL, '2026-11-14 03:18:18'),
(4, 1, 7, 2, '93.40', '69.00', 'hi', NULL, NULL, NULL, 'approved', 2, '2026-11-26 18:41:34', NULL, '2026-11-14 03:18:18'),
(5, 1, 7, 3, '99.00', '70.00', 'hi', NULL, NULL, NULL, 'approved', 2, '2026-11-14 03:19:25', NULL, '2026-11-14 03:18:18'),
(6, 1, 11, 1, '66.50', '66.80', 'test', NULL, NULL, NULL, 'declined', 2, '2026-11-26 18:41:53', 'test ra', '2026-11-14 03:20:03'),
(7, 1, 5, 1, '68.40', '68.50', NULL, 'uploads/evidence/ev_6fd6592686cc0c77.png', NULL, NULL, 'approved', 2, '2026-11-17 17:09:50', NULL, '2026-11-14 08:24:14'),
(8, 1, 2, 1, '75.00', '75.20', NULL, 'uploads/evidence/ev_79fe5f1b901b8215.jpg', NULL, NULL, 'declined', 2, '2026-11-24 08:38:03', 'test', '2026-11-17 17:39:04'),
(9, 1, 1, 1, '68.10', '65.10', NULL, NULL, NULL, NULL, 'approved', 2, '2026-11-24 08:37:19', NULL, '2026-11-24 08:26:41'),
(10, 1, 1, 2, '69.10', '66.10', NULL, NULL, NULL, NULL, 'approved', 2, '2026-11-24 08:37:50', NULL, '2026-11-24 08:26:41'),
(11, 1, 1, 3, '75.10', '72.10', NULL, NULL, NULL, NULL, 'approved', 2, '2026-11-24 08:37:53', NULL, '2026-11-24 08:26:41'),
(12, 1, 1, 3, '72.10', '73.00', NULL, NULL, NULL, NULL, 'approved', 2, '2026-11-26 14:52:45', NULL, '2026-11-24 09:09:05'),
(13, 5, 2, 1, '75.00', '74.10', NULL, NULL, NULL, NULL, 'approved', 2, '2026-11-26 13:59:50', NULL, '2026-11-26 13:59:24'),
(14, 24, 9, 1, '67.90', '65.90', 'teeeeeeessstttt', 'uploads/evidence/ev_f7ff9b0f1871d339.png', NULL, NULL, 'declined', 2, '2026-11-27 18:42:11', 'tesawdawdt', '2026-11-27 18:41:08'),
(15, 5, 4, 1, '69.40', '66.00', NULL, NULL, NULL, NULL, 'approved', 2, '2026-11-28 06:44:11', NULL, '2026-11-28 05:56:24'),
(16, 5, 4, 2, '70.40', '67.00', NULL, NULL, NULL, NULL, 'pending', NULL, NULL, NULL, '2026-11-28 05:56:24'),
(17, 5, 15, 1, '70.40', '70.60', NULL, 'uploads/evidence/ev_9fb108f21db7565c.jpg', NULL, NULL, 'pending', NULL, NULL, NULL, '2026-11-29 08:42:33'),
(18, 5, 15, 2, '70.40', '72.10', NULL, 'uploads/evidence/ev_9fb108f21db7565c.jpg', NULL, NULL, 'pending', NULL, NULL, NULL, '2026-11-29 08:42:33'),
(19, 5, 15, 3, '78.00', '82.20', NULL, 'uploads/evidence/ev_9fb108f21db7565c.jpg', NULL, NULL, 'pending', NULL, NULL, NULL, '2026-11-29 08:42:33');

-- --------------------------------------------------------

--
-- Table structure for table `fuel_price_trends`
--

CREATE TABLE `fuel_price_trends` (
  `station_id` int(11) NOT NULL,
  `fuel_type_id` int(11) NOT NULL,
  `trend` varchar(20) NOT NULL,
  `predicted_price` decimal(6,2) NOT NULL,
  `last_updated` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `fuel_price_trends`
--

INSERT INTO `fuel_price_trends` (`station_id`, `fuel_type_id`, `trend`, `predicted_price`, `last_updated`) VALUES
(0, 1, 'INCREASE', '66.18', '2026-11-29 08:07:33'),
(0, 2, 'INCREASE', '67.18', '2026-11-29 08:07:33'),
(0, 3, 'INCREASE', '85.70', '2026-11-29 08:07:33'),
(1, 1, 'INCREASE', '67.38', '2026-11-29 08:07:33'),
(1, 2, 'INCREASE', '68.38', '2026-11-29 08:07:33'),
(1, 3, 'INCREASE', '75.70', '2026-11-29 08:07:33'),
(2, 1, 'INCREASE', '76.38', '2026-11-29 08:07:33'),
(2, 2, 'INCREASE', '78.28', '2026-11-29 08:07:33'),
(2, 3, 'INCREASE', '82.70', '2026-11-29 08:07:33'),
(3, 1, 'INCREASE', '71.48', '2026-11-29 08:07:33'),
(3, 2, 'INCREASE', '72.48', '2026-11-29 08:07:33'),
(3, 3, 'INCREASE', '80.90', '2026-11-29 08:07:33'),
(3, 4, 'INCREASE', '1237.47', '2026-11-29 08:07:33'),
(4, 1, 'INCREASE', '68.28', '2026-11-29 08:07:33'),
(4, 2, 'INCREASE', '72.68', '2026-11-29 08:07:33'),
(4, 3, 'INCREASE', '79.90', '2026-11-29 08:07:33'),
(5, 1, 'INCREASE', '70.78', '2026-11-29 08:07:33'),
(5, 2, 'INCREASE', '71.68', '2026-11-29 08:07:33'),
(5, 3, 'INCREASE', '94.90', '2026-11-29 08:07:33'),
(6, 1, 'INCREASE', '77.48', '2026-11-29 08:07:33'),
(6, 2, 'INCREASE', '85.58', '2026-11-29 08:07:33'),
(6, 3, 'INCREASE', '98.20', '2026-11-29 08:07:33'),
(7, 1, 'INCREASE', '73.28', '2026-11-29 08:07:33'),
(7, 2, 'INCREASE', '71.28', '2026-11-29 08:07:33'),
(7, 3, 'INCREASE', '72.70', '2026-11-29 08:07:33'),
(8, 1, 'INCREASE', '66.48', '2026-11-29 08:07:33'),
(8, 2, 'INCREASE', '67.48', '2026-11-29 08:07:33'),
(8, 3, 'INCREASE', '85.80', '2026-11-29 08:07:33'),
(9, 1, 'INCREASE', '70.18', '2026-11-29 08:07:33'),
(9, 2, 'INCREASE', '71.18', '2026-11-29 08:07:33'),
(9, 3, 'INCREASE', '91.60', '2026-11-29 08:07:33'),
(10, 1, 'INCREASE', '70.48', '2026-11-29 08:07:33'),
(10, 2, 'INCREASE', '71.48', '2026-11-29 08:07:33'),
(10, 3, 'INCREASE', '76.90', '2026-11-29 08:07:33'),
(11, 1, 'INCREASE', '68.78', '2026-11-29 08:07:33'),
(11, 2, 'INCREASE', '69.78', '2026-11-29 08:07:33'),
(11, 3, 'INCREASE', '74.70', '2026-11-29 08:07:33'),
(12, 1, 'INCREASE', '70.58', '2026-11-29 08:07:33'),
(12, 2, 'INCREASE', '71.58', '2026-11-29 08:07:33'),
(12, 3, 'INCREASE', '76.70', '2026-11-29 08:07:33'),
(13, 1, 'INCREASE', '71.48', '2026-11-29 08:07:33'),
(13, 2, 'INCREASE', '72.48', '2026-11-29 08:07:33'),
(13, 3, 'INCREASE', '80.70', '2026-11-29 08:07:33'),
(14, 1, 'INCREASE', '74.68', '2026-11-29 08:07:33'),
(14, 2, 'INCREASE', '75.68', '2026-11-29 08:07:33'),
(14, 3, 'INCREASE', '82.70', '2026-11-29 08:07:33'),
(15, 1, 'INCREASE', '72.68', '2026-11-29 08:07:33'),
(15, 2, 'INCREASE', '72.68', '2026-11-29 08:07:33'),
(15, 3, 'INCREASE', '80.70', '2026-11-29 08:07:33'),
(16, 1, 'INCREASE', '70.38', '2026-11-29 08:07:33'),
(16, 2, 'INCREASE', '71.38', '2026-11-29 08:07:33'),
(16, 3, 'INCREASE', '76.70', '2026-11-29 08:07:33');

-- --------------------------------------------------------

--
-- Table structure for table `fuel_reading_history`
--

CREATE TABLE `fuel_reading_history` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `device_id` int(11) NOT NULL,
  `trip_id` varchar(50) NOT NULL,
  `fuel_percentage` decimal(5,2) NOT NULL,
  `fuel_liters` decimal(6,3) NOT NULL,
  `distance_km` decimal(8,2) NOT NULL,
  `segment_distance_km` decimal(6,2) NOT NULL,
  `average_speed_kmh` decimal(6,2) NOT NULL,
  `stop_count` int(11) NOT NULL DEFAULT 0,
  `consumption_rate` decimal(8,5) NOT NULL,
  `reading_source` enum('SIMULATED','SENSOR') NOT NULL DEFAULT 'SIMULATED',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `fuel_types`
--

CREATE TABLE `fuel_types` (
  `id` int(11) NOT NULL,
  `key_name` varchar(30) NOT NULL,
  `display_name` varchar(50) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `fuel_types`
--

INSERT INTO `fuel_types` (`id`, `key_name`, `display_name`, `sort_order`, `is_active`, `created_at`) VALUES
(1, 'regular', 'Regular Gasoline', 1, 1, '2026-11-13 07:03:51'),
(2, 'premium', 'Premium Gasoline', 2, 1, '2026-11-13 07:03:51'),
(3, 'diesel', 'Diesel', 3, 1, '2026-11-13 07:03:51'),
(4, 'kerosene', 'Kerosene', 4, 1, '2026-11-13 07:03:51');

-- --------------------------------------------------------

--
-- Table structure for table `ml_predictions`
--

CREATE TABLE `ml_predictions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `device_id` int(11) NOT NULL,
  `predicted_consumption_rate` decimal(8,5) NOT NULL,
  `current_fuel_liters` decimal(6,3) NOT NULL,
  `estimated_range_km` decimal(8,2) NOT NULL,
  `model_name` varchar(100) NOT NULL,
  `data_source` varchar(30) NOT NULL DEFAULT 'SIMULATED',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ml_predictions`
--

INSERT INTO `ml_predictions` (`id`, `user_id`, `device_id`, `predicted_consumption_rate`, `current_fuel_liters`, `estimated_range_km`, `model_name`, `data_source`, `created_at`) VALUES
(1, 1, 1, '0.02350', '3.500', '148.94', 'Random Forest Regression', 'SIMULATED', '2026-11-08 13:59:25'),
(2, 1, 1, '0.02310', '3.450', '149.35', 'Random Forest Regression', 'SIMULATED', '2026-11-09 13:59:25'),
(3, 1, 1, '0.02480', '3.400', '137.10', 'Random Forest Regression', 'SIMULATED', '2026-11-09 11:59:25'),
(4, 1, 1, '0.02395', '3.350', '139.87', 'Random Forest Regression', 'SENSOR', '2026-11-10 13:59:25'),
(5, 1, 1, '0.02560', '3.200', '125.00', 'Random Forest Regression', 'SENSOR', '2026-11-11 13:59:25'),
(6, 1, 1, '0.02410', '3.150', '130.71', 'Random Forest Regression', 'SENSOR', '2026-11-11 09:59:25'),
(7, 1, 1, '0.02280', '3.000', '131.58', 'Random Forest Regression', 'SENSOR', '2026-11-12 13:59:25'),
(8, 1, 1, '0.02320', '2.900', '125.00', 'Random Forest Regression', 'SENSOR', '2026-11-13 01:59:25'),
(9, 1, 1, '0.02400', '2.850', '118.75', 'Random Forest Regression', 'SENSOR', '2026-11-13 10:59:25'),
(10, 1, 1, '0.02350', '2.747', '116.89', 'Random Forest Regression', 'SENSOR', '2026-11-13 13:29:25'),
(11, 1, 2, '0.02350', '3.500', '148.94', 'Random Forest Regression', 'SIMULATED', '2026-11-08 14:05:32'),
(12, 1, 2, '0.02310', '3.450', '149.35', 'Random Forest Regression', 'SIMULATED', '2026-11-09 14:05:32'),
(13, 1, 2, '0.02480', '3.400', '137.10', 'Random Forest Regression', 'SIMULATED', '2026-11-09 12:05:32'),
(14, 1, 2, '0.02395', '3.350', '139.87', 'Random Forest Regression', 'SENSOR', '2026-11-10 14:05:32'),
(15, 1, 2, '0.02560', '3.200', '125.00', 'Random Forest Regression', 'SENSOR', '2026-11-11 14:05:32'),
(16, 1, 2, '0.02410', '3.150', '130.71', 'Random Forest Regression', 'SENSOR', '2026-11-11 10:05:32'),
(17, 1, 2, '0.02280', '3.000', '131.58', 'Random Forest Regression', 'SENSOR', '2026-11-12 14:05:32'),
(18, 1, 2, '0.02320', '2.900', '125.00', 'Random Forest Regression', 'SENSOR', '2026-11-13 02:05:32'),
(19, 1, 2, '0.02400', '2.850', '118.75', 'Random Forest Regression', 'SENSOR', '2026-11-13 11:05:32'),
(20, 1, 2, '0.02350', '2.747', '116.89', 'Random Forest Regression', 'SENSOR', '2026-11-13 13:35:32'),
(0, 1, 2, '0.11367', '2.552', '22.45', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 02:43:29'),
(0, 1, 2, '0.11367', '2.552', '22.45', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 02:43:40'),
(0, 1, 2, '0.11367', '2.552', '22.45', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 02:43:56'),
(0, 1, 2, '0.11367', '2.552', '22.45', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 02:45:35'),
(0, 1, 2, '0.11367', '2.552', '22.45', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 03:00:14'),
(0, 1, 2, '0.11367', '2.552', '22.45', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 03:00:23'),
(0, 1, 2, '0.11367', '0.000', '0.00', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 03:07:27'),
(0, 1, 2, '0.11367', '0.000', '0.00', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 03:18:47'),
(0, 1, 2, '0.11367', '1.700', '14.96', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 03:45:31'),
(0, 1, 2, '0.11367', '1.727', '15.19', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 03:45:41'),
(0, 1, 2, '0.11367', '1.727', '15.19', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 03:45:48'),
(0, 1, 2, '0.11367', '1.854', '16.31', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 03:45:59'),
(0, 1, 2, '0.11367', '0.000', '0.00', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 03:52:01'),
(0, 1, 2, '0.11367', '0.880', '7.74', 'Random Forest Regression (Warmup Mean)', 'SENSOR', '2026-11-29 03:55:40'),
(0, 1, 2, '0.02500', '2.420', '96.80', 'Random Forest Regression (Baseline)', 'SENSOR', '2026-11-29 03:59:00'),
(0, 1, 2, '0.02500', '2.475', '99.00', 'Random Forest Regression (Baseline)', 'SENSOR', '2026-11-29 04:01:15'),
(0, 1, 2, '0.02500', '2.640', '105.60', 'Random Forest Regression (Baseline)', 'SENSOR', '2026-11-29 04:01:25'),
(0, 1, 2, '0.02500', '2.695', '107.80', 'Random Forest Regression (Baseline)', 'SENSOR', '2026-11-29 04:06:15'),
(0, 1, 2, '0.02500', '0.000', '0.00', 'Random Forest Regression (Baseline)', 'SENSOR', '2026-11-29 04:21:59'),
(0, 1, 2, '0.03520', '3.160', '89.77', 'Random Forest Regression (Warmup)', 'SENSOR', '2026-11-29 05:23:54'),
(0, 1, 2, '0.03520', '1.680', '47.73', 'Random Forest Regression (Warmup)', 'SENSOR', '2026-11-29 05:54:37'),
(0, 1, 2, '0.03520', '1.680', '47.73', 'Random Forest Regression (Warmup)', 'SENSOR', '2026-11-29 05:54:38'),
(0, 1, 2, '0.03520', '3.080', '87.50', 'Random Forest Regression (Warmup)', 'SENSOR', '2026-11-29 07:50:47'),
(0, 1, 2, '0.03520', '3.080', '87.50', 'Random Forest Regression (Warmup)', 'SENSOR', '2026-11-29 07:51:11');

-- --------------------------------------------------------

--
-- Table structure for table `motorcycles`
--

CREATE TABLE `motorcycles` (
  `motorcycleID` int(11) NOT NULL,
  `userID` int(11) NOT NULL,
  `brand` varchar(50) NOT NULL,
  `model` varchar(50) NOT NULL,
  `yearModel` year(4) NOT NULL,
  `tankCapacity` decimal(5,2) NOT NULL,
  `plateNumber` varchar(20) NOT NULL,
  `fuelType` enum('Regular','Premium','Diesel') NOT NULL,
  `createdAt` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `motorcycles`
--

INSERT INTO `motorcycles` (`motorcycleID`, `userID`, `brand`, `model`, `yearModel`, `tankCapacity`, `plateNumber`, `fuelType`, `createdAt`) VALUES
(1, 1, 'Honda', 'Beat Fi', 2020, '4.00', '0701-1201929', 'Premium', '2026-11-13 23:04:13'),
(2, 24, 'Honda', 'Click 125', 2023, '3.50', 'ASD123', 'Regular', '2026-11-28 02:42:59'),
(3, 5, 'Honda', 'ADV160', 2025, '8.60', 'QWERT123', 'Regular', '2026-11-28 14:04:28'),
(4, 27, 'Honda', 'Beat', 2021, '3.00', 'WDC-2345', 'Regular', '2026-11-28 14:56:01');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `device_id` int(11) DEFAULT NULL,
  `type` varchar(50) NOT NULL,
  `title` varchar(150) NOT NULL,
  `body` text DEFAULT NULL,
  `message` text DEFAULT NULL,
  `link` varchar(255) DEFAULT NULL,
  `context_json` text DEFAULT NULL,
  `anomaly_key` varchar(100) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `device_id`, `type`, `title`, `body`, `message`, `link`, `context_json`, `anomaly_key`, `is_read`, `created_at`) VALUES
(1, 2, NULL, 'price_request', 'New Fuel Price Suggestion', 'A user suggested 1 price update(s) for FERC Fuels.', NULL, 'admin.php', NULL, NULL, 1, '2026-11-13 07:55:05'),
(2, 1, NULL, 'request_approved', 'Price Suggestion Approved', 'Your price update was approved!', NULL, 'index.php', NULL, NULL, 1, '2026-11-13 07:56:28'),
(3, 2, NULL, 'price_request', 'New Fuel Price Suggestion', 'A user suggested 1 price update(s) for FERC Fuels.', NULL, 'admin.php', NULL, NULL, 1, '2026-11-13 08:00:02'),
(4, 1, NULL, 'request_approved', 'Price Suggestion Approved', 'Your price update was approved!', NULL, 'index.php', NULL, NULL, 1, '2026-11-13 08:00:34'),
(5, 2, NULL, 'price_request', 'New Fuel Price Suggestion', 'A user suggested 3 price update(s) for Shell.', NULL, 'admin.php', NULL, NULL, 1, '2026-11-14 03:18:18'),
(6, 1, NULL, 'request_approved', 'Price Suggestion Approved', 'Your price update was approved!', NULL, 'index.php', NULL, NULL, 1, '2026-11-14 03:19:25'),
(7, 2, NULL, 'price_request', 'New Fuel Price Suggestion', 'A user suggested 1 price update(s) for Cebu Zebra.', NULL, 'admin.php', NULL, NULL, 1, '2026-11-14 03:20:03'),
(8, 2, NULL, 'price_request', 'New Fuel Price Suggestion', 'A user suggested 1 price update(s) for Petron.', NULL, 'admin.php', NULL, NULL, 1, '2026-11-14 08:24:14'),
(9, 1, NULL, 'request_approved', 'Price Suggestion Approved', 'Your price update was approved!', NULL, 'index.php', NULL, NULL, 1, '2026-11-17 17:09:50'),
(10, 2, NULL, 'price_request', 'New Fuel Price Suggestion', 'A user suggested 1 price update(s) for FERC Fuels.', NULL, 'admin.php', NULL, NULL, 1, '2026-11-17 17:39:04'),
(11, 1, NULL, 'request_approved', 'Price Suggestion Approved', 'Your price update was approved!', NULL, 'index.php', NULL, NULL, 1, '2026-11-24 08:37:19'),
(12, 1, NULL, 'request_approved', 'Price Suggestion Approved', 'Your price update was approved!', NULL, 'index.php', NULL, NULL, 1, '2026-11-24 08:37:50'),
(13, 1, NULL, 'request_approved', 'Price Suggestion Approved', 'Your price update was approved!', NULL, 'index.php', NULL, NULL, 1, '2026-11-24 08:37:53'),
(14, 1, NULL, 'request_declined', 'Price Suggestion Declined', 'Reason: test', NULL, 'index.php', NULL, NULL, 1, '2026-11-24 08:38:03'),
(15, 2, NULL, 'price_request', 'New Fuel Price Suggestion', 'A user suggested 1 price update(s) for Seaoil.', NULL, 'admin.php', NULL, NULL, 1, '2026-11-24 09:09:05'),
(16, 2, NULL, 'price_request', 'New Fuel Price Suggestion', 'A user suggested 1 price update(s) for FERC Fuels.', NULL, 'admin.php', NULL, NULL, 1, '2026-11-26 13:59:24'),
(17, 5, NULL, 'request_approved', 'Price Suggestion Approved', 'Your price update was approved!', NULL, 'index.php', NULL, NULL, 0, '2026-11-26 13:59:50'),
(18, 1, NULL, 'request_approved', 'Price Suggestion Approved', 'Your price update was approved!', NULL, 'index.php', NULL, NULL, 1, '2026-11-26 14:52:45'),
(19, 1, NULL, 'request_approved', 'Price Suggestion Approved', 'Your price update was approved!', NULL, 'index.php', NULL, NULL, 1, '2026-11-26 18:41:34'),
(20, 1, NULL, 'request_declined', 'Price Suggestion Declined', 'Reason: test ra', NULL, 'index.php', NULL, NULL, 1, '2026-11-26 18:41:53'),
(21, 1, NULL, 'request_approved', 'Price Suggestion Approved', 'Your price update was approved!', NULL, 'index.php', NULL, NULL, 1, '2026-11-26 18:56:56'),
(22, 2, NULL, 'price_request', 'New Fuel Price Suggestion', 'A user suggested 1 price update(s) for Petron.', NULL, 'admin.php', NULL, NULL, 1, '2026-11-27 18:41:08'),
(23, 24, NULL, 'request_declined', 'Price Suggestion Declined', 'Reason: tesawdawdt', NULL, 'index.php', NULL, NULL, 0, '2026-11-27 18:42:11'),
(24, 2, NULL, 'price_request', 'New Fuel Price Suggestion', 'A user suggested 2 price update(s) for Petron.', NULL, 'admin.php', NULL, NULL, 0, '2026-11-28 05:56:24'),
(25, 5, NULL, 'request_approved', 'Price Suggestion Approved', 'Your price update was approved!', NULL, 'index.php', NULL, NULL, 0, '2026-11-28 06:44:11'),
(26, 2, NULL, 'price_request', 'New Fuel Price Suggestion', 'A user suggested 3 price update(s) for Phoenix.', NULL, 'admin.php', NULL, NULL, 0, '2026-11-29 08:42:33'),
(27, 1, 2, 'CONSUMPTION_LOW', 'Abnormal Fuel Consumption (Low)', 'Your recent trip used 37.1% lower fuel per km than usual. Trip: 1.30%/km. Average: 2.07%/km over 9 trips.', 'Your recent trip used 37.1% lower fuel per km than usual. Trip: 1.30%/km. Average: 2.07%/km over 9 trips.', NULL, NULL, NULL, 0, '2026-11-29 14:00:24'),
(28, 1, 2, 'CONSUMPTION_HIGH', 'Unusual Fuel Reading Detected (High)', 'Isolation Forest flagged an unusual reading (10.00%/km vs median 1.30%/km, higher than normal).', 'Isolation Forest flagged an unusual reading (10.00%/km vs median 1.30%/km, higher than normal).', NULL, NULL, NULL, 0, '2026-11-29 14:02:21');

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `key_name` varchar(60) NOT NULL,
  `value` text DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`key_name`, `value`, `updated_by`, `updated_at`) VALUES
('currency_symbol', '₱', NULL, '2026-11-28 06:46:18'),
('default_tank_liters', '5', NULL, '2026-11-28 23:35:23'),
('duplicate_window_hours', '24', NULL, '2026-11-26 18:20:35'),
('maintenance_message', 'The system is under maintenance.', NULL, '2026-11-26 18:20:35'),
('maintenance_mode', '0', NULL, '2026-11-28 23:36:54'),
('requests_auto_approve', '0', NULL, '2026-11-26 18:20:35'),
('timezone', 'Asia/Manila', NULL, '2026-11-26 18:20:35');

-- --------------------------------------------------------

--
-- Table structure for table `stations`
--

CREATE TABLE `stations` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `brand` varchar(80) DEFAULT NULL,
  `address` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `lat` decimal(10,7) NOT NULL,
  `lng` decimal(10,7) NOT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `status` enum('active','inactive','archived') NOT NULL DEFAULT 'active',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stations`
--

INSERT INTO `stations` (`id`, `name`, `brand`, `address`, `description`, `lat`, `lng`, `logo_path`, `status`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'Seaoil Looc', NULL, 'Tiangge Road, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.3036027', '123.9470485', NULL, 'archived', 2, '2026-11-13 07:47:24', '2026-11-28 06:57:12'),
(2, 'FERC Fuels', NULL, 'Cebu North Road, Consolacion, 6001 Cebu, Philippines', NULL, '10.3698676', '123.9533793', NULL, 'active', 2, '2026-11-13 07:48:04', '2026-11-13 07:48:04'),
(3, 'Petron', 'Petron', 'M.C. Briones Street, Mandaue, 6014 Central Visayas, Philippines', NULL, '10.3549055', '123.9497581', NULL, 'active', 2, '2026-11-13 07:48:49', '2026-11-13 07:48:49'),
(4, 'Petron', 'Petron', 'Cebu North Road, Consolacion, 6001 Cebu, Philippines', NULL, '10.3767316', '123.9599220', NULL, 'active', 2, '2026-11-13 07:49:55', '2026-11-13 07:49:55'),
(5, 'Petron', 'Petron', 'Manuel L. Quezon National Highway, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.3233828', '123.9710545', NULL, 'active', 2, '2026-11-13 12:13:55', '2026-11-13 12:13:55'),
(6, 'Shell', 'Shell', 'Pajo-Basak-Marigondon Road, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.3087062', '123.9612873', NULL, 'active', 2, '2026-11-13 12:16:16', '2026-11-13 12:16:16'),
(7, 'Shell', 'Shell', 'A.C. Cortes Avenue, Mandaue, 6014 Central Visayas, Philippines', NULL, '10.3278866', '123.9508518', NULL, 'active', 2, '2026-11-13 12:17:47', '2026-11-13 12:17:47'),
(8, 'Lights Fuel Cambaro', NULL, 'A.C. Cortes Avenue, Mandaue, 6014 Central Visayas, Philippines', NULL, '10.3276847', '123.9516471', NULL, 'active', 2, '2026-11-13 12:19:05', '2026-11-28 00:50:59'),
(9, 'Petron', 'Petron', 'Manuel L. Quezon National Highway, Cordova, 6017 Cebu, Philippines', NULL, '10.2714731', '123.9460311', NULL, 'active', 2, '2026-11-13 12:21:05', '2026-11-13 12:21:05'),
(10, 'Seaoil - Lapu-Lapu City Hall', 'SEAOIL', 'Manuel L. Quezon National Highway, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.3193942', '123.9657731', NULL, 'active', 2, '2026-11-13 14:26:28', '2026-11-28 00:50:16'),
(11, 'Cebu Zebra', NULL, 'Manuel L. Quezon National Highway, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.3178067', '123.9633870', NULL, 'active', 2, '2026-11-13 14:26:58', '2026-11-13 14:26:58'),
(12, 'Blu Energy Pajo', NULL, 'Manuel Luis Quezon National Highway, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.3128117', '123.9563682', NULL, 'active', 2, '2026-11-13 14:27:40', '2026-11-28 00:49:38'),
(13, 'Petron', 'Petron', 'Pajo-Basak-Marigondon Road, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.3112359', '123.9609189', NULL, 'active', 2, '2026-11-13 14:28:26', '2026-11-13 14:28:26'),
(14, 'Caltex', 'Caltex', 'D.M. Cortes Avenue, Mandaue, 6014 Central Visayas, Philippines', NULL, '10.3343211', '123.9497453', NULL, 'active', 2, '2026-11-13 14:29:02', '2026-11-13 14:29:02'),
(15, 'Phoenix', 'Phoenix', 'D.M. Cortes Avenue, Mandaue, 6014 Central Visayas, Philippines', NULL, '10.3352445', '123.9502206', NULL, 'active', 2, '2026-11-13 14:29:25', '2026-11-13 14:29:25'),
(16, 'Seaoil', 'SEAOIL', 'D.M. Cortes Avenue, Mandaue, 6014 Central Visayas, Philippines', NULL, '10.3365345', '123.9528961', NULL, 'active', 2, '2026-11-13 15:25:58', '2026-11-13 15:25:58'),
(0, 'PTT Gas Station', NULL, 'Pajo-Basak-Marigondon Road, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.3050647', '123.9603928', NULL, 'active', 2, '2026-11-24 06:18:19', '2026-11-24 06:18:19'),
(0, 'Petron', 'Petron', 'P. Rodriguez Street, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2951169', '123.9456652', NULL, 'active', 2, '2026-11-24 09:02:24', '2026-11-24 09:02:24'),
(0, 'Shell', 'Shell', 'P. Rodriguez Street, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2956100', '123.9456486', NULL, 'active', 2, '2026-11-24 09:03:02', '2026-11-24 09:03:02'),
(0, 'Rephil', 'RePhil', 'S. Osmeña Street, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.3036974', '123.9559039', NULL, 'active', 2, '2026-11-24 09:03:52', '2026-11-24 09:03:52'),
(0, 'Shell', 'Shell', 'D.M. Cortes Avenue, Mandaue, 6014 Central Visayas, Philippines', NULL, '10.3372695', '123.9536382', NULL, 'active', 2, '2026-11-24 09:05:47', '2026-11-24 09:05:47'),
(0, 'Shell', 'Shell', 'D.M. Cortes Avenue, Mandaue, 6014 Central Visayas, Philippines', NULL, '10.3372695', '123.9536382', NULL, 'active', 2, '2026-11-24 09:06:43', '2026-11-24 09:06:43'),
(0, 'Caltex Sangi', 'Caltex', 'Manuel Luis Quezon National Highway, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.3113619', '123.9538270', NULL, 'active', 2, '2026-11-28 00:46:45', '2026-11-28 00:46:45'),
(0, 'Petron Canjulao', 'Petron', 'P. Rodriguez Street, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2951169', '123.9456652', NULL, 'active', 2, '2026-11-28 00:47:16', '2026-11-28 00:47:16'),
(0, 'Shell Canjulao', 'Shell', 'P. Rodriguez Street, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2956100', '123.9456486', NULL, 'active', 2, '2026-11-28 00:47:26', '2026-11-28 00:47:26'),
(0, 'Caltex Canjulao', 'Caltex', 'Tiangge Road, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2940318', '123.9459240', NULL, 'active', 2, '2026-11-28 00:47:36', '2026-11-28 00:47:36'),
(0, 'Petron Pajo', 'Petron', '8X74+22M, M.L. Quezon National Highway, Lapu-Lapu, 6015 Cebu', NULL, '10.3125443', '123.9552587', NULL, 'active', 2, '2026-11-28 00:49:20', '2026-11-28 00:49:20'),
(0, 'Shell Cambaro', 'Shell', 'A.C. Cortes Avenue, Mandaue, 6014 Central Visayas, Philippines', NULL, '10.3278866', '123.9508518', NULL, 'active', 2, '2026-11-28 00:51:29', '2026-11-28 00:51:29'),
(0, 'Star Oil Canjulao', 'Star Oil', 'Canjulao - Looc Road, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2924334', '123.9452492', NULL, 'active', 2, '2026-11-28 00:52:22', '2026-11-28 00:52:22'),
(0, 'Petron Babag', 'Petron', 'Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2848869', '123.9444999', NULL, 'active', 2, '2026-11-28 00:53:07', '2026-11-28 00:53:07'),
(0, 'RePhil Cordova Poblacion', 'RePhil', 'Manuel L. Quezon National Highway, Cordova, 6017 Cebu, Philippines', NULL, '10.2576646', '123.9489638', NULL, 'active', 2, '2026-11-28 00:55:23', '2026-11-28 00:55:23'),
(0, 'Shell Cordova Dapitan', 'Shell', 'Manuel L. Quezon National Highway, Cordova, 6017 Cebu, Philippines', NULL, '10.2611861', '123.9478345', NULL, 'active', 2, '2026-11-28 00:55:55', '2026-11-28 00:55:55'),
(0, 'Total Basak', 'Total', 'Pajo-Basak-Marigondon Road, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2914684', '123.9665647', NULL, 'active', 2, '2026-11-28 00:56:57', '2026-11-28 00:56:57'),
(0, 'Sea Oil Basak', NULL, '7XR8+QHH, Pak-Pakan Rd, Lapu-Lapu, Cebu', NULL, '10.2918759', '123.9664650', NULL, 'active', 2, '2026-11-28 00:57:55', '2026-11-28 00:57:55'),
(0, 'Caltex Basak', 'Caltex', 'Pajo-Basak-Marigondon Road, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2929225', '123.9659318', NULL, 'active', 2, '2026-11-28 00:58:32', '2026-11-28 00:58:32'),
(0, 'Petron Basak', 'Petron', 'Basak - Marigondon Road, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2833520', '123.9705710', NULL, 'active', 2, '2026-11-28 00:59:31', '2026-11-28 00:59:31'),
(0, 'jetti', 'Jetti', 'Basak - Marigondon Road, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2828614', '123.9709393', NULL, 'active', 2, '2026-11-28 00:59:53', '2026-11-28 00:59:53'),
(0, 'Petron Tipolo', 'Petron', '8WGQ+3HR, J. Ouano St, Mandaue, 6014 Cebu', NULL, '10.3251421', '123.9388597', NULL, 'active', 2, '2026-11-28 01:01:10', '2026-11-28 01:01:10'),
(0, 'Light Fuels', 'Light Fuels', 'Ouano Avenue, Mandaue, 6014 Central Visayas, Philippines', NULL, '10.3253458', '123.9384800', NULL, 'active', 2, '2026-11-28 01:01:43', '2026-11-28 01:01:43'),
(0, 'Orient Fuel', NULL, '8WFV+XR9, Mandaue, Cebu', NULL, '10.3248307', '123.9444923', NULL, 'active', 2, '2026-11-28 01:02:46', '2026-11-28 01:02:46'),
(0, 'Shell', 'Shell', 'D.M. Cortes Avenue, Mandaue, 6014 Central Visayas, Philippines', NULL, '10.3372695', '123.9536382', NULL, 'active', 2, '2026-11-28 01:03:57', '2026-11-28 01:03:57'),
(0, 'Sea Oil - Plaridel', NULL, '8XP3+J4G, Plaridel St, Mandaue, 6014 Cebu', NULL, '10.3365203', '123.9528769', NULL, 'active', 2, '2026-11-28 01:04:51', '2026-11-28 01:04:51'),
(0, 'Shell - Alang-alang', 'Shell', 'U.N. Ave, Mandaue, 6014 Cebu', NULL, '10.3390217', '123.9532632', NULL, 'active', 2, '2026-11-28 01:05:44', '2026-11-28 01:05:44'),
(0, 'Petron Babag', 'Petron', 'Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2848869', '123.9444999', NULL, 'active', 2, '2026-11-28 02:53:41', '2026-11-28 02:53:41'),
(0, 'Seaoil', 'SEAOIL', 'Tiangge Road, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.3036027', '123.9470485', NULL, 'active', 2, '2026-11-29 12:15:26', '2026-11-29 12:15:26'),
(0, 'Petron Canjulao', 'Petron', 'P. Rodriguez Street, Lapu-Lapu, 6015 Central Visayas, Philippines', NULL, '10.2951169', '123.9456652', NULL, 'active', 2, '2026-12-01 08:14:55', '2026-12-01 08:14:55');

-- --------------------------------------------------------

--
-- Table structure for table `system_evaluations`
--

CREATE TABLE `system_evaluations` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `respondent_role` varchar(60) NOT NULL DEFAULT 'Motorcycle Rider (Gun-ob)',
  `reliability` tinyint(4) NOT NULL,
  `accuracy` tinyint(4) NOT NULL,
  `usability` tinyint(4) NOT NULL,
  `usefulness` tinyint(4) NOT NULL,
  `overall_acceptability` decimal(4,2) NOT NULL,
  `comments` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `system_evaluations`
--

INSERT INTO `system_evaluations` (`id`, `user_id`, `respondent_role`, `reliability`, `accuracy`, `usability`, `usefulness`, `overall_acceptability`, `comments`, `created_at`, `updated_at`) VALUES
(1, 1, 'Motorcycle Rider (Gun-ob)', 5, 5, 5, 5, '5.00', 'yfhg', '2026-12-01 06:58:33', '2026-12-01 06:58:33');

-- --------------------------------------------------------

--
-- Table structure for table `trip_segments`
--

CREATE TABLE `trip_segments` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `device_id` int(11) NOT NULL,
  `gps_lat` decimal(10,7) NOT NULL,
  `gps_lng` decimal(10,7) NOT NULL,
  `fuel_percentage` decimal(5,2) NOT NULL,
  `distance_km` decimal(8,4) DEFAULT NULL,
  `consumption_pct_per_km` decimal(8,4) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `trip_segments`
--

INSERT INTO `trip_segments` (`id`, `user_id`, `device_id`, `gps_lat`, `gps_lng`, `fuel_percentage`, `distance_km`, `consumption_pct_per_km`, `created_at`) VALUES
(1, 1, 2, '10.2985000', '123.9499000', '90.00', '0.0000', NULL, '2026-11-13 11:57:22'),
(2, 1, 2, '10.2991000', '123.9502000', '89.60', '0.0650', '2.0000', '2026-11-13 11:59:22'),
(3, 1, 2, '10.2998000', '123.9507000', '89.20', '0.0780', '2.0000', '2026-11-13 12:01:22'),
(4, 1, 2, '10.3005000', '123.9512000', '88.00', '0.6000', '2.0000', '2026-11-13 12:05:22'),
(5, 1, 2, '10.3010000', '123.9518000', '85.00', '0.0000', NULL, '2026-11-13 10:45:22'),
(6, 1, 2, '10.3020000', '123.9525000', '84.50', '0.0800', '2.4000', '2026-11-13 10:48:22'),
(7, 1, 2, '10.3030000', '123.9532000', '83.90', '0.0900', '2.4000', '2026-11-13 10:52:22'),
(8, 1, 2, '10.3045000', '123.9540000', '81.00', '1.2100', '2.4000', '2026-11-13 10:55:22'),
(9, 1, 2, '10.3050000', '123.9550000', '75.00', '0.0000', NULL, '2026-11-12 13:35:22'),
(10, 1, 2, '10.3065000', '123.9560000', '74.40', '0.1500', '1.8000', '2026-11-12 13:39:22'),
(11, 1, 2, '10.3080000', '123.9570000', '73.60', '0.1400', '1.8000', '2026-11-12 13:43:22'),
(12, 1, 2, '10.3100000', '123.9585000', '68.00', '1.4000', '1.8000', '2026-11-12 13:50:22'),
(13, 1, 2, '10.3028892', '123.9482585', '53.00', NULL, NULL, '2026-11-29 11:37:57'),
(14, 1, 2, '10.3027491', '123.9482411', '53.00', '0.0157', NULL, '2026-11-29 11:38:33'),
(15, 1, 2, '10.3028067', '123.9481928', '53.00', '0.0083', NULL, '2026-11-29 11:40:15'),
(16, 1, 2, '10.3028893', '123.9482585', '53.00', '0.0117', NULL, '2026-11-29 11:42:08'),
(17, 1, 2, '10.3028218', '123.9481381', '53.00', '0.0152', NULL, '2026-11-29 11:43:02'),
(18, 1, 2, '10.3028826', '123.9482328', '76.00', '0.0124', NULL, '2026-11-29 12:10:58'),
(19, 1, 2, '10.3028904', '123.9482309', '76.00', '0.0009', NULL, '2026-11-29 12:17:19'),
(20, 1, 2, '10.3028637', '123.9482498', '76.00', '0.0036', NULL, '2026-11-29 12:18:51'),
(21, 1, 2, '10.3036348', '123.9481037', '76.00', '0.0872', NULL, '2026-11-29 12:22:17'),
(22, 1, 2, '10.3036710', '123.9480686', '74.00', '0.0056', NULL, '2026-11-29 12:24:32'),
(23, 1, 2, '10.3036577', '123.9480346', '74.00', '0.0040', NULL, '2026-11-29 12:26:19'),
(24, 1, 2, '10.3035860', '123.9472341', '73.00', '0.0879', NULL, '2026-11-29 12:29:34'),
(25, 1, 2, '10.3036354', '123.9472662', '68.00', '0.0065', NULL, '2026-11-29 12:30:18'),
(26, 1, 2, '10.3036345', '123.9480988', '98.00', '0.0911', NULL, '2026-11-29 12:32:02'),
(27, 1, 2, '10.3036130', '123.9480828', '98.00', '0.0030', NULL, '2026-11-29 12:32:09'),
(28, 1, 2, '10.3028549', '123.9481787', '79.00', '0.0849', NULL, '2026-11-29 12:34:59'),
(29, 1, 2, '10.3028772', '123.9482532', '73.00', '0.0085', NULL, '2026-11-29 12:36:11'),
(30, 1, 2, '10.3028645', '123.9482565', '73.00', '0.0015', NULL, '2026-11-29 12:36:29'),
(31, 1, 2, '10.3039126', '123.9474061', '70.00', NULL, NULL, '2026-11-29 13:09:28'),
(32, 1, 2, '10.3046593', '123.9474792', '70.00', '0.0834', NULL, '2026-11-29 13:09:29'),
(33, 1, 2, '10.3054020', '123.9475919', '70.00', '0.0835', NULL, '2026-11-29 13:09:48'),
(34, 1, 2, '10.3061225', '123.9476999', '70.00', '0.0810', NULL, '2026-11-29 13:10:05'),
(35, 1, 2, '10.3068390', '123.9478282', '70.00', '0.0809', NULL, '2026-11-29 13:10:25'),
(36, 1, 2, '10.3075990', '123.9479564', '70.00', '0.0857', NULL, '2026-11-29 13:10:42'),
(37, 1, 2, '10.3087880', '123.9481310', '70.00', '0.1336', NULL, '2026-11-29 13:11:03'),
(38, 1, 2, '10.3094908', '123.9483456', '66.00', '0.0816', NULL, '2026-11-29 13:11:16'),
(39, 1, 2, '10.3098493', '123.9490131', '79.00', '0.0832', NULL, '2026-11-29 13:11:31'),
(40, 1, 2, '10.3101750', '123.9496749', '79.00', '0.0810', NULL, '2026-11-29 13:11:48'),
(41, 1, 2, '10.3105335', '123.9503449', '70.00', '0.0834', NULL, '2026-11-29 13:12:17'),
(42, 1, 2, '10.3108283', '123.9510129', '70.00', '0.0801', NULL, '2026-11-29 13:12:33'),
(43, 1, 2, '10.3114769', '123.9536570', '70.00', '0.2981', NULL, '2026-11-29 13:13:23'),
(44, 1, 2, '10.3118943', '123.9543070', '70.00', '0.0849', NULL, '2026-11-29 13:13:32'),
(45, 1, 2, '10.3122923', '123.9549699', '70.00', '0.0850', NULL, '2026-11-29 13:13:42'),
(46, 1, 2, '10.3126354', '123.9556301', '70.00', '0.0817', NULL, '2026-11-29 13:13:53'),
(47, 1, 2, '10.3138392', '123.9588931', '70.00', '0.3812', NULL, '2026-11-29 13:14:57'),
(48, 1, 2, '10.3132538', '123.9593535', '70.00', '0.0823', NULL, '2026-11-29 13:15:09'),
(49, 1, 2, '10.3138618', '123.9589228', '70.00', '0.0824', NULL, '2026-11-29 13:15:35'),
(50, 1, 2, '10.3146025', '123.9587566', '79.00', '0.0843', NULL, '2026-11-29 13:15:49'),
(51, 1, 2, '10.3150944', '123.9594157', '79.00', '0.0905', NULL, '2026-11-29 13:15:53'),
(52, 1, 2, '10.3155656', '123.9600578', '79.00', '0.0876', NULL, '2026-11-29 13:16:00'),
(53, 1, 2, '10.3160053', '123.9606581', '68.00', '0.0819', NULL, '2026-11-29 13:16:06'),
(54, 1, 2, '10.3164546', '123.9612782', '68.00', '0.0842', NULL, '2026-11-29 13:16:14'),
(55, 1, 2, '10.3168919', '123.9618603', '68.00', '0.0801', NULL, '2026-11-29 13:16:20'),
(56, 1, 2, '10.3173352', '123.9624701', '68.00', '0.0829', NULL, '2026-11-29 13:16:26'),
(57, 1, 2, '10.3177654', '123.9630954', '68.00', '0.0835', NULL, '2026-11-29 13:16:39'),
(58, 1, 2, '10.3179420', '123.9633918', '78.00', '0.0379', NULL, '2026-11-29 13:23:20'),
(59, 1, 2, '10.3184480', '123.9640311', '78.00', '0.0898', NULL, '2026-11-29 13:23:21'),
(60, 1, 2, '10.3188869', '123.9646709', '68.00', '0.0853', NULL, '2026-11-29 13:23:27'),
(61, 1, 2, '10.3194517', '123.9656133', '68.00', '0.1207', NULL, '2026-11-29 13:27:48'),
(62, 1, 2, '10.3194200', '123.9656000', '68.00', '0.0038', NULL, '2026-11-29 13:28:19'),
(63, 1, 2, '10.3194597', '123.9656016', '60.00', '0.0044', NULL, '2026-11-29 13:41:11'),
(64, 1, 2, '10.3194642', '123.9655999', '60.00', '0.0005', NULL, '2026-11-29 13:41:22'),
(65, 1, 2, '10.3194600', '123.9655817', '60.00', '0.0020', NULL, '2026-11-29 13:45:03'),
(66, 1, 2, '10.3194633', '123.9655933', '60.00', '0.0013', NULL, '2026-11-29 13:45:33'),
(67, 1, 2, '10.3194767', '123.9655983', '74.00', '0.0016', NULL, '2026-11-29 13:52:09'),
(68, 1, 2, '10.3195003', '123.9655986', '70.00', '0.0026', '1.2996', '2026-11-29 14:00:20'),
(69, 1, 2, '10.3194965', '123.9656002', '70.00', '0.0005', NULL, '2026-11-29 14:01:08'),
(70, 1, 2, '10.3197700', '123.9658233', '70.00', '0.0390', NULL, '2026-11-29 14:01:09'),
(71, 1, 2, '10.3199900', '123.9661350', '70.00', '0.0420', NULL, '2026-11-29 14:01:10'),
(72, 1, 2, '10.3202317', '123.9664800', '70.00', '0.0463', NULL, '2026-11-29 14:01:14'),
(73, 1, 2, '10.3199833', '123.9660633', '70.00', '0.0533', NULL, '2026-11-29 14:01:34'),
(74, 1, 2, '10.3197400', '123.9657200', '70.00', '0.0463', NULL, '2026-11-29 14:01:37'),
(75, 1, 2, '10.3195017', '123.9653783', '70.00', '0.0458', NULL, '2026-11-29 14:01:40'),
(76, 1, 2, '10.3192583', '123.9650417', '70.00', '0.0457', NULL, '2026-11-29 14:01:43'),
(77, 1, 2, '10.3190333', '123.9647183', '70.00', '0.0433', NULL, '2026-11-29 14:01:46'),
(78, 1, 2, '10.3188117', '123.9644033', '70.00', '0.0424', NULL, '2026-11-29 14:01:50'),
(79, 1, 2, '10.3185833', '123.9640967', '70.00', '0.0421', NULL, '2026-11-29 14:01:57'),
(80, 1, 2, '10.3183317', '123.9637383', '63.00', '0.0482', '10.0000', '2026-11-29 14:02:19'),
(81, 1, 2, '10.3181050', '123.9634250', '63.00', '0.0425', NULL, '2026-11-29 14:02:23'),
(82, 1, 2, '10.3178300', '123.9630500', '63.00', '0.0512', NULL, '2026-11-29 14:02:27'),
(83, 1, 2, '10.3176117', '123.9627383', '63.00', '0.0419', NULL, '2026-11-29 14:02:30'),
(84, 1, 2, '10.3173917', '123.9624367', '63.00', '0.0411', NULL, '2026-11-29 14:02:34'),
(85, 1, 2, '10.3171550', '123.9620917', '63.00', '0.0460', NULL, '2026-11-29 14:02:37'),
(86, 1, 2, '10.3169167', '123.9617383', '63.00', '0.0469', NULL, '2026-11-29 14:02:42'),
(87, 1, 2, '10.3166983', '123.9614217', '63.00', '0.0423', NULL, '2026-11-29 14:02:47'),
(88, 1, 2, '10.3164450', '123.9610900', '63.00', '0.0459', NULL, '2026-11-29 14:02:51'),
(89, 1, 2, '10.3161883', '123.9607367', '63.00', '0.0480', NULL, '2026-11-29 14:02:55'),
(90, 1, 2, '10.3159400', '123.9604050', '63.00', '0.0456', NULL, '2026-11-29 14:02:59'),
(91, 1, 2, '10.3157017', '123.9600650', '63.00', '0.0457', NULL, '2026-11-29 14:03:03'),
(92, 1, 2, '10.3154583', '123.9597467', '63.00', '0.0441', NULL, '2026-11-29 14:03:07'),
(93, 1, 2, '10.3152367', '123.9594333', '63.00', '0.0422', NULL, '2026-11-29 14:03:12'),
(94, 1, 2, '10.3150050', '123.9591100', '63.00', '0.0438', NULL, '2026-11-29 14:03:16'),
(95, 1, 2, '10.3147750', '123.9587883', '63.00', '0.0435', NULL, '2026-11-29 14:03:23'),
(96, 1, 2, '10.3146650', '123.9586400', '63.00', '0.0203', NULL, '2026-11-29 14:05:49'),
(97, 1, 2, '10.3144367', '123.9583633', '63.00', '0.0395', NULL, '2026-11-29 14:06:22'),
(98, 1, 2, '10.3141867', '123.9580850', '63.00', '0.0412', NULL, '2026-11-29 14:06:30'),
(99, 1, 2, '10.3139283', '123.9577650', '63.00', '0.0453', NULL, '2026-11-29 14:06:40'),
(100, 1, 2, '10.3137017', '123.9574267', '63.00', '0.0448', NULL, '2026-11-29 14:06:46'),
(101, 1, 2, '10.3134867', '123.9570717', '63.00', '0.0456', NULL, '2026-11-29 14:06:54'),
(102, 1, 2, '10.3132600', '123.9567317', '63.00', '0.0449', NULL, '2026-11-29 14:07:00'),
(103, 1, 2, '10.3130500', '123.9564250', '63.00', '0.0409', NULL, '2026-11-29 14:07:07'),
(104, 1, 2, '10.3128617', '123.9560867', '63.00', '0.0425', NULL, '2026-11-29 14:07:13'),
(105, 1, 2, '10.3126750', '123.9557500', '63.00', '0.0423', NULL, '2026-11-29 14:07:21'),
(106, 1, 2, '10.3124583', '123.9553883', '63.00', '0.0463', NULL, '2026-11-29 14:07:31'),
(107, 1, 2, '10.3122767', '123.9550617', '63.00', '0.0410', NULL, '2026-11-29 14:07:36'),
(108, 1, 2, '10.3120950', '123.9547200', '63.00', '0.0425', NULL, '2026-11-29 14:07:44'),
(109, 1, 2, '10.3123083', '123.9544183', '63.00', '0.0406', NULL, '2026-11-29 14:07:54'),
(110, 1, 2, '10.3125883', '123.9541883', '63.00', '0.0400', NULL, '2026-11-29 14:07:58'),
(111, 1, 2, '10.3128883', '123.9539683', '63.00', '0.0411', NULL, '2026-11-29 14:08:04'),
(112, 1, 2, '10.3131967', '123.9537433', '63.00', '0.0422', NULL, '2026-11-29 14:08:12'),
(113, 1, 2, '10.3131900', '123.9533500', '63.00', '0.0430', NULL, '2026-11-29 14:08:17'),
(114, 1, 2, '10.3130950', '123.9529667', '63.00', '0.0432', NULL, '2026-11-29 14:08:22'),
(115, 1, 2, '10.3130050', '123.9525950', '63.00', '0.0419', NULL, '2026-11-29 14:08:27'),
(116, 1, 2, '10.3129733', '123.9521750', '63.00', '0.0461', NULL, '2026-11-29 14:08:33'),
(117, 1, 2, '10.3128450', '123.9517717', '63.00', '0.0464', NULL, '2026-11-29 14:08:39'),
(118, 1, 2, '10.3114433', '123.9493317', '63.00', '0.3091', NULL, '2026-11-29 14:09:28'),
(119, 1, 2, '10.3112517', '123.9490367', '63.00', '0.0387', NULL, '2026-11-29 14:09:34'),
(120, 1, 2, '10.3110750', '123.9486783', '63.00', '0.0439', NULL, '2026-11-29 14:09:40'),
(121, 1, 2, '10.3108817', '123.9483350', '63.00', '0.0433', NULL, '2026-11-29 14:09:46'),
(122, 1, 2, '10.3106100', '123.9480767', '63.00', '0.0414', NULL, '2026-11-29 14:09:53'),
(123, 1, 2, '10.3102683', '123.9482267', '63.00', '0.0414', NULL, '2026-11-29 14:09:58'),
(124, 1, 2, '10.3098600', '123.9483067', '63.00', '0.0462', NULL, '2026-11-29 14:10:04'),
(125, 1, 2, '10.3094833', '123.9482433', '63.00', '0.0425', NULL, '2026-11-29 14:10:10'),
(126, 1, 2, '10.3090917', '123.9481650', '63.00', '0.0444', NULL, '2026-11-29 14:10:15'),
(127, 1, 2, '10.3086867', '123.9481050', '63.00', '0.0455', NULL, '2026-11-29 14:10:20'),
(128, 1, 2, '10.3082883', '123.9480250', '63.00', '0.0452', NULL, '2026-11-29 14:10:25'),
(129, 1, 2, '10.3079150', '123.9479617', '63.00', '0.0421', NULL, '2026-11-29 14:10:31'),
(130, 1, 2, '10.3075567', '123.9479233', '63.00', '0.0401', NULL, '2026-11-29 14:10:35'),
(131, 1, 2, '10.3071467', '123.9478583', '63.00', '0.0461', NULL, '2026-11-29 14:10:42'),
(132, 1, 2, '10.3067767', '123.9477983', '63.00', '0.0417', NULL, '2026-11-29 14:10:48'),
(133, 1, 2, '10.3063850', '123.9477533', '63.00', '0.0438', NULL, '2026-11-29 14:10:55'),
(134, 1, 2, '10.3060100', '123.9476817', '63.00', '0.0424', NULL, '2026-11-29 14:11:05'),
(135, 1, 2, '10.3056317', '123.9476333', '63.00', '0.0424', NULL, '2026-11-29 14:11:16'),
(136, 1, 2, '10.3052533', '123.9476050', '63.00', '0.0422', NULL, '2026-11-29 14:11:25'),
(137, 1, 2, '10.3048750', '123.9475283', '63.00', '0.0429', NULL, '2026-11-29 14:11:34'),
(138, 1, 2, '10.3045200', '123.9474400', '63.00', '0.0406', NULL, '2026-11-29 14:11:44'),
(139, 1, 2, '10.3041400', '123.9473767', '63.00', '0.0428', NULL, '2026-11-29 14:11:54'),
(140, 1, 2, '10.3039183', '123.9474750', '63.00', '0.0269', NULL, '2026-11-29 14:13:05'),
(141, 1, 2, '10.3036430', '123.9480173', '62.00', NULL, NULL, '2026-11-29 15:12:56'),
(142, 1, 2, '10.3038763', '123.9477691', '62.00', '0.0376', NULL, '2026-11-29 15:14:05'),
(143, 1, 2, '10.3039121', '123.9474051', '62.00', '0.0400', NULL, '2026-11-29 15:14:29'),
(144, 1, 2, '10.3035550', '123.9472689', '70.00', '0.0424', NULL, '2026-11-29 15:15:50'),
(145, 1, 2, '10.3031053', '123.9471844', '70.00', '0.0509', NULL, '2026-11-29 15:15:54'),
(146, 1, 2, '10.3027162', '123.9471198', '51.00', '0.0438', NULL, '2026-11-29 15:15:58'),
(147, 1, 2, '10.3022997', '123.9470576', '51.00', '0.0468', NULL, '2026-11-29 15:16:01'),
(148, 1, 2, '10.3018467', '123.9469840', '51.00', '0.0510', NULL, '2026-11-29 15:16:05'),
(149, 1, 2, '10.3013852', '123.9469186', '51.00', '0.0518', NULL, '2026-11-29 15:16:09'),
(150, 1, 2, '10.3009901', '123.9468379', '60.00', '0.0448', NULL, '2026-11-29 15:16:13'),
(151, 1, 2, '10.3005999', '123.9467827', '60.00', '0.0438', NULL, '2026-11-29 15:16:17'),
(152, 1, 2, '10.3002381', '123.9467477', '60.00', '0.0404', NULL, '2026-11-29 15:16:21'),
(153, 1, 2, '10.2998243', '123.9466775', '60.00', '0.0466', NULL, '2026-11-29 15:16:29'),
(154, 1, 2, '10.2994407', '123.9466141', '60.00', '0.0432', NULL, '2026-11-29 15:16:34'),
(155, 1, 2, '10.2990572', '123.9465336', '60.00', '0.0435', NULL, '2026-11-29 15:16:39'),
(156, 1, 2, '10.2986810', '123.9464688', '60.00', '0.0424', NULL, '2026-11-29 15:16:44'),
(157, 1, 2, '10.2982554', '123.9463917', '60.00', '0.0481', NULL, '2026-11-29 15:16:49'),
(158, 1, 2, '10.2978851', '123.9463044', '60.00', '0.0423', NULL, '2026-11-29 15:16:53'),
(159, 1, 2, '10.2974678', '123.9462494', '60.00', '0.0468', NULL, '2026-11-29 15:16:58'),
(160, 1, 2, '10.2970819', '123.9461824', '64.00', '0.0435', NULL, '2026-11-29 15:17:03'),
(161, 1, 2, '10.2966753', '123.9461159', '64.00', '0.0458', NULL, '2026-11-29 15:17:09'),
(162, 1, 2, '10.2962978', '123.9460537', '64.00', '0.0425', NULL, '2026-11-29 15:17:14'),
(163, 1, 2, '10.2959345', '123.9459922', '64.00', '0.0410', NULL, '2026-11-29 15:17:19'),
(164, 1, 2, '10.2955608', '123.9459162', '64.00', '0.0424', NULL, '2026-11-29 15:17:24'),
(165, 1, 2, '10.2951880', '123.9458490', '64.00', '0.0421', NULL, '2026-11-29 15:17:31'),
(166, 1, 2, '10.2955570', '123.9459507', '64.00', '0.0425', NULL, '2026-11-29 15:19:25'),
(167, 1, 2, '10.2959494', '123.9460237', '51.00', '0.0444', '10.0000', '2026-11-29 15:19:29'),
(168, 1, 2, '10.2963754', '123.9460974', '51.00', '0.0480', NULL, '2026-11-29 15:19:33'),
(169, 1, 2, '10.2967681', '123.9461637', '51.00', '0.0443', NULL, '2026-11-29 15:19:36'),
(170, 1, 2, '10.2971256', '123.9462384', '51.00', '0.0406', NULL, '2026-11-29 15:19:39'),
(171, 1, 2, '10.2975830', '123.9463207', '51.00', '0.0516', NULL, '2026-11-29 15:19:43'),
(172, 1, 2, '10.2979594', '123.9463819', '51.00', '0.0424', NULL, '2026-11-29 15:19:46'),
(173, 1, 2, '10.2983497', '123.9464390', '51.00', '0.0438', NULL, '2026-11-29 15:19:49'),
(174, 1, 2, '10.2987125', '123.9464911', '51.00', '0.0407', NULL, '2026-11-29 15:19:54'),
(175, 1, 2, '10.2990869', '123.9465226', '62.00', '0.0418', NULL, '2026-11-29 15:20:01'),
(176, 1, 2, '10.2994588', '123.9465831', '62.00', '0.0419', NULL, '2026-11-29 15:20:10'),
(177, 1, 2, '10.2998962', '123.9466675', '62.00', '0.0495', NULL, '2026-11-29 15:20:17'),
(178, 1, 2, '10.3003257', '123.9467276', '62.00', '0.0482', NULL, '2026-11-29 15:20:21'),
(179, 1, 2, '10.3007085', '123.9467925', '62.00', '0.0432', NULL, '2026-11-29 15:20:25'),
(180, 1, 2, '10.3011287', '123.9468914', '62.00', '0.0480', NULL, '2026-11-29 15:20:30'),
(181, 1, 2, '10.3014900', '123.9469370', '62.00', '0.0405', NULL, '2026-11-29 15:20:35'),
(182, 1, 2, '10.3018794', '123.9470055', '62.00', '0.0439', NULL, '2026-11-29 15:20:41'),
(183, 1, 2, '10.3022594', '123.9470569', '62.00', '0.0426', NULL, '2026-11-29 15:20:47'),
(184, 1, 2, '10.3026141', '123.9471189', '62.00', '0.0400', NULL, '2026-11-29 15:20:51'),
(185, 1, 2, '10.3029823', '123.9471842', '62.00', '0.0416', NULL, '2026-11-29 15:20:56'),
(186, 1, 2, '10.3033490', '123.9472432', '62.00', '0.0413', NULL, '2026-11-29 15:21:04'),
(187, 1, 2, '10.3037077', '123.9472871', '62.00', '0.0402', NULL, '2026-11-29 15:21:13'),
(188, 1, 2, '10.3038825', '123.9475693', '62.00', '0.0365', NULL, '2026-11-29 15:21:28'),
(189, 1, 2, '10.3038420', '123.9478878', '62.00', '0.0351', NULL, '2026-11-29 15:21:37'),
(190, 1, 2, '10.3028438', '123.9481923', '52.00', '0.1159', '9.4199', '2026-11-29 15:23:56');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'user',
  `status` enum('active','suspended','deactivated') NOT NULL DEFAULT 'active',
  `last_login_at` timestamp NULL DEFAULT NULL,
  `last_login_ip` varchar(45) DEFAULT NULL,
  `suspended_until` timestamp NULL DEFAULT NULL,
  `suspend_reason` text DEFAULT NULL,
  `deactivated_at` timestamp NULL DEFAULT NULL,
  `deactivated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `is_verified` tinyint(1) NOT NULL DEFAULT 0,
  `otp_code` varchar(6) DEFAULT NULL,
  `otp_expires_at` datetime DEFAULT NULL,
  `reset_token` varchar(64) DEFAULT NULL,
  `reset_expires_at` datetime DEFAULT NULL,
  `pending_email` varchar(100) DEFAULT NULL,
  `email_otp` varchar(6) DEFAULT NULL,
  `email_otp_expires` datetime DEFAULT NULL,
  `active_session_token` varchar(128) DEFAULT NULL,
  `session_last_activity` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password`, `role`, `status`, `last_login_at`, `last_login_ip`, `suspended_until`, `suspend_reason`, `deactivated_at`, `deactivated_by`, `created_at`, `is_verified`, `otp_code`, `otp_expires_at`, `reset_token`, `reset_expires_at`, `pending_email`, `email_otp`, `email_otp_expires`, `active_session_token`, `session_last_activity`) VALUES
(1, 'ABNO', 'gniez0129@gmail.com', '$2y$12$nGQ3..xs299KpCG3wuUvWONSlnEUJuJ7DIHdRW2AUo2zAbDMuaHeO', 'user', 'active', '2026-12-01 09:43:55', '210.23.160.6', NULL, NULL, NULL, NULL, '2026-11-13 07:40:37', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '437dd26e965dc245e422b4bf04a52dcdab11de1e5fb2db5d7567accb7bb93fa0', '2026-12-01 17:50:43'),
(2, 'Admin', 'admin@ifuelmo.com', '$2y$12$aUxuwhqRdm9uXGR.7PLlPuGxRCD0hstur2NcwdtsEQTEoHQ7h1E42', 'admin', 'active', '2026-12-01 10:00:30', '210.23.160.6', NULL, NULL, NULL, NULL, '2026-11-13 07:45:15', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '8bbe08366467bd57537843d598114553fc2ccb34a981b21c1dde1547414eb5c7', '2026-12-01 18:08:25'),
(3, 'jojie2', 'jojie2@g', '$2y$12$MK3p/V0aPKm0WHV7PKPGe.pPnw/MWXJELmO3MUn9DpP6FwLnG9XES', 'user', 'active', '2026-11-25 19:05:59', '143.44.165.53', NULL, NULL, NULL, NULL, '2026-11-13 13:55:40', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(5, 'Jojie Bagatua', 'jojiebagatua@gmail.com', '$2y$12$dZCQHNT7YzA4UVCQgqbjGeXvwOqICr8Ko7Tkz5VEoB.0o0H95mnnu', 'user', 'active', '2026-12-01 09:17:53', '210.23.160.6', NULL, NULL, NULL, NULL, '2026-11-13 19:22:30', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'eb6acc77b1ee36e1497746b9faef27bd3c42c719a5afcd45deab9e8f97810f8b', '2026-12-01 18:08:30'),
(11, 'Axel', 'axelabasa@gmail.com', '$2y$12$gvC9j0v6UxY755iU3biNtee1qhGpL4zhT4vkV0uYwE5L1JYs6s6mK', 'user', 'active', '2026-12-01 01:38:14', '210.23.160.6', NULL, NULL, NULL, NULL, '2026-11-17 17:21:17', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(12, 'Juan', 'juan@gma.com', '$2y$12$u9.sPS4/MhwT2hifgz8rAOIeLR8bJ31vCCMMpSlmzqO4eL9F/dDay', 'user', 'active', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-19 11:24:38', 0, '359866', '2026-11-19 19:39:43', NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(13, 'Sun Wukong', 'sun.wukongmk011@gmail.com', '$2y$12$vND.SA0Gmf3d2ubL8M/QWelsd2g0sYOZd2VLn52XfeD45N5txrFX6', 'user', 'active', '2026-11-29 14:02:00', '210.23.160.6', NULL, NULL, NULL, NULL, '2026-11-22 14:40:35', 1, NULL, NULL, NULL, NULL, 'davion.dkek@gmail.com', '051371', '2026-11-25 14:40:50', NULL, NULL),
(14, 'general luna', 'kvz73300@zefvo.com', '$2y$12$rNL4xWmnmybge5o/8v0U/ug/KHbWFx3rKFRQZ3UsQhp2su69LhJFq', 'user', 'active', '2026-11-25 06:35:02', '143.44.165.53', NULL, NULL, NULL, NULL, '2026-11-25 06:09:59', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(16, 'jose rizal', 'fls32581@zefvo.com', '$2y$12$EQ6ot7zwG78iOTPitqdWRuSRa0o7RWMGPF095Mo5IbMwvSBdpz4K6', 'user', 'active', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-25 06:44:27', 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(17, 'jose rizal2', 'rizal@g.com', '$2y$12$X1j1mHxXASxgmTnW0oMTTuqa222wtuveZLmto.D1ogb3E61nZs2LC', 'user', 'active', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-25 06:45:04', 0, '967601', '2026-11-26 22:01:28', NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(18, 'test1', 'wgwgksqqklnjnnhfyf@vtmpj.com', '$2y$12$yqWoHySFyjh.MTTSrGNmcuPH18eaiLcQvUJAv0zpnho2kEQOGBqkG', 'user', 'active', '2026-11-26 13:46:46', '143.44.165.53', NULL, NULL, NULL, NULL, '2026-11-25 08:02:39', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(19, 'juan dela cruz', 'avfqsvgqaakwvavcok@vtmpj.com', '$2y$12$tI4.w5qJkZzJyvzYdtLUruXvzEVXl6NgB0oo7q01RTS0D4hp23ey2', 'user', 'active', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-25 08:27:59', 0, '072295', '2026-11-25 16:42:58', NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(20, 'test2', 'qmhnadeifwqrqkezxp@onldm.net', '$2y$12$K9gvuJz7rnXu9egwwrATY.APhhoaiyAbr0QMcjeElj8iWKnbJznXW', 'user', 'active', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-26 14:28:54', 0, '954947', '2026-11-26 22:43:54', NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(21, 'test3', 'rgm69964@zefvo.com', '$2y$12$daELpu.fBwxeXbvb5OS3ouSBAgKhRu6cFYVi3UROgrGOPcKy6KbjG', 'user', 'active', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-26 14:36:38', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(22, 'test4', 'esl74963@zefvo.com', '$2y$12$mNWjSvRLZH.fg.Ft0RC3NOFhm5p8npHGnmpgngyDD8nozNYe62qN.', 'user', 'active', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-26 14:40:17', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(23, 'test5', 'bch91330@zefvo.com', '$2y$12$3Ww1mhUg9P0IuMaGez4WTOsNEGYqNNTHC9ik4NtbOMqrevGTs0SU6', 'user', 'active', '2026-11-27 18:37:37', '143.44.165.53', NULL, NULL, NULL, NULL, '2026-11-27 18:34:15', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(24, 'test6', 'wzg90908@zefvo.com', '$2y$12$qXmroYrUZ/hz3/XpaKCWleNS2ZYlb66Kx3R32.RmyVq/MHnylAGam', 'user', 'active', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-27 18:39:46', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(25, 'CJ', 'CJ@gmail.com', '$2y$12$cclMuJXQ3NjbMrwXXKlhOOOWC/9/TxjtzfbgRk20kEUNFQ6fZwpBS', 'user', 'active', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-27 23:20:19', 0, '948553', '2026-11-28 07:35:53', NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(26, 'CJ', 'lebron.smith871@gmail.com', '$2y$12$y9XhwMD99ima.wu3AELBi.oK6UGLK2hPLlY1lIokeEqN3EPiLRhli', 'user', 'active', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-27 23:21:21', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(27, 'Ivan Jay Obaob', 'ivanjayobaob2@gmail.com', '$2y$12$a5jAHesRofUOrA9dFOH9yOngQkQqet28F801s8ftw3VJ0q3Cd/NIq', 'user', 'active', '2026-11-28 20:13:40', '210.23.160.6', NULL, NULL, NULL, NULL, '2026-11-28 02:09:36', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(28, 'test07', 'wwa39729@zefvo.com', '$2y$12$UVud5y39qxoSduQZH6c/peRzt8ok0XSmBuTPfe280Y2Q3Qpaa6rXW', 'user', 'active', NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-28 06:47:46', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(29, 'Ggg', 'boysproject0129@gmail.com', '$2y$12$VUSiDcWBEd7k9.W3q7knU.6bcCKfUJNCaFt18OVTfDThu/JnXEWFG', 'user', 'active', '2026-12-01 09:43:15', '210.23.160.6', NULL, NULL, NULL, NULL, '2026-12-01 09:34:56', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '9a605b42d22b68b73db6126db8afd0e323b92608560e4d7d44af3e0ab06f5b6c', '2026-12-01 17:48:46');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_time` (`user_id`,`created_at`);

--
-- Indexes for table `admin_audit_log`
--
ALTER TABLE `admin_audit_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_admin_time` (`admin_id`,`created_at`);

--
-- Indexes for table `devices`
--
ALTER TABLE `devices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `device_id` (`device_id`),
  ADD KEY `idx_owner_status` (`owner_id`,`status`),
  ADD KEY `idx_last_seen` (`last_seen_at`);

--
-- Indexes for table `fuel_forecasts`
--
ALTER TABLE `fuel_forecasts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `fuel_group` (`fuel_group`);

--
-- Indexes for table `fuel_prices`
--
ALTER TABLE `fuel_prices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_station_fuel` (`station_id`,`fuel_type_id`);

--
-- Indexes for table `fuel_price_history`
--
ALTER TABLE `fuel_price_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_station_time` (`station_id`,`changed_at`);

--
-- Indexes for table `fuel_price_requests`
--
ALTER TABLE `fuel_price_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_status_created` (`status`,`created_at`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_station` (`station_id`);

--
-- Indexes for table `fuel_price_trends`
--
ALTER TABLE `fuel_price_trends`
  ADD PRIMARY KEY (`station_id`,`fuel_type_id`);

--
-- Indexes for table `fuel_reading_history`
--
ALTER TABLE `fuel_reading_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_device` (`user_id`,`device_id`),
  ADD KEY `idx_trip` (`trip_id`);

--
-- Indexes for table `fuel_types`
--
ALTER TABLE `fuel_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `key_name` (`key_name`);

--
-- Indexes for table `motorcycles`
--
ALTER TABLE `motorcycles`
  ADD PRIMARY KEY (`motorcycleID`),
  ADD UNIQUE KEY `plateNumber` (`plateNumber`),
  ADD KEY `userID` (`userID`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `anomaly_key` (`anomaly_key`),
  ADD KEY `idx_user_read` (`user_id`,`is_read`),
  ADD KEY `idx_created` (`created_at`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`key_name`);

--
-- Indexes for table `system_evaluations`
--
ALTER TABLE `system_evaluations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_eval_user` (`user_id`);

--
-- Indexes for table `trip_segments`
--
ALTER TABLE `trip_segments`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin_audit_log`
--
ALTER TABLE `admin_audit_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=43;

--
-- AUTO_INCREMENT for table `fuel_forecasts`
--
ALTER TABLE `fuel_forecasts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `fuel_prices`
--
ALTER TABLE `fuel_prices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=150;

--
-- AUTO_INCREMENT for table `fuel_price_history`
--
ALTER TABLE `fuel_price_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=157;

--
-- AUTO_INCREMENT for table `fuel_price_requests`
--
ALTER TABLE `fuel_price_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `motorcycles`
--
ALTER TABLE `motorcycles`
  MODIFY `motorcycleID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=29;

--
-- AUTO_INCREMENT for table `system_evaluations`
--
ALTER TABLE `system_evaluations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `trip_segments`
--
ALTER TABLE `trip_segments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=191;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

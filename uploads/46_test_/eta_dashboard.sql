-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Oct 07, 2025 at 10:20 AM
-- Server version: 10.4.28-MariaDB
-- PHP Version: 8.2.4

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `eta_dashboard`
--

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `visible_until` datetime DEFAULT NULL,
  `priority` enum('info','warning','critical') DEFAULT 'info'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `announcements`
--

INSERT INTO `announcements` (`id`, `title`, `message`, `created_by`, `created_at`, `visible_until`, `priority`) VALUES
(7, 'test kryt', 'kryt', 1, '2025-09-15 13:14:41', '2025-09-15 13:17:00', 'critical'),
(8, 'test', 'test', 1, '2025-09-15 13:44:44', '2025-09-16 07:20:00', 'info'),
(9, 'test', 'test', 1, '2025-09-15 13:45:19', '2025-09-16 07:20:00', 'info'),
(10, 'test', 'test', 1, '2025-09-16 13:25:09', '2025-09-16 13:26:00', 'warning'),
(11, 'test', 'test', 1, '2025-09-16 13:39:36', '2025-09-16 13:50:00', 'critical'),
(12, 'test', 'test', 1, '2025-10-03 09:29:04', '2025-10-03 09:30:00', 'warning'),
(13, 'test', 'test', 1, '2025-10-03 11:24:44', '2025-10-03 11:26:00', 'warning'),
(14, 'test', 'test', 1, '2025-10-03 11:30:29', '2025-10-03 11:32:00', 'warning'),
(15, 'test', 'test', 1, '2025-10-03 11:30:51', '2025-10-03 11:33:00', 'info'),
(16, 'test', 'test', 1, '2025-10-07 07:13:08', '2025-10-07 07:15:00', 'info');

-- --------------------------------------------------------

--
-- Table structure for table `change_logs`
--

CREATE TABLE `change_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `table_name` varchar(64) DEFAULT NULL,
  `record_id` int(11) DEFAULT NULL,
  `action` varchar(32) DEFAULT NULL,
  `change_time` datetime DEFAULT current_timestamp(),
  `details` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `change_logs`
--

INSERT INTO `change_logs` (`id`, `user_id`, `table_name`, `record_id`, `action`, `change_time`, `details`) VALUES
(4, 0, 'users', 0, 'insert', '2025-09-15 12:24:15', '{\"username\":\"test1\",\"email\":\"test1@example.com\"}'),
(5, 1, 'users', 0, 'delete', '2025-09-15 12:24:20', NULL),
(6, 0, 'users', 0, 'insert', '2025-09-15 12:25:10', '{\"username\":\"test1\",\"email\":\"test@example.com\"}'),
(7, 16, 'users', 16, 'update', '2025-09-26 09:12:40', '{\"username\":\"test\",\"email\":\"testere@gmail.com\"}'),
(8, 0, 'users', 18, 'insert', '2025-10-01 12:25:02', '{\"username\":\"j.stelmach\",\"email\":\"\"}'),
(9, 0, 'users', 19, 'insert', '2025-10-01 12:25:20', '{\"username\":\"g.kania\",\"email\":\"\"}'),
(10, 0, 'users', 20, 'insert', '2025-10-01 12:25:34', '{\"username\":\"k.horzela\",\"email\":\"\"}'),
(11, 0, 'users', 21, 'insert', '2025-10-01 12:25:48', '{\"username\":\"w.stala\",\"email\":\"\"}'),
(12, 0, 'users', 22, 'insert', '2025-10-01 12:25:58', '{\"username\":\"w.wlodek\",\"email\":\"\"}'),
(13, 0, 'users', 23, 'insert', '2025-10-01 12:26:08', '{\"username\":\"j.hajda\",\"email\":\"\"}'),
(14, 0, 'users', 24, 'insert', '2025-10-01 12:26:19', '{\"username\":\"m.owieczko\",\"email\":\"\"}'),
(15, 0, 'users', 25, 'insert', '2025-10-01 12:26:30', '{\"username\":\"l.mazur\",\"email\":\"\"}');

-- --------------------------------------------------------

--
-- Table structure for table `clients`
--

CREATE TABLE `clients` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `company_name` varchar(255) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_update` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `clients`
--

INSERT INTO `clients` (`id`, `name`, `company_name`, `address`, `city`, `phone`, `email`, `active`, `created_at`, `last_update`) VALUES
(7, 'Nie podano', 'PKP PLK S.A. Zakład Linii Kolejowych w Tarnowskich Górach', 'ul. Nakielska 3', '42-600 Tarnowskie Góry', '', '', 1, '2025-09-08 07:43:42', '2025-09-16 10:51:23'),
(8, 'Nie podano', 'Frauscher Polska Sp. z.o.o.', 'ul. Przemysłowa 10', '40-020 Katowice', '', '', 1, '2025-09-08 07:46:26', '2025-09-16 10:51:30'),
(9, 'Józef Brych', 'Teletechnika', 'ul. Palestyńska 8 lok. 49', '03-321 Warszawa', '506365688', '', 1, '2025-09-08 11:43:35', '2025-09-16 10:54:09'),
(10, 'Dariusz Broda', 'Zakład Automatyki i Telekomunikacji „KOLSTER” Sp. z o.o.', 'ul. Srokowiecka 20\r\n', '41-100 Siemianowice Śląskie', '692429983', '', 1, '2025-09-16 09:32:10', '2025-09-16 10:15:30'),
(11, 'Sebastian Paziewski', 'JAREX Sp. z o.o.', 'ul. Białołęcka 374', '03-253 Warszawa', '603502046', '', 1, '2025-09-16 10:16:57', '2025-09-16 10:17:19'),
(12, 'Henryk Tokarz', 'ETA Gliwice Sp. z o.o.', 'ul. Gliwicka 19', '44-178 Przyszowice k/Gliwic', '693978484', '', 1, '2025-09-16 10:27:09', '2025-09-16 10:27:36'),
(13, 'Dawid Szczęsny', 'Kolejowe Zakłady Automatyki S.A.', 'ul. Asnyka 32', '40-696 Katowice', '791020522', '', 1, '2025-09-16 10:36:27', '2025-09-16 10:36:45'),
(14, 'Tomasz Dyrdek', 'Kolejowe Zakłady Automatyki S.A.', 'ul. Asnyka 32', '40-696 Katowice', '797688185', '', 1, '2025-09-16 10:37:12', '2025-09-16 10:37:30');

-- --------------------------------------------------------

--
-- Table structure for table `components`
--

CREATE TABLE `components` (
  `id` int(11) NOT NULL,
  `client_id` int(11) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `serial_number` varchar(100) DEFAULT NULL,
  `manufacturer_code` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `stock` int(11) DEFAULT 0,
  `to_order` int(11) DEFAULT 0,
  `suggested_stock` int(11) DEFAULT 0,
  `active` tinyint(1) DEFAULT 1,
  `last_update` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `parent_component_id` int(11) DEFAULT NULL,
  `parent_product_id` int(11) DEFAULT NULL,
  `project_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `components`
--

INSERT INTO `components` (`id`, `client_id`, `name`, `category`, `serial_number`, `manufacturer_code`, `description`, `stock`, `to_order`, `suggested_stock`, `active`, `last_update`, `parent_component_id`, `parent_product_id`, `project_id`) VALUES
(25, NULL, 'PMU', 'PMU', '8573246', '5896372', NULL, 10, 0, 50, 1, '2025-09-15 08:59:04', NULL, NULL, NULL),
(26, NULL, '100k', 'R_0805', '543287', '54877', NULL, 25, 0, 150, 1, '2025-09-15 08:59:19', NULL, NULL, NULL),
(27, NULL, '120k', 'R_0805', '2348756', '547856', NULL, 18, 0, 150, 1, '2025-09-15 08:59:45', NULL, NULL, NULL),
(28, NULL, '10k', 'R_0805', '2534786', '507543', NULL, 20, 0, 100, 1, '2025-09-15 09:00:08', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `eta_products`
--

CREATE TABLE `eta_products` (
  `id` int(11) NOT NULL,
  `client_id` int(11) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `line_number` varchar(50) DEFAULT NULL,
  `kilometer` decimal(6,2) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `serial_number` varchar(100) DEFAULT NULL,
  `order_number` varchar(255) DEFAULT NULL,
  `order_item_number` varchar(255) DEFAULT NULL,
  `production_date` date DEFAULT NULL,
  `delivery_sent_date` date DEFAULT NULL,
  `receipt_date` date DEFAULT NULL,
  `warranty_date` date DEFAULT NULL,
  `status` varchar(50) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `coordinate_x` decimal(10,7) DEFAULT NULL,
  `coordinate_y` decimal(10,7) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `pdf_path` text DEFAULT NULL,
  `soft_path` text DEFAULT NULL,
  `handover_protocol` text DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  `stock` int(11) DEFAULT 0,
  `to_order` int(11) DEFAULT 0,
  `last_update` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `invoice_number` varchar(255) DEFAULT NULL,
  `project_id` int(11) DEFAULT NULL,
  `parent_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `eta_products`
--

INSERT INTO `eta_products` (`id`, `client_id`, `name`, `line_number`, `kilometer`, `category`, `serial_number`, `order_number`, `order_item_number`, `production_date`, `delivery_sent_date`, `receipt_date`, `warranty_date`, `status`, `address`, `city`, `coordinate_x`, `coordinate_y`, `description`, `pdf_path`, `soft_path`, `handover_protocol`, `active`, `stock`, `to_order`, `last_update`, `invoice_number`, `project_id`, `parent_id`) VALUES
(26, 7, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 2 kasety BGT', NULL, NULL, 'EGSL-1', '001/2019', ' 44/209/0024/19/Z/0', '', '0000-00-00', '0000-00-00', '0000-00-00', '0000-00-00', NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '../uploads/Skan Deklaracja Zgodności nr EGSL-1_001_2019.pdf', '', '', 1, 0, 0, '2025-09-16 10:13:49', '', NULL, NULL),
(28, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 3 kasety BGT', NULL, NULL, 'EGSL-1', '001/2022', '51/22', '', '0000-00-00', '0000-00-00', '0000-00-00', '0000-00-00', NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '../uploads/51_22.pdf|../uploads/Protokół odbiorczy EGSL-1 0012022.pdf|../uploads/Deklaracja zgodności EGSL-1 0012022a.pdf|../uploads/EGSL_001_2022.pdf|../uploads/D-2022082301v00 Deklaracja zgodności 0012022.docx|../uploads/Deklaracja zgodności EGSL-1 0012022.pdf', '', '', 1, 0, 0, '2025-09-09 11:15:12', '', NULL, NULL),
(29, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 1 kaseta BGT', NULL, NULL, 'EGSL-1', '001/2021', '79/21', '', '0000-00-00', '0000-00-00', '0000-00-00', '0000-00-00', NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '../uploads/EGSL_001_2021-001.001.001.pdf|../uploads/EGSL_001_2021-001.001.001.002.pdf|../uploads/EGSL_001_2021-001.001.001.003.pdf|../uploads/EGSL_001_2021-M-001.001.pdf|../uploads/EGSL_001_2021-J-001.001.pdf|../uploads/EGSL_001_2021-J-001.002.pdf|../uploads/EGSL_001_2021-J-001.003.pdf|../uploads/EGSL_001_2021-J-001.004.pdf|../uploads/D-2021071200v00 Deklaracja zgodności 0012021.docx.docx|../uploads/Deklaracja zgodności EGSL-1 0012021.pdf|../uploads/Protokół odbiorczy EGSL-1 0012021.pdf', '', '', 1, 0, 0, '2025-09-09 11:19:38', '', NULL, NULL),
(30, 9, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 1 kaseta, wykonanie specjalne', NULL, NULL, 'EGSL-1S', '001/2023', '65a/23', '', '0000-00-00', '0000-00-00', '0000-00-00', '0000-00-00', NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '../uploads/EGSL_001_2023-001.002.001.002.pdf|../uploads/EGSL_001_2023-001.002.001.003.pdf|../uploads/EGSL_001_2023-001.002.001.pdf|../uploads/EGSL_001_2023-M-001.001.pdf|../uploads/Jm_Jm1-1.1.pdf|../uploads/Jm_Jm1-2.2.pdf|../uploads/Jm_Jm1-3.3.pdf|../uploads/Jm_Jm1-4.5.pdf|../uploads/Jm_Jm1-5.B1.pdf|../uploads/Jm_Jm1-6.J2.pdf|../uploads/Jm_Jm1-7.J3.pdf|../uploads/Jm_Jm1-8.J11.pdf|../uploads/Jm_Jm1-9.J12.pdf|../uploads/Jm_Jm1-10.L1.pdf|../uploads/Jm_Jm1-11.L11.pdf|../uploads/Jm_Jm1-12.P1.pdf|../uploads/Jm_Jm1-13.P11.pdf|../uploads/Jm_Jm1-14.X2.pdf|../uploads/Jm_Jm1-15.X3.pdf|../uploads/Jm_Jm1-16.X4.pdf', '', '', 1, 0, 0, '2025-09-16 10:53:32', '', NULL, NULL),
(32, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 2 kasety BGT', NULL, NULL, 'EGSL-1', '002/2019', '194/19', '', '0000-00-00', '0000-00-00', '0000-00-00', '0000-00-00', NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '../uploads/D-2019112901v00 Deklaracja zgodności EGSL-1_002_2019.docx|../uploads/Skan Deklaracja zgodności EGSL-1_002_2019.pdf|../uploads/Skan Protokół odbiorczy EGSL-1_002_2019.pdf|../uploads/Skan Zamówienie 194_19.pdf', '', '', 1, 0, 0, '2025-09-09 11:31:42', '', NULL, NULL),
(33, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 3 kasety BGT', NULL, NULL, 'EGSL-1', '002/2020', '87/20', '', '0000-00-00', '0000-00-00', '0000-00-00', '0000-00-00', NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '../uploads/Deklaracja nr EGSL_1_002_2020.pdf|../uploads/Protokół odbiorczy EGSL_1_002_2020.pdf|../uploads/Zamówienie 87_20.pdf|../uploads/List przewozowy EGSL_1_002_2020.pdf', '', '', 1, 0, 0, '2025-09-09 11:33:13', '', NULL, NULL),
(34, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 3 kasety BGT', NULL, NULL, 'EGSL-1', '002/2021', '79/21', '', '0000-00-00', '0000-00-00', '0000-00-00', '0000-00-00', NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '../uploads/EGSL_002_2021-001.002.001.002.pdf|../uploads/EGSL_002_2021-001.002.001.003.pdf|../uploads/EGSL_002_2021-001.002.001.004.pdf|../uploads/EGSL_002_2021-M-002.001.pdf|../uploads/EGSL_002_2021-J-002.001.pdf|../uploads/EGSL_002_2021-J-002.002.pdf|../uploads/EGSL_002_2021-J-002.003.pdf|../uploads/EGSL_002_2021-J-002.004.pdf|../uploads/EGSL_002_2021-J-002.005.pdf|../uploads/EGSL_002_2021-J-002.006.pdf|../uploads/EGSL_002_2021-J-002.007.pdf|../uploads/EGSL_002_2021-J-002.008.pdf|../uploads/EGSL_002_2021-J-002.009.pdf|../uploads/EGSL_002_2021-J-002.010.pdf|../uploads/EGSL_002_2021-J-002.011.pdf|../uploads/EGSL_002_2021-J-002.012.pdf|../uploads/EGSL_002_2021-001.002.001.pdf|../uploads/D-2021071201v00 Deklaracja zgodności 0022021.docx|../uploads/Deklaracja zgodności EGSL-1 0022021.pdf|../uploads/Protokół odbiorczy EGSL-1 0022021.pdf', '', '', 1, 0, 0, '2025-09-09 11:35:56', '', NULL, NULL),
(35, 9, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 1 kaseta, wykonanie specjalne', NULL, NULL, 'EGSL-1S', '002/2023', 'TPB-2023-0277', '', '0000-00-00', '0000-00-00', '0000-00-00', '0000-00-00', NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '../uploads/Deklaracja zgodności EGSL-1S 0022023.pdf|../uploads/EGSL_002_2023-001.002.002.002.pdf|../uploads/EGSL_002_2023-001.002.002.003.pdf|../uploads/EGSL_002_2023-001.002.002.pdf|../uploads/EGSL_002_2023-M-002.002.pdf|../uploads/Protokół odbiorczy EGSL-1S 0022023.pdf|../uploads/Jm_Jm1-1.1.pdf|../uploads/Jm_Jm1-2.2.pdf|../uploads/Jm_Jm1-3.3.pdf|../uploads/Jm_Jm1-4.5.pdf|../uploads/Jm_Jm1-5.B1.pdf|../uploads/Jm_Jm1-6.J2.pdf|../uploads/Jm_Jm1-7.J3.pdf|../uploads/Jm_Jm1-8.J11.pdf|../uploads/Jm_Jm1-9.J12.pdf|../uploads/Jm_Jm1-10.L1.pdf|../uploads/Jm_Jm1-11.L11.pdf|../uploads/Jm_Jm1-12.P1.pdf|../uploads/Jm_Jm1-13.P11.pdf', '', '', 1, 0, 0, '2025-09-09 11:42:04', '', NULL, NULL),
(36, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 2 kasety BGT', NULL, NULL, 'EGSL-1', '003/2019', '213/19', '', '0000-00-00', '0000-00-00', '0000-00-00', '0000-00-00', NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '../uploads/Skan Zamówienie 213_19.pdf|../uploads/Skan Protokół odbiorczy EGSL-1 nr 003_2019.pdf|../uploads/D-2019112901v00 Deklaracja zgodności EGSL-1_003_2019.docx|../uploads/Skan Deklaracja Zgodności Nr EGSL-1_003_2019.pdf', '', '', 1, 0, 0, '2025-09-09 11:43:55', '', NULL, NULL),
(37, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 4 kasety BGT', NULL, NULL, 'EGSL-1', '001/2025', '85/25', '', '0000-00-00', '0000-00-00', '0000-00-00', '0000-00-00', NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '../uploads/LO.pdf|../uploads/Y.pdf|../uploads/85_RB_ETA_szafa_TOR_BielskoBiałaWschód.pdf|../uploads/Konfiguracja_kaset_85.xls|../uploads/Bateria 12V - 120Ah.pdf|../uploads/Lico szafy LO_szkic.pdf|../uploads/Zasilacz DUPS.pdf|../uploads/Zasilacz RSP-200-7,5.pdf|../uploads/Unknown.pdf|../uploads/Unknown-1.pdf|../uploads/Unknown-2.pdf|../uploads/Deklaracja zgodności EGSL-1 001_2025.pdf|../uploads/LO01.pdf|../uploads/LO02.pdf|../uploads/LO03.pdf|../uploads/LO04.pdf|../uploads/LO05.pdf|../uploads/LO06.pdf|../uploads/LO07.pdf|../uploads/LO08.pdf', '', '', 1, 0, 0, '2025-09-10 10:10:00', '', NULL, NULL),
(60, 10, 'Moduł do zerowania liczników osi EDFR-10 - 4 obwody licznikowe', '0', 0.00, 'EDFR-10', '003/2025', '108/25', '', '0000-00-00', '0000-00-00', '0000-00-00', '0000-00-00', NULL, NULL, NULL, 50.2887570, 19.0475490, NULL, '../uploads/108_MA_ETA_moduł_Kolster_DąbrowaGórniczaWschodnia.pdf|../uploads/Konfiguracja kaset_108.jpg', '', '', 1, 0, 0, '2025-09-16 11:05:32', '', NULL, NULL),
(61, 11, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 1 kaseta BOT', '0', 0.00, 'EGSL-1', '', '149/25', '', '0000-00-00', '0000-00-00', '0000-00-00', '2030-08-12', NULL, NULL, NULL, 52.3393160, 21.0336010, NULL, '../uploads/Dokumentacja.pdf|../uploads/149_RB_ETA_szafa_moduł_JAREX_Koluszki.pdf', '', '', 1, 0, 0, '2025-09-16 10:48:31', '', NULL, NULL),
(62, 11, 'Moduł do zerowania liczników osi EDFR-10 - 1 obwód licznikowy Jtssp108', '0', 0.00, 'EDFR-10', '', '149/25', '', '0000-00-00', '0000-00-00', '0000-00-00', '2030-08-12', NULL, NULL, NULL, 52.3393160, 21.0336010, NULL, '../uploads/149_RB_ETA_szafa_moduł_JAREX_Koluszki.pdf|../uploads/Dokumentacja.pdf', '', '', 1, 0, 0, '2025-09-16 10:32:07', '', NULL, 61),
(63, 12, 'Moduł do zerowania liczników osi EDFR-10 - 7 obwodów licznikowych', '0', 0.00, 'EDFR-10', '', '159/25', '', '0000-00-00', '0000-00-00', '2025-10-20', '0000-00-00', NULL, NULL, NULL, 50.2518060, 18.7386020, NULL, '', '', '', 1, 0, 0, '2025-09-16 10:29:02', '', NULL, NULL),
(64, 12, 'Moduł do zerowania liczników osi EDFR-10 - 4 obwody licznikowe', '0', 0.00, 'EDFR-10', '', '162/25', '', '0000-00-00', '0000-00-00', '2025-10-17', '0000-00-00', NULL, NULL, NULL, 50.2517950, 18.7385950, NULL, '../uploads/162_AS_ETA_moduł_ETA_Nysa.pdf', '', '', 1, 0, 0, '2025-09-16 10:35:35', '', NULL, NULL),
(66, 13, 'Moduł do zerowania liczników osi EDFR-10 - 9 obwodów licznikowych', '0', 0.00, 'EDFR-10', '', '156/25', '', '0000-00-00', '0000-00-00', '0000-00-00', '2030-09-05', NULL, NULL, NULL, 50.2111620, 18.9615980, NULL, '../uploads/Odcinki torowe.txt|../uploads/156_MA_ETA_moduł_KZAKatowice_Racibórz.pdf', '', '', 1, 0, 0, '2025-09-16 10:43:16', '', NULL, NULL),
(83, 10, 'TEST', '0', 0.00, 'TEST', 'TEST', 'TEST', 'TEST', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '', '', '', 1, 0, 0, '2025-10-07 08:06:49', '', NULL, NULL),
(84, 10, 'TEST', '0', 0.00, 'TEST', 'TEST', 'TEST', 'TEST', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '', '', '', 1, 0, 0, '2025-10-07 08:07:47', '', NULL, NULL),
(85, 10, 'test', '0', 0.00, 'test', 'test', 'test', 'test', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0.0000000, 0.0000000, NULL, '', '', '', 1, 0, 0, '2025-10-07 08:08:56', '', NULL, NULL);

--
-- Triggers `eta_products`
--
DELIMITER $$
CREATE TRIGGER `trg_after_insert_eta_products` AFTER INSERT ON `eta_products` FOR EACH ROW BEGIN
    INSERT INTO map_markers (
        marker_type,
        linked_product_id,
        client_id,
        name,
        description,
        coordinate_x,
        coordinate_y,
        created_at,
        last_update,
        image
    ) VALUES (
        NEW.category,
        NEW.id,
        NEW.client_id,
        NEW.name,
        NEW.description,
        NEW.coordinate_x,
        NEW.coordinate_y,
        CURRENT_TIMESTAMP,
        CURRENT_TIMESTAMP,
        NULL
    );
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `logs`
--

CREATE TABLE `logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(255) DEFAULT NULL,
  `entity_type` varchar(50) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `timestamp` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `map_markers`
--

CREATE TABLE `map_markers` (
  `id` int(11) NOT NULL,
  `marker_type` enum('product','warehouse','headquarters','other') NOT NULL,
  `linked_product_id` int(11) DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `coordinate_x` decimal(10,7) NOT NULL,
  `coordinate_y` decimal(10,7) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_update` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `image` varchar(255) DEFAULT NULL,
  `linked_project_id` int(11) DEFAULT NULL,
  `linked_order_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `map_markers`
--

INSERT INTO `map_markers` (`id`, `marker_type`, `linked_product_id`, `client_id`, `name`, `description`, `coordinate_x`, `coordinate_y`, `created_at`, `last_update`, `image`, `linked_project_id`, `linked_order_id`) VALUES
(15, '', 26, 7, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych2 kasety BGT', NULL, 0.0000000, 0.0000000, '2025-09-09 10:31:39', '2025-09-09 10:31:39', NULL, NULL, NULL),
(17, '', 28, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 3 kasety BGT', NULL, 0.0000000, 0.0000000, '2025-09-09 11:15:12', '2025-09-09 11:15:12', NULL, NULL, NULL),
(18, '', 29, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 1 kaseta BGT', NULL, 0.0000000, 0.0000000, '2025-09-09 11:19:38', '2025-09-09 11:19:38', NULL, NULL, NULL),
(19, '', 30, 9, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 1 kaseta, wykonanie specjalne', NULL, 0.0000000, 0.0000000, '2025-09-09 11:23:29', '2025-09-09 11:23:29', NULL, NULL, NULL),
(21, '', 32, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 2 kasety BGT', NULL, 0.0000000, 0.0000000, '2025-09-09 11:31:42', '2025-09-09 11:31:42', NULL, NULL, NULL),
(22, '', 33, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 3 kasety BGT', NULL, 0.0000000, 0.0000000, '2025-09-09 11:33:13', '2025-09-09 11:33:13', NULL, NULL, NULL),
(23, '', 34, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 3 kasety BGT', NULL, 0.0000000, 0.0000000, '2025-09-09 11:35:56', '2025-09-09 11:35:56', NULL, NULL, NULL),
(24, '', 35, 9, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 1 kaseta, wykonanie specjalne', NULL, 0.0000000, 0.0000000, '2025-09-09 11:40:22', '2025-09-09 11:40:22', NULL, NULL, NULL),
(25, '', 36, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 2 kasety BGT', NULL, 0.0000000, 0.0000000, '2025-09-09 11:43:55', '2025-09-09 11:43:55', NULL, NULL, NULL),
(26, '', 37, 8, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 4 kasety BGT', NULL, 0.0000000, 0.0000000, '2025-09-10 10:10:00', '2025-09-10 10:10:00', NULL, NULL, NULL),
(47, '', 60, 10, 'Moduł do zerowania liczników osi EDFR-10 - 4 obwody licznikowe', NULL, 50.2887570, 19.0475490, '2025-09-16 10:11:39', '2025-09-16 10:11:39', NULL, NULL, NULL),
(48, '', 61, 11, 'Szafa Licznika Osi Frauscher w wykonaniu dla urządzeń przekaźnikowych - 1 kaseta BOT', NULL, 52.3393160, 21.0336010, '2025-09-16 10:20:39', '2025-09-16 10:20:39', NULL, NULL, NULL),
(49, '', 62, 11, 'Moduł do zerowania liczników osi EDFR-10 - 1 obwód licznikowy Jtssp108', NULL, 52.3393090, 21.0336050, '2025-09-16 10:24:46', '2025-09-16 10:24:46', NULL, NULL, NULL),
(50, '', 63, 12, 'Moduł do zerowania liczników osi EDFR-10 - 7 obwodów licznikowych', NULL, 50.2518060, 18.7386020, '2025-09-16 10:29:02', '2025-09-16 10:29:02', NULL, NULL, NULL),
(51, '', 64, 12, 'Moduł do zerowania liczników osi EDFR-10 - 4 obwody licznikowe', NULL, 50.2517950, 18.7385950, '2025-09-16 10:35:35', '2025-09-16 10:35:35', NULL, NULL, NULL),
(53, '', 66, 13, 'Moduł do zerowania liczników osi EDFR-10 - 9 obwodów licznikowych', NULL, 50.2111620, 18.9615980, '2025-09-16 10:43:16', '2025-09-16 10:43:16', NULL, NULL, NULL),
(70, '', 83, 10, 'TEST', NULL, 0.0000000, 0.0000000, '2025-10-07 08:06:49', '2025-10-07 08:06:49', NULL, NULL, NULL),
(71, '', 84, 10, 'TEST', NULL, 0.0000000, 0.0000000, '2025-10-07 08:07:47', '2025-10-07 08:07:47', NULL, NULL, NULL),
(72, '', 85, 10, 'test', NULL, 0.0000000, 0.0000000, '2025-10-07 08:08:56', '2025-10-07 08:08:56', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `notifications_read`
--

CREATE TABLE `notifications_read` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `notification_type` varchar(50) NOT NULL,
  `notification_ref_id` int(11) NOT NULL,
  `read_at` datetime DEFAULT NULL,
  `dismissed` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `notifications_read`
--

INSERT INTO `notifications_read` (`id`, `user_id`, `notification_type`, `notification_ref_id`, `read_at`, `dismissed`) VALUES
(1, 0, 'Komponent', 25, NULL, 0),
(2, 0, 'Komponent', 26, NULL, 0),
(3, 0, 'Komponent', 27, NULL, 0),
(4, 0, 'Komponent', 28, NULL, 0),
(5, 0, 'Zamówienie', 39, NULL, 0),
(6, 0, 'Zamówienie', 21, NULL, 0),
(7, 0, 'Zamówienie', 23, NULL, 0),
(8, 0, 'Zamówienie', 24, NULL, 0),
(9, 0, 'Zamówienie', 25, NULL, 0),
(10, 0, 'Zamówienie', 27, NULL, 0),
(11, 0, 'Zamówienie', 28, NULL, 0),
(12, 0, 'Zamówienie', 29, NULL, 0),
(13, 0, 'Zamówienie', 30, NULL, 0),
(14, 0, 'Zamówienie', 31, NULL, 0),
(15, 0, 'Zamówienie', 32, NULL, 0),
(16, 1, 'Komponent', 25, '2025-09-15 12:26:52', 1),
(17, 1, 'Komponent', 26, '2025-09-15 12:26:52', 1),
(18, 1, 'Komponent', 27, '2025-09-15 12:26:52', 1),
(19, 1, 'Komponent', 28, '2025-09-15 12:26:52', 1),
(20, 1, 'Zamówienie', 39, '2025-09-15 12:26:52', 1),
(21, 1, 'Zamówienie', 21, '2025-09-15 12:26:52', 1),
(22, 1, 'Zamówienie', 23, '2025-09-15 12:26:52', 1),
(23, 1, 'Zamówienie', 24, '2025-09-15 12:26:52', 1),
(24, 1, 'Zamówienie', 25, '2025-09-15 12:26:52', 1),
(25, 1, 'Zamówienie', 27, '2025-09-15 12:26:52', 1),
(26, 1, 'Zamówienie', 28, '2025-09-15 12:26:52', 1),
(27, 1, 'Zamówienie', 29, '2025-09-15 12:26:52', 1),
(28, 1, 'Zamówienie', 30, '2025-09-15 12:26:52', 1),
(29, 1, 'Zamówienie', 31, '2025-09-15 12:26:52', 1),
(30, 1, 'Zamówienie', 32, '2025-09-15 12:26:52', 1),
(31, 16, 'Komponent', 25, '2025-09-15 12:41:02', 0),
(32, 16, 'Komponent', 26, '2025-09-15 12:41:02', 0),
(33, 16, 'Komponent', 27, '2025-09-15 12:41:02', 0),
(34, 16, 'Komponent', 28, '2025-09-15 12:41:02', 0),
(35, 16, 'Zamówienie', 21, '2025-09-15 12:41:02', 0),
(36, 16, 'Zamówienie', 23, '2025-09-15 12:41:02', 0),
(37, 16, 'Zamówienie', 24, '2025-09-15 12:41:02', 0),
(38, 16, 'Zamówienie', 25, '2025-09-15 12:41:02', 0),
(39, 16, 'Zamówienie', 27, '2025-09-15 12:41:02', 0),
(40, 16, 'Zamówienie', 28, '2025-09-15 12:41:02', 0),
(41, 16, 'Zamówienie', 29, '2025-09-15 12:41:02', 0),
(42, 16, 'Zamówienie', 30, '2025-09-15 12:41:02', 0),
(43, 16, 'Zamówienie', 31, '2025-09-15 12:41:02', 0),
(44, 16, 'Zamówienie', 32, '2025-09-15 12:41:02', 0),
(45, 1, 'Ogłoszenie', 6, '2025-09-15 13:14:28', 0),
(46, 1, 'Ogłoszenie', 7, '2025-09-15 13:14:43', 0),
(47, 1, 'Ogłoszenie', 8, '2025-09-15 13:44:46', 1),
(48, 1, 'Ogłoszenie', 9, '2025-09-15 13:51:35', 0),
(49, 1, 'Zamówienie', 40, '2025-09-16 09:50:09', 0),
(50, 1, 'Zamówienie', 41, '2025-09-16 12:56:28', 0),
(51, 1, 'Zamówienie', 42, '2025-09-16 12:56:28', 0),
(52, 1, 'Zamówienie', 43, '2025-09-16 12:56:28', 0),
(53, 1, 'Zamówienie', 44, '2025-09-16 12:56:28', 0),
(54, 1, 'Zamówienie', 45, '2025-09-16 12:56:28', 0),
(55, 1, 'Zamówienie', 46, '2025-09-16 12:56:28', 0),
(56, 1, 'Zamówienie', 47, '2025-09-16 12:56:28', 0),
(57, 1, 'Zamówienie', 48, '2025-09-16 12:56:28', 0),
(58, 1, 'Zamówienie', 49, '2025-09-16 12:56:28', 0),
(59, 1, 'Zamówienie', 50, '2025-09-16 12:56:28', 0),
(60, 1, 'Zamówienie', 51, '2025-09-16 12:56:28', 0),
(61, 1, 'Zamówienie', 52, '2025-09-16 12:56:28', 0),
(62, 1, 'Zamówienie', 53, '2025-09-16 12:56:28', 1),
(63, 1, 'Zamówienie', 54, '2025-09-16 12:56:28', 1),
(64, 1, 'Zamówienie', 55, '2025-09-16 12:56:28', 1),
(65, 1, 'Zamówienie', 56, '2025-09-16 12:56:28', 1),
(66, 1, 'Zamówienie', 57, '2025-09-16 12:56:28', 1),
(67, 1, 'Zamówienie', 58, '2025-09-16 12:56:28', 0),
(68, 1, 'Zamówienie', 59, '2025-09-16 12:56:28', 1),
(69, 1, 'Ogłoszenie', 10, '2025-09-16 13:25:10', 0),
(70, 1, 'Ogłoszenie', 11, '2025-09-16 13:48:12', 0),
(71, 1, 'Zamówienie', 60, '2025-09-29 07:22:47', 1),
(72, 18, 'Zamówienie', 57, '2025-10-02 08:52:09', 1),
(73, 18, 'Zamówienie', 59, '2025-10-02 08:52:09', 1),
(74, 1, 'ZamĂłwienie', 57, '2025-10-02 07:58:25', 0),
(75, 1, 'ZamĂłwienie', 59, '2025-10-02 07:58:25', 0),
(76, 1, 'Ogłoszenie', 12, '2025-10-03 09:29:05', 1),
(77, 1, 'Zamówienie', 61, '2025-10-03 10:53:26', 1),
(78, 1, 'Ogłoszenie', 13, '2025-10-03 11:24:46', 0),
(79, 1, 'Ogłoszenie', 14, '2025-10-03 11:30:31', 1),
(80, 1, 'Ogłoszenie', 15, '2025-10-03 11:30:52', 1),
(81, 1, 'Zamówienie', 62, '2025-10-06 08:22:22', 0),
(82, 1, 'Zamówienie', 63, '2025-10-06 08:22:22', 0),
(83, 1, 'Zamówienie', 64, '2025-10-06 08:22:22', 0),
(84, 1, 'Zamówienie', 65, '2025-10-06 08:22:22', 0),
(85, 1, 'Zamówienie', 66, '2025-10-06 08:55:49', 0),
(86, 1, 'Zamówienie', 67, '2025-10-06 08:55:49', 0),
(87, 1, 'Zamówienie', 68, '2025-10-06 08:55:49', 0),
(88, 1, 'Zamówienie', 69, '2025-10-06 09:19:55', 0),
(89, 1, 'Zamówienie', 70, '2025-10-06 09:19:55', 1),
(90, 1, 'Zamówienie', 71, '2025-10-06 13:53:14', 1),
(91, 1, 'Zamówienie', 72, '2025-10-06 13:53:14', 1),
(92, 1, 'Zamówienie', 73, '2025-10-06 13:53:14', 1),
(93, 1, 'Zamówienie', 74, '2025-10-06 13:53:14', 1),
(94, 1, 'Ogłoszenie', 16, '2025-10-07 07:13:15', 1),
(95, 16, 'Zamówienie', 70, '2025-10-07 07:35:21', 0),
(96, 16, 'Zamówienie', 71, '2025-10-07 07:35:21', 0),
(97, 16, 'Zamówienie', 72, '2025-10-07 07:35:21', 0),
(98, 16, 'Zamówienie', 73, '2025-10-07 07:35:21', 0),
(99, 16, 'Zamówienie', 74, '2025-10-07 07:35:21', 0),
(100, 1, 'Zamówienie', 75, '2025-10-07 10:00:40', 0),
(101, 1, 'Zamówienie', 76, NULL, 0);

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `client_id` int(11) DEFAULT NULL,
  `order_date` datetime NOT NULL DEFAULT current_timestamp(),
  `status` int(11) NOT NULL,
  `total_items` int(11) DEFAULT 0,
  `notes` text DEFAULT NULL,
  `pdf_path` varchar(255) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `last_update` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id`, `user_id`, `client_id`, `order_date`, `status`, `total_items`, `notes`, `pdf_path`, `product_id`, `last_update`) VALUES
(21, 1, 7, '2019-07-29 00:00:00', 1, 1, '', NULL, 26, '2025-10-06 07:45:44'),
(23, 1, 8, '2022-08-23 00:00:00', 1, 1, '', NULL, 28, '2025-09-12 13:18:22'),
(24, 1, 8, '2021-07-12 00:00:00', 1, 1, '', NULL, 29, '2025-09-12 13:18:22'),
(25, 1, 9, '2023-10-09 00:00:00', 1, 1, '', NULL, 30, '2025-09-12 13:18:22'),
(27, 1, 8, '2019-11-29 00:00:00', 1, 1, '', NULL, 32, '2025-09-12 13:18:22'),
(28, 1, 8, '2020-09-02 00:00:00', 1, 1, '', NULL, 33, '2025-09-12 13:18:22'),
(29, 1, 8, '2021-07-12 00:00:00', 1, 1, '', NULL, 34, '2025-09-12 13:18:22'),
(30, 1, 9, '2023-07-28 00:00:00', 1, 1, '', NULL, 35, '2025-09-12 13:18:22'),
(31, 1, 8, '2020-01-03 00:00:00', 1, 1, '', NULL, 36, '2025-09-12 13:18:22'),
(32, 1, 8, '2025-09-04 00:00:00', 1, 1, '', NULL, 37, '2025-09-12 13:18:22'),
(53, 1, 10, '2025-07-01 00:00:00', 1, 1, '', NULL, 60, '2025-09-16 12:11:39'),
(54, 1, 11, '2025-08-12 00:00:00', 1, 1, '', NULL, 61, '2025-09-16 12:20:39'),
(55, 1, 11, '2025-08-12 00:00:00', 1, 1, '', NULL, 62, '2025-09-16 12:24:46'),
(56, 1, 12, '2025-09-08 00:00:00', 1, 1, '', NULL, 63, '2025-09-16 12:29:02'),
(57, 1, 12, '2025-09-08 00:00:00', 1, 1, '', NULL, 64, '2025-09-29 07:21:54'),
(59, 1, 13, '2025-09-05 00:00:00', 1, 1, '', NULL, 66, '2025-09-29 07:21:57'),
(76, 1, 10, '2025-10-07 10:08:56', 1, 1, '', NULL, 85, '2025-10-07 10:08:56');

-- --------------------------------------------------------

--
-- Table structure for table `order_assignments`
--

CREATE TABLE `order_assignments` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `assigned_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `order_assignments`
--

INSERT INTO `order_assignments` (`id`, `order_id`, `user_id`, `assigned_at`) VALUES
(17, 21, NULL, '2025-09-24 07:36:05'),
(18, 23, NULL, '2025-09-24 07:36:05'),
(19, 24, NULL, '2025-09-24 07:36:05'),
(20, 25, NULL, '2025-09-24 07:36:05'),
(21, 27, NULL, '2025-09-24 07:36:05'),
(22, 28, NULL, '2025-09-24 07:36:05'),
(23, 29, NULL, '2025-09-24 07:36:05'),
(24, 30, NULL, '2025-09-24 07:36:05'),
(25, 31, NULL, '2025-09-24 07:36:05'),
(26, 32, NULL, '2025-09-24 07:36:05'),
(27, 53, NULL, '2025-09-24 07:36:05'),
(28, 54, NULL, '2025-09-24 07:36:05'),
(29, 55, NULL, '2025-09-24 07:36:05'),
(30, 56, NULL, '2025-09-24 07:36:05'),
(31, 57, NULL, '2025-09-24 07:36:05'),
(32, 59, NULL, '2025-09-24 07:36:05');

-- --------------------------------------------------------

--
-- Table structure for table `order_statuses`
--

CREATE TABLE `order_statuses` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `order_statuses`
--

INSERT INTO `order_statuses` (`id`, `name`) VALUES
(1, 'Aktywny'),
(2, 'W trakcie realizacji'),
(3, 'Anulowany'),
(4, 'Zakończony');

-- --------------------------------------------------------

--
-- Table structure for table `product_components`
--

CREATE TABLE `product_components` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `component_id` int(11) NOT NULL,
  `parent_component_id` int(11) DEFAULT NULL,
  `parent_bom_id` int(11) DEFAULT NULL,
  `quantity` int(11) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `product_components`
--

INSERT INTO `product_components` (`id`, `product_id`, `component_id`, `parent_component_id`, `parent_bom_id`, `quantity`) VALUES
(5, 26, 25, NULL, NULL, 5),
(6, 26, 26, NULL, NULL, 25),
(7, 26, 27, NULL, NULL, 35),
(8, 26, 28, 25, 5, 10),
(9, 35, 25, NULL, NULL, 25),
(10, 35, 28, NULL, NULL, 50),
(11, 35, 27, NULL, NULL, 72),
(12, 35, 26, NULL, NULL, 35),
(13, 36, 28, NULL, NULL, 64),
(14, 36, 27, NULL, NULL, 48),
(15, 36, 26, NULL, NULL, 20),
(16, 36, 25, NULL, NULL, 15);

-- --------------------------------------------------------

--
-- Table structure for table `product_tags`
--

CREATE TABLE `product_tags` (
  `product_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `name`, `description`) VALUES
(1, 'admin', 'Administrator systemu'),
(2, 'user', 'Użytkownik systemu'),
(3, 'dashboard', ''),
(4, 'components', 'Możliwość dodania/edycji komponentów i struktury BOM'),
(5, 'orders', 'Dodawanie nowych zamówień, przypisanie klienta pod zamówienie i dany finalny produkt, oraz faktury'),
(7, 'magazyn', 'Możliwość zmiany wartości w magazynie, sugerowanego stanu itp.'),
(8, 'ceo', 'Podgląd statystyk i zeznań');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(100) NOT NULL,
  `full_name` varchar(255) DEFAULT NULL,
  `role_id` int(11) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_login` timestamp NULL DEFAULT NULL,
  `reset_token` varchar(128) DEFAULT NULL,
  `reset_expiry` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `full_name`, `role_id`, `password_hash`, `email`, `active`, `created_at`, `last_login`, `reset_token`, `reset_expiry`) VALUES
(1, 'admin', NULL, 1, '$2y$10$IGMOUk36d61PJU9YvPuUiuiA0yHlaI9JABzLXKE8CeqomQTG/hcvm', 'admin@example.com', 1, '2025-07-28 07:40:56', '2025-10-07 08:00:24', NULL, NULL),
(16, 'test', NULL, 2, '$2y$10$pRSnJsqqWANyvqv1qz4di.6yy52kfngs4Zh8p62Y6SgBUzfFeAW4C', 'testere@gmail.com', 1, '2025-08-29 11:40:24', '2025-10-07 05:32:05', NULL, NULL),
(17, 'test1', NULL, 2, '$2y$10$.n7WAjoKh6.LAtHecTMQHOucnCn0cDiD5FybsobT/crijqNqRvvd6', 'test@example.com', 1, '2025-09-15 10:25:10', '2025-09-26 05:24:24', NULL, NULL),
(18, 'j.stelmach', NULL, 1, '$2y$10$3eUDC2DPQqgWwrUi/ztXYuuL14GoCGXa5nzZd26Xr64a2rIan6Oku', '', 1, '2025-10-01 10:25:02', '2025-10-01 10:30:08', NULL, NULL),
(19, 'g.kania', NULL, 2, '$2y$10$BqD4I56Ne1.VXH0lFN5Wmuc0dYvKI8s7UUVSHAd71YL.ZNB1x4yAe', '', 1, '2025-10-01 10:25:20', NULL, NULL, NULL),
(20, 'k.horzela', NULL, 2, '$2y$10$tahpHHTr6ERrPvz6vNpzDeeD0Ae4yB/hSqUnJDpqe0aV57oM4tBea', '', 1, '2025-10-01 10:25:34', NULL, NULL, NULL),
(21, 'w.stala', NULL, 2, '$2y$10$XVPv/X7gAYuByF.GonpV0OBNvEi0D9RefTJfMrEOP3iBCltczR4vW', '', 1, '2025-10-01 10:25:48', NULL, NULL, NULL),
(22, 'w.wlodek', NULL, 2, '$2y$10$0yt1bpOKfDiyc.TScDjz0eKu4kwKw1TTlFk5EzpO16HDFgedSrtY.', '', 1, '2025-10-01 10:25:58', NULL, NULL, NULL),
(23, 'j.hajda', NULL, 2, '$2y$10$LTuHaZ7NXD.CRFB0ICzFX.hKGCn5QLFJZC2BG9W97TAPgywVZrOl.', '', 1, '2025-10-01 10:26:08', NULL, NULL, NULL),
(24, 'm.owieczko', NULL, 2, '$2y$10$fK4MukjgHfuT69I2V.I22ehpB8X4zNZG2Ayq4BlzSrZXega9SxTUS', '', 1, '2025-10-01 10:26:19', NULL, NULL, NULL),
(25, 'l.mazur', NULL, 2, '$2y$10$OFaDsIA.O7ou8R12HDXmIev8vt8S28m7yMNPFwTWrEZiB5gOtSnbG', '', 1, '2025-10-01 10:26:30', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `user_dashboard_settings`
--

CREATE TABLE `user_dashboard_settings` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `widget_name` varchar(50) DEFAULT NULL,
  `enabled` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_roles`
--

CREATE TABLE `user_roles` (
  `user_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `user_roles`
--

INSERT INTO `user_roles` (`user_id`, `role_id`) VALUES
(1, 2),
(1, 3),
(1, 4),
(1, 5),
(1, 7),
(1, 8),
(20, 4),
(0, 3),
(0, 7),
(0, 3),
(0, 7),
(0, 3),
(0, 7),
(16, 3),
(16, 8),
(18, 2),
(18, 3),
(18, 4),
(18, 5),
(18, 7),
(18, 8),
(19, 3),
(20, 3),
(21, 3),
(22, 3),
(23, 3),
(24, 3),
(25, 3);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `change_logs`
--
ALTER TABLE `change_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `clients`
--
ALTER TABLE `clients`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `components`
--
ALTER TABLE `components`
  ADD PRIMARY KEY (`id`),
  ADD KEY `client_id` (`client_id`),
  ADD KEY `fk_components_parent` (`parent_component_id`);

--
-- Indexes for table `eta_products`
--
ALTER TABLE `eta_products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_client` (`client_id`),
  ADD KEY `fk_parent_product` (`parent_id`);

--
-- Indexes for table `logs`
--
ALTER TABLE `logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `map_markers`
--
ALTER TABLE `map_markers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_map_product` (`linked_product_id`);

--
-- Indexes for table `notifications_read`
--
ALTER TABLE `notifications_read`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_notification` (`user_id`,`notification_type`,`notification_ref_id`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_order_product` (`product_id`);

--
-- Indexes for table `order_assignments`
--
ALTER TABLE `order_assignments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_user_unique` (`order_id`,`user_id`),
  ADD KEY `fk_order_assignments_user` (`user_id`);

--
-- Indexes for table `product_components`
--
ALTER TABLE `product_components`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `product_tags`
--
ALTER TABLE `product_tags`
  ADD PRIMARY KEY (`product_id`,`tag_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `id` (`id`);

--
-- Indexes for table `user_dashboard_settings`
--
ALTER TABLE `user_dashboard_settings`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `change_logs`
--
ALTER TABLE `change_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `clients`
--
ALTER TABLE `clients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `components`
--
ALTER TABLE `components`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=29;

--
-- AUTO_INCREMENT for table `eta_products`
--
ALTER TABLE `eta_products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=86;

--
-- AUTO_INCREMENT for table `logs`
--
ALTER TABLE `logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `map_markers`
--
ALTER TABLE `map_markers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=73;

--
-- AUTO_INCREMENT for table `notifications_read`
--
ALTER TABLE `notifications_read`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=102;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=77;

--
-- AUTO_INCREMENT for table `order_assignments`
--
ALTER TABLE `order_assignments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=57;

--
-- AUTO_INCREMENT for table `product_components`
--
ALTER TABLE `product_components`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `user_dashboard_settings`
--
ALTER TABLE `user_dashboard_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `eta_products`
--
ALTER TABLE `eta_products`
  ADD CONSTRAINT `fk_parent_product` FOREIGN KEY (`parent_id`) REFERENCES `eta_products` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `map_markers`
--
ALTER TABLE `map_markers`
  ADD CONSTRAINT `fk_map_product` FOREIGN KEY (`linked_product_id`) REFERENCES `eta_products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `fk_order_product` FOREIGN KEY (`product_id`) REFERENCES `eta_products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `order_assignments`
--
ALTER TABLE `order_assignments`
  ADD CONSTRAINT `fk_order_assignments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_order_assignments_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

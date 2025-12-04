-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Paź 23, 2025 at 08:33 AM
-- Wersja serwera: 10.4.32-MariaDB
-- Wersja PHP: 8.2.12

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
-- Struktura tabeli dla tabeli `announcements`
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
(16, 'test', 'test', 1, '2025-10-07 07:13:08', '2025-10-07 07:15:00', 'info'),
(17, 'test', 'test', 1, '2025-10-14 12:13:41', '2025-10-14 16:06:00', 'warning');

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `change_logs`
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
(15, 0, 'users', 25, 'insert', '2025-10-01 12:26:30', '{\"username\":\"l.mazur\",\"email\":\"\"}'),
(16, 1, 'users', 17, 'delete', '2025-10-14 09:10:16', NULL),
(17, 1, 'users', 16, 'delete', '2025-10-14 09:10:20', NULL),
(18, 1, 'users', 1, 'update', '2025-10-14 09:58:57', '{\"username\":\"admin\",\"email\":\"admin@example.com\"}');

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `clients`
--

CREATE TABLE `clients` (
  `id` int(11) NOT NULL,
  `recipient_id` int(11) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `company_name` varchar(255) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `nip` varchar(20) DEFAULT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_update` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `type` enum('klient','odbiorca') NOT NULL DEFAULT 'klient'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `clients`
--

INSERT INTO `clients` (`id`, `recipient_id`, `name`, `company_name`, `address`, `city`, `nip`, `phone`, `email`, `active`, `created_at`, `last_update`, `type`) VALUES
(7, NULL, 'Nie podano', 'PKP PLK S.A. Zakład Linii Kolejowych w Tarnowskich Górach', 'ul. Nakielska 3', '42-600 Tarnowskie Góry', NULL, '', '', 1, '2025-09-08 07:43:42', '2025-09-16 10:51:23', 'klient'),
(8, NULL, 'Nie podano', 'Frauscher Polska Sp. z.o.o.', 'ul. Przemysłowa 10', '40-020 Katowice', NULL, '', '', 1, '2025-09-08 07:46:26', '2025-09-16 10:51:30', 'klient'),
(9, NULL, 'Józef Brych', 'Teletechnika', 'ul. Palestyńska 8 lok. 49', '03-321 Warszawa', NULL, '506365688', '', 1, '2025-09-08 11:43:35', '2025-09-16 10:54:09', 'klient'),
(10, NULL, 'Dariusz Broda', 'Zakład Automatyki i Telekomunikacji „KOLSTER” Sp. z o.o.', 'ul. Srokowiecka 20\r\n', '41-100 Siemianowice Śląskie', NULL, '692429983', '', 1, '2025-09-16 09:32:10', '2025-09-16 10:15:30', 'klient'),
(11, NULL, 'Sebastian Paziewski', 'JAREX Sp. z o.o.', 'ul. Białołęcka 374', '03-253 Warszawa', NULL, '603502046', '', 1, '2025-09-16 10:16:57', '2025-09-16 10:17:19', 'klient'),
(12, NULL, 'Henryk Tokarz', 'ETA Gliwice Sp. z o.o.', 'ul. Gliwicka 19', '44-178 Przyszowice k/Gliwic', NULL, '693978484', '', 1, '2025-09-16 10:27:09', '2025-09-16 10:27:36', 'klient'),
(13, NULL, 'Dawid Szczęsny', 'Kolejowe Zakłady Automatyki S.A.', 'ul. Asnyka 32', '40-696 Katowice', NULL, '791020522', '', 1, '2025-09-16 10:36:27', '2025-09-16 10:36:45', 'klient'),
(14, NULL, 'Tomasz Dyrdek', 'Kolejowe Zakłady Automatyki S.A.', 'ul. Asnyka 32', '40-696 Katowice', NULL, '797688185', '', 1, '2025-09-16 10:37:12', '2025-09-16 10:37:30', 'klient'),
(15, NULL, 'Test klient', 'klient', '123', NULL, '99-5435-543-23', '123', 'test@gmail.com', 1, '2025-10-08 07:55:30', '2025-10-08 07:55:30', 'klient'),
(16, NULL, 'Test odbiorca', 'odbiorca', 'odbiorca@gmail.com', NULL, '66-325-214', '543', 'odbiorca@gmail.com', 1, '2025-10-08 07:56:01', '2025-10-08 07:56:01', 'odbiorca'),
(17, NULL, 'Odbiorca', 'Odbiorca', 'xxx', NULL, '543287543982', '123456789', 'odbiorca@gmail.com', 1, '2025-10-10 05:36:46', '2025-10-10 05:36:46', 'odbiorca');

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `components`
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
(28, NULL, '10k', 'R_0805', '2534786', '507543', NULL, 20, 0, 100, 1, '2025-09-15 09:00:08', NULL, NULL, NULL),
(29, NULL, 'test', 'test', 'test', 'test', NULL, 5, 0, 15, 1, '2025-10-23 06:17:24', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `eta_products`
--

CREATE TABLE `eta_products` (
  `id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `line_number` varchar(100) DEFAULT NULL,
  `kilometer` decimal(10,2) DEFAULT NULL,
  `marker` varchar(100) DEFAULT NULL,
  `serial_number` varchar(100) DEFAULT NULL,
  `order_number` varchar(100) DEFAULT NULL,
  `order_item_number` varchar(100) DEFAULT NULL,
  `production_date` date DEFAULT NULL,
  `delivery_sent_date` date DEFAULT NULL,
  `receipt_date` date DEFAULT NULL,
  `warranty_date` date DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `coordinate_x` decimal(10,6) DEFAULT NULL,
  `coordinate_y` decimal(10,6) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `pdf_path` varchar(255) DEFAULT NULL,
  `soft_path` varchar(255) DEFAULT NULL,
  `conformity_declaration_path` text DEFAULT NULL,
  `software_version` varchar(50) DEFAULT NULL,
  `handover_protocol` varchar(255) DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  `stock` int(11) DEFAULT 0,
  `to_order` tinyint(1) DEFAULT 0,
  `last_update` datetime DEFAULT current_timestamp(),
  `invoice_number` varchar(100) DEFAULT NULL,
  `project_id` int(11) DEFAULT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `total_items` int(11) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `eta_products`
--

INSERT INTO `eta_products` (`id`, `order_id`, `client_id`, `name`, `line_number`, `kilometer`, `marker`, `serial_number`, `order_number`, `order_item_number`, `production_date`, `delivery_sent_date`, `receipt_date`, `warranty_date`, `status`, `address`, `city`, `coordinate_x`, `coordinate_y`, `description`, `pdf_path`, `soft_path`, `conformity_declaration_path`, `software_version`, `handover_protocol`, `active`, `stock`, `to_order`, `last_update`, `invoice_number`, `project_id`, `parent_id`, `total_items`) VALUES
(73, NULL, NULL, 'Produkt 1', NULL, NULL, 'EZP-1', '001/2025', '', '', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', '', '', '', '', '', 1, 0, 0, '2025-10-22 10:37:11', '', NULL, NULL, 1),
(76, NULL, NULL, 'Produkt 2', NULL, NULL, 'EZP-1', '002/2025', '1', '1', '2025-10-22', NULL, '2025-10-22', '2030-10-22', NULL, NULL, NULL, NULL, NULL, '1', '../uploads/76_Produkt_2_1/zamowienia.pdf', '../uploads/76_Produkt_2_1/eta_dashboard (6).sql', '../uploads/76_Produkt_2_1/eta_dashboard (6).sql', '1', '../uploads/76_Produkt_2_1/faktura (2).pdf', 1, 0, 0, '2025-10-22 11:25:48', '1', NULL, NULL, 1),
(77, NULL, NULL, 'Produkt 3', NULL, NULL, 'EZP-1', '003/2025', '', '', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', '', '', '', '', '', 1, 0, 0, '2025-10-22 12:10:08', '', NULL, NULL, 1),
(78, NULL, NULL, 'Produkt 4', NULL, NULL, 'EDFR-10', '001/2025', '1', '1', '2025-10-23', NULL, '2025-10-23', '2030-10-23', NULL, NULL, NULL, NULL, NULL, '1', '', '', '', '1', '', 1, 0, 0, '2025-10-23 07:17:46', '1', NULL, NULL, 1),
(79, NULL, NULL, 'Produkt 5', NULL, NULL, 'EDFR-10', '002/2025', '', '', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', '', '', '', '', '', 1, 0, 0, '2025-10-23 08:15:53', '', NULL, NULL, 1),
(80, NULL, NULL, 'Produkt 61', NULL, NULL, 'EDFR-10', '003/2025', '11', '11', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', '', '', '', '', '', 1, 0, 0, '2025-10-23 08:16:04', '', NULL, NULL, 1);

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `logs`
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
-- Struktura tabeli dla tabeli `map_markers`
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
(85, 'other', NULL, NULL, 'Zamówienie 1', NULL, 50.3020009, 18.6652672, '2025-10-21 10:47:01', '2025-10-21 10:47:01', NULL, NULL, 73),
(86, 'other', NULL, NULL, 'Zamówienie 2', NULL, 50.3025740, 18.6500645, '2025-10-22 11:51:58', '2025-10-22 11:51:58', NULL, NULL, 74),
(87, 'other', NULL, NULL, 'test', NULL, 50.3001617, 18.6723804, '2025-10-23 06:28:52', '2025-10-23 06:28:52', NULL, NULL, 75);

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `notifications_read`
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
(101, 1, 'Zamówienie', 76, '2025-10-08 08:46:43', 1),
(102, 1, 'Zamówienie', 1, '2025-10-08 11:28:14', 1),
(103, 1, 'Zamówienie', 2, '2025-10-08 13:23:06', 1),
(104, 1, 'Zamówienie', 3, '2025-10-09 13:43:34', 0),
(105, 1, 'Zamówienie', 4, '2025-10-09 13:43:34', 0),
(106, 1, 'Zamówienie', 5, '2025-10-09 13:43:34', 0),
(107, 1, 'Zamówienie', 6, '2025-10-09 13:43:34', 0),
(108, 1, 'Zamówienie', 7, '2025-10-09 13:43:34', 0),
(109, 1, 'Zamówienie', 8, '2025-10-09 13:43:34', 0),
(110, 1, 'Zamówienie', 10, '2025-10-10 09:42:19', 0),
(111, 1, 'Zamówienie', 11, '2025-10-10 09:42:19', 0),
(112, 1, 'Zamówienie', 12, '2025-10-10 09:42:19', 0),
(113, 1, 'Zamówienie', 13, '2025-10-10 09:42:19', 0),
(114, 1, 'Zamówienie', 14, '2025-10-10 09:42:19', 0),
(115, 1, 'Zamówienie', 15, '2025-10-10 09:42:19', 0),
(116, 1, 'Zamówienie', 16, '2025-10-10 09:42:19', 0),
(117, 1, 'Zamówienie', 17, '2025-10-10 09:42:19', 0),
(118, 1, 'Zamówienie', 18, '2025-10-10 09:42:19', 0),
(119, 1, 'Zamówienie', 19, '2025-10-10 09:42:19', 0),
(120, 1, 'Zamówienie', 20, '2025-10-10 09:42:19', 0),
(121, 1, 'Zamówienie', 22, '2025-10-10 09:42:19', 0),
(122, 1, 'Zamówienie', 26, '2025-10-10 09:42:19', 0),
(123, 1, 'Zamówienie', 33, '2025-10-10 13:43:31', 0),
(124, 1, 'Zamówienie', 34, '2025-10-10 13:43:31', 1),
(125, 1, 'Zamówienie', 35, '2025-10-10 13:43:31', 1),
(126, 1, 'Zamówienie', 36, '2025-10-10 13:43:31', 1),
(127, 1, 'Zamówienie', 37, '2025-10-10 13:43:31', 1),
(128, 1, 'Ogłoszenie', 17, '2025-10-14 12:13:43', 0),
(129, 1, 'Komponent', 29, '2025-10-23 08:17:33', 1);

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `order_code` varchar(255) DEFAULT NULL,
  `order_name` varchar(255) NOT NULL,
  `order_item_number` varchar(100) DEFAULT NULL,
  `receipt_date` date DEFAULT NULL,
  `warranty_date` date DEFAULT NULL,
  `extended_warranty` tinyint(1) DEFAULT 0,
  `invoice_number` varchar(100) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `recipient_id` int(11) DEFAULT NULL,
  `order_date` date DEFAULT NULL,
  `line_number` varchar(100) DEFAULT NULL,
  `kilometer` decimal(10,2) DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  `total_items` int(11) DEFAULT 1,
  `notes` text DEFAULT NULL,
  `pdf_path` varchar(255) DEFAULT NULL,
  `last_update` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id`, `order_code`, `order_name`, `order_item_number`, `receipt_date`, `warranty_date`, `extended_warranty`, `invoice_number`, `user_id`, `client_id`, `recipient_id`, `order_date`, `line_number`, `kilometer`, `status`, `total_items`, `notes`, `pdf_path`, `last_update`) VALUES
(73, '5453454', 'Zamówienie 1', '1235423', '2026-02-09', '2031-02-09', 0, '', 1, 10, 17, '2025-10-21', '125', 15.25, 1, 11, '', NULL, '2025-10-21 12:47:01'),
(74, '123', 'Zamówienie 2', '123', '2025-10-22', '2030-10-22', 0, '123', 1, 10, 17, '2025-10-22', '123', 123.00, 1, 1, '123', NULL, '2025-10-22 13:51:58'),
(75, 'test1', 'test1', 'test1', '2025-10-24', '2030-10-24', 0, 'test1', 1, 13, 16, '2025-10-24', '1231', 123.01, 2, 2, '0', NULL, '2025-10-23 08:28:52');

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `order_assignments`
--

CREATE TABLE `order_assignments` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `assigned_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `order_product_links`
--

CREATE TABLE `order_product_links` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `linked_at` datetime DEFAULT current_timestamp(),
  `quantity` int(11) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `order_product_links`
--

INSERT INTO `order_product_links` (`id`, `order_id`, `product_id`, `linked_at`, `quantity`) VALUES
(72, 73, 76, '2025-10-22 11:25:48', 1),
(73, 74, 73, '2025-10-22 13:51:58', 1),
(74, 74, 77, '2025-10-22 13:51:58', 1),
(76, 73, 80, '2025-10-23 08:16:28', 1),
(77, 74, 80, '2025-10-23 08:16:28', 1),
(78, 75, 73, '2025-10-23 08:28:52', 1),
(79, 75, 79, '2025-10-23 08:28:52', 1);

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `order_statuses`
--

CREATE TABLE `order_statuses` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `order_statuses`
--

INSERT INTO `order_statuses` (`id`, `name`) VALUES
(1, 'Otwarty'),
(2, 'Potwierdzony'),
(3, 'W trakcie realizacji'),
(4, 'Wyprodukowany'),
(5, 'Dostarczone'),
(6, 'Anulowany'),
(7, 'Zakończony');

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `product_components`
--

CREATE TABLE `product_components` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `component_id` int(11) NOT NULL,
  `parent_component_id` int(11) DEFAULT NULL,
  `parent_bom_id` int(11) DEFAULT NULL,
  `quantity` int(11) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `product_serials`
--

CREATE TABLE `product_serials` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `marker` varchar(50) NOT NULL,
  `serial_number` varchar(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `product_serials`
--

INSERT INTO `product_serials` (`id`, `product_id`, `marker`, `serial_number`) VALUES
(22, 73, 'EZP-1', '001/2025'),
(25, 76, 'EZP-1', '002/2025'),
(26, 77, 'EZP-1', '003/2025'),
(27, 78, 'EDFR-10', '001/2025'),
(30, 79, 'EDFR-10', '002/2025'),
(31, 80, 'EDFR-10', '003/2025');

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `product_tags`
--

CREATE TABLE `product_tags` (
  `product_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `roles`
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
-- Struktura tabeli dla tabeli `serial_counters`
--

CREATE TABLE `serial_counters` (
  `id` int(11) NOT NULL,
  `marker` varchar(50) NOT NULL,
  `year` int(11) NOT NULL,
  `last_number` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `serial_counters`
--

INSERT INTO `serial_counters` (`id`, `marker`, `year`, `last_number`) VALUES
(1, 'A', 2025, 1),
(4, 'EZP-1', 2025, 5),
(5, 'n', 2025, 1),
(6, 'no', 2025, 1),
(7, 'now', 2025, 1),
(8, 'nowy', 2025, 1);

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `users`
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
(1, 'admin', NULL, 1, '$2y$10$ii2cxX84F3b3LApHEd.HsOqndlmpwgWpqAhbXmGKNs3GYxlm7N.k6', 'admin@example.com', 1, '2025-07-28 07:40:56', '2025-10-23 05:17:21', NULL, NULL),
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
-- Struktura tabeli dla tabeli `user_dashboard_settings`
--

CREATE TABLE `user_dashboard_settings` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `widget_name` varchar(50) DEFAULT NULL,
  `enabled` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `user_roles`
--

CREATE TABLE `user_roles` (
  `user_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_polish_ci;

--
-- Dumping data for table `user_roles`
--

INSERT INTO `user_roles` (`user_id`, `role_id`) VALUES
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
(25, 3),
(1, 2),
(1, 3),
(1, 4),
(1, 5),
(1, 7),
(1, 8);

--
-- Indeksy dla zrzutów tabel
--

--
-- Indeksy dla tabeli `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`id`);

--
-- Indeksy dla tabeli `change_logs`
--
ALTER TABLE `change_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indeksy dla tabeli `clients`
--
ALTER TABLE `clients`
  ADD PRIMARY KEY (`id`);

--
-- Indeksy dla tabeli `components`
--
ALTER TABLE `components`
  ADD PRIMARY KEY (`id`),
  ADD KEY `client_id` (`client_id`),
  ADD KEY `fk_components_parent` (`parent_component_id`);

--
-- Indeksy dla tabeli `eta_products`
--
ALTER TABLE `eta_products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `client_id` (`client_id`),
  ADD KEY `parent_id` (`parent_id`);

--
-- Indeksy dla tabeli `logs`
--
ALTER TABLE `logs`
  ADD PRIMARY KEY (`id`);

--
-- Indeksy dla tabeli `map_markers`
--
ALTER TABLE `map_markers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_map_product` (`linked_product_id`);

--
-- Indeksy dla tabeli `notifications_read`
--
ALTER TABLE `notifications_read`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_notification` (`user_id`,`notification_type`,`notification_ref_id`);

--
-- Indeksy dla tabeli `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `client_id` (`client_id`),
  ADD KEY `recipient_id` (`recipient_id`);

--
-- Indeksy dla tabeli `order_assignments`
--
ALTER TABLE `order_assignments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_user_unique` (`order_id`,`user_id`),
  ADD KEY `fk_order_assignments_user` (`user_id`);

--
-- Indeksy dla tabeli `order_product_links`
--
ALTER TABLE `order_product_links`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_link` (`order_id`,`product_id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indeksy dla tabeli `product_components`
--
ALTER TABLE `product_components`
  ADD PRIMARY KEY (`id`);

--
-- Indeksy dla tabeli `product_serials`
--
ALTER TABLE `product_serials`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_marker_serial` (`marker`,`serial_number`),
  ADD UNIQUE KEY `product_id` (`product_id`);

--
-- Indeksy dla tabeli `product_tags`
--
ALTER TABLE `product_tags`
  ADD PRIMARY KEY (`product_id`,`tag_id`);

--
-- Indeksy dla tabeli `serial_counters`
--
ALTER TABLE `serial_counters`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_marker_year` (`marker`,`year`);

--
-- Indeksy dla tabeli `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `id` (`id`);

--
-- Indeksy dla tabeli `user_dashboard_settings`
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
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `change_logs`
--
ALTER TABLE `change_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `clients`
--
ALTER TABLE `clients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `components`
--
ALTER TABLE `components`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- AUTO_INCREMENT for table `eta_products`
--
ALTER TABLE `eta_products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=81;

--
-- AUTO_INCREMENT for table `logs`
--
ALTER TABLE `logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `map_markers`
--
ALTER TABLE `map_markers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=88;

--
-- AUTO_INCREMENT for table `notifications_read`
--
ALTER TABLE `notifications_read`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=130;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=76;

--
-- AUTO_INCREMENT for table `order_assignments`
--
ALTER TABLE `order_assignments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=63;

--
-- AUTO_INCREMENT for table `order_product_links`
--
ALTER TABLE `order_product_links`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=80;

--
-- AUTO_INCREMENT for table `product_components`
--
ALTER TABLE `product_components`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `product_serials`
--
ALTER TABLE `product_serials`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;

--
-- AUTO_INCREMENT for table `serial_counters`
--
ALTER TABLE `serial_counters`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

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
  ADD CONSTRAINT `eta_products_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  ADD CONSTRAINT `eta_products_ibfk_2` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`);

--
-- Constraints for table `map_markers`
--
ALTER TABLE `map_markers`
  ADD CONSTRAINT `fk_map_product` FOREIGN KEY (`linked_product_id`) REFERENCES `eta_products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`),
  ADD CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`recipient_id`) REFERENCES `clients` (`id`);

--
-- Constraints for table `order_assignments`
--
ALTER TABLE `order_assignments`
  ADD CONSTRAINT `fk_order_assignments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_order_assignments_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `order_product_links`
--
ALTER TABLE `order_product_links`
  ADD CONSTRAINT `order_product_links_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `order_product_links_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `eta_products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `product_serials`
--
ALTER TABLE `product_serials`
  ADD CONSTRAINT `product_serials_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `eta_products` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

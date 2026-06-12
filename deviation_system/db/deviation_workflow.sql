-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 08, 2026 at 04:18 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `deviation_workflow`
--

-- --------------------------------------------------------

--
-- Table structure for table `approval_workflow`
--

CREATE TABLE `approval_workflow` (
  `id` int(11) NOT NULL,
  `deviation_id` int(11) NOT NULL,
  `seq` int(11) NOT NULL,
  `approver_type` varchar(40) NOT NULL,
  `approver_label` varchar(80) NOT NULL,
  `approver_id` int(11) DEFAULT NULL,
  `status` enum('pending','approved','conditionally_approved','rejected','superseded') DEFAULT 'pending',
  `comments` text DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `action_at` timestamp NULL DEFAULT NULL,
  `notified_at` timestamp NULL DEFAULT NULL,
  `reminder1_at` timestamp NULL DEFAULT NULL,
  `reminder2_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `deviations`
--

CREATE TABLE `deviations` (
  `id` int(11) NOT NULL,
  `drf_id` varchar(40) NOT NULL,
  `project_number` varchar(80) DEFAULT NULL COMMENT 'Unique traceable project number',
  `project_id` varchar(80) DEFAULT NULL,
  `project_revision` int(11) NOT NULL DEFAULT 1 COMMENT 'Revision number for this project deviation',
  `previous_deviation_id` int(11) DEFAULT NULL COMMENT 'Previous revision DV id in same project',
  `product_name` varchar(150) DEFAULT NULL,
  `bom_revision` varchar(50) DEFAULT NULL,
  `customer_name` varchar(150) DEFAULT NULL,
  `project_scope` text DEFAULT NULL,
  `deviation_log_updated` enum('yes','no') DEFAULT 'no',
  `batch_number` varchar(50) DEFAULT NULL,
  `work_order_qty` int(11) DEFAULT NULL,
  `batch_qty` int(11) DEFAULT NULL,
  `deviation_validity` varchar(200) DEFAULT NULL,
  `deviation_origin` enum('external','internal') DEFAULT 'external',
  `deviation_category` varchar(100) DEFAULT NULL,
  `deviation_part_category` set('SMT','THROUGH_HOLE','MECHANICAL','ACCESSORIES','OTHER') DEFAULT NULL,
  `affected_process` set('Baking','Printer','Pick_Place','Pre_Reflow','Reflow','AOI','Manual_Solder','Wave_Solder','Conformal_Coat','Assembly','Test','FQC_OQC','Packing') DEFAULT NULL,
  `feasibility_note` text DEFAULT NULL,
  `customer_acceptance` text DEFAULT NULL,
  `customer_confirmation` text DEFAULT NULL,
  `email_confirmation` enum('yes','no','na') DEFAULT NULL,
  `reason_for_deviation` text DEFAULT NULL,
  `special_instruction` text DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `drafter_id` int(11) DEFAULT NULL,
  `status` enum('draft','submitted_to_drafter','drafter_filling','in_approval','pending_clarification','approved','rejected','pending_implementation','closed') DEFAULT 'draft',
  `current_approval_seq` int(11) DEFAULT 0,
  `rejection_reason` text DEFAULT NULL,
  `date_raised` date DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `mail_evidence` varchar(255) NOT NULL COMMENT 'Upload evidence (image/PDF) by Initiator',
  `bom_excel` varchar(255) DEFAULT NULL COMMENT 'Upload BOM Excel file (optional)',
  `eml_file` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `deviation_cft`
--

CREATE TABLE `deviation_cft` (
  `id` int(11) NOT NULL,
  `deviation_id` int(11) NOT NULL,
  `sl_no` int(11) DEFAULT NULL,
  `action_points` text DEFAULT NULL,
  `responsibility` varchar(150) DEFAULT NULL,
  `target_date` date DEFAULT NULL,
  `action_status` varchar(50) DEFAULT NULL,
  `verified_by_name` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `deviation_implementation`
--

CREATE TABLE `deviation_implementation` (
  `id` int(11) NOT NULL,
  `deviation_id` int(11) NOT NULL,
  `shift` varchar(20) DEFAULT NULL,
  `date_of_implementation` date DEFAULT NULL,
  `emp_id` varchar(20) DEFAULT NULL,
  `impl_name` varchar(100) DEFAULT NULL,
  `verify_shift` varchar(20) DEFAULT NULL,
  `verify_emp_id` varchar(20) DEFAULT NULL,
  `verify_name` varchar(100) DEFAULT NULL,
  `affected_board_serials` text DEFAULT NULL,
  `closure_status` varchar(80) DEFAULT NULL,
  `closed_by` int(11) DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `deviation_logs`
--

CREATE TABLE `deviation_logs` (
  `id` int(11) NOT NULL,
  `deviation_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `deviation_materials`
--

CREATE TABLE `deviation_materials` (
  `id` int(11) NOT NULL,
  `deviation_id` int(11) NOT NULL,
  `sl_no` int(11) DEFAULT NULL,
  `curr_mpn` varchar(150) DEFAULT NULL,
  `curr_description` text DEFAULT NULL,
  `curr_ref_des` varchar(150) DEFAULT NULL,
  `qty_assy` decimal(12,3) DEFAULT NULL,
  `required_qty` decimal(12,3) DEFAULT NULL,
  `req_mpn` varchar(150) DEFAULT NULL,
  `req_description` text DEFAULT NULL,
  `req_ref_des` varchar(150) DEFAULT NULL,
  `available_qty` decimal(12,3) DEFAULT NULL,
  `shortage_qty` decimal(12,3) DEFAULT NULL,
  `affected_boards_qty` decimal(12,3) DEFAULT NULL,
  `what_is_deviation` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `deviation_method_rows`
--

CREATE TABLE `deviation_method_rows` (
  `id` int(11) NOT NULL,
  `deviation_id` int(11) NOT NULL,
  `sl_no` int(11) DEFAULT NULL,
  `current_requirement` text DEFAULT NULL,
  `requested_deviation` text DEFAULT NULL,
  `reason` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','user') NOT NULL DEFAULT 'user',
  `user_type` enum('initiator','drafter','stores','ppc_lead','scm_manager','program_manager','production_manager','engg_manager','quality_manager','general_manager','implementer') DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password`, `role`, `user_type`, `active`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'Administrator', 'ADMIN', '$2y$10$NviqrxD2GZ0yv6PMoEoiEu3rAlHP/SPXvutcwE.YxoC76.LF/xjzO', 'admin', NULL, 1, NULL, '2026-04-28 09:44:02', '2026-04-28 09:44:02'),
(2, '1', 'jayakumar.s@ZettaOne.com', '$2y$10$roBZo8JJMfRzEmyrtfGWaOr/spcxMETK2mKNZx7IqKqIwPcMtU8Eu', 'user', 'initiator', 1, 1, '2026-04-28 09:47:10', '2026-04-29 03:50:00'),
(4, '2', 'mohamedhisham.h@zettaone.com', '$2y$10$2AsRmEnN3ej2Tr88/uEpaeyoekVpeIV2SIsECBV/tzpq/WLq9a8hC', 'user', 'drafter', 1, 1, '2026-04-28 09:48:14', '2026-04-29 03:52:49'),
(5, '3', 'silambarasan.r@zettaone.com', '$2y$10$QjzP/6HRyNO8IySoPNj35uEqSCaNf1X9vKUsvnC.Ce/rwUNh59T3S', 'user', 'stores', 1, 1, '2026-04-28 09:48:42', '2026-04-29 03:52:16'),
(6, '4', 'Dennis.T@zettaone.com', '$2y$10$vMetd6CVYiou5s/ewDebLu5v7wElDO3lcWyOt0mJ0WsykhSOWvP2a', 'user', 'ppc_lead', 1, 1, '2026-04-28 09:49:15', '2026-04-29 03:50:38'),
(7, '5', 'Vignesh.Venkad@ZettaOne.com', '$2y$10$w.8hTpx2xfrSx64Cvd7jme95jj2GjdtHlFu6TFR.z1h.bsD2I7ANe', 'user', 'scm_manager', 1, 1, '2026-04-28 09:49:49', '2026-04-29 03:51:53'),
(8, '6', 'eswaran_c@zettaone.com', '$2y$10$Lxe0iHvI/ld.1nN35BgcyOlWllXrm/Xp51FeS508./14NVl2TbpzC', 'user', 'program_manager', 1, 1, '2026-04-28 09:50:28', '2026-04-29 03:53:16'),
(9, '7', 'vijayakumar.c@zettaone.com', '$2y$10$56BLvdhrjFOsxHqCXFBUW.FSTdQjjXnyRU5eYbwVQ3ggCnRWNPbKG', 'user', 'production_manager', 1, 1, '2026-04-28 09:51:05', '2026-04-29 03:53:33'),
(10, '8', 'suresh.km@zettaone.com', '$2y$10$NBQKjm1InsPmFizUduczsuXjxTjuVdg/CdRPnRn9iuyMJ3YR2zn6W', 'user', 'engg_manager', 1, 1, '2026-04-28 09:51:29', '2026-04-29 03:53:50'),
(11, '9', 'Antony.JA@ZettaOne.com', '$2y$10$63cloI3ln2ZbPTaDXKlBou.gow6ukUJ5135l9N097NpvVS/a7dk8u', 'user', 'quality_manager', 1, 1, '2026-04-28 09:51:51', '2026-04-29 03:54:00'),
(12, '10', 'Fredrick.JN@ZettaOne.com', '$2y$10$hGzAZJdNXSUGnMeNEKrtg.KN6VWVlszCGwZCMFdENMZq4IqkONthS', 'user', 'general_manager', 1, 1, '2026-04-28 09:52:14', '2026-04-28 09:52:14'),
(13, '11', 'MFGQATech@zettaone.com', '$2y$10$ANINPKlWG7NlpTMLyqvrvOAyvjrj8UEtaPuu3O67MBoKm1Wc1tKYS', 'user', 'implementer', 1, 1, '2026-04-28 10:43:23', '2026-04-29 04:18:27');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `approval_workflow`
--
ALTER TABLE `approval_workflow`
  ADD PRIMARY KEY (`id`),
  ADD KEY `deviation_id` (`deviation_id`),
  ADD KEY `approver_id` (`approver_id`);

--
-- Indexes for table `deviations`
--
ALTER TABLE `deviations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `drf_id` (`drf_id`),
  ADD UNIQUE KEY `project_number` (`project_number`),
  ADD KEY `project_id_revision` (`project_id`,`project_revision`),
  ADD KEY `previous_deviation_id` (`previous_deviation_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `drafter_id` (`drafter_id`);

--
-- Indexes for table `deviation_cft`
--
ALTER TABLE `deviation_cft`
  ADD PRIMARY KEY (`id`),
  ADD KEY `deviation_id` (`deviation_id`);

--
-- Indexes for table `deviation_implementation`
--
ALTER TABLE `deviation_implementation`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `deviation_id` (`deviation_id`);

--
-- Indexes for table `deviation_logs`
--
ALTER TABLE `deviation_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `deviation_id` (`deviation_id`);

--
-- Indexes for table `deviation_materials`
--
ALTER TABLE `deviation_materials`
  ADD PRIMARY KEY (`id`),
  ADD KEY `deviation_id` (`deviation_id`);

--
-- Indexes for table `deviation_method_rows`
--
ALTER TABLE `deviation_method_rows`
  ADD PRIMARY KEY (`id`),
  ADD KEY `deviation_id` (`deviation_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `approval_workflow`
--
ALTER TABLE `approval_workflow`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=87;

--
-- AUTO_INCREMENT for table `deviations`
--
ALTER TABLE `deviations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `deviation_cft`
--
ALTER TABLE `deviation_cft`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `deviation_implementation`
--
ALTER TABLE `deviation_implementation`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `deviation_logs`
--
ALTER TABLE `deviation_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=92;

--
-- AUTO_INCREMENT for table `deviation_materials`
--
ALTER TABLE `deviation_materials`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `deviation_method_rows`
--
ALTER TABLE `deviation_method_rows`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `approval_workflow`
--
ALTER TABLE `approval_workflow`
  ADD CONSTRAINT `approval_workflow_ibfk_1` FOREIGN KEY (`deviation_id`) REFERENCES `deviations` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `approval_workflow_ibfk_2` FOREIGN KEY (`approver_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `deviations`
--
ALTER TABLE `deviations`
  ADD CONSTRAINT `deviations_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `deviations_ibfk_2` FOREIGN KEY (`drafter_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `deviation_cft`
--
ALTER TABLE `deviation_cft`
  ADD CONSTRAINT `deviation_cft_ibfk_1` FOREIGN KEY (`deviation_id`) REFERENCES `deviations` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `deviation_implementation`
--
ALTER TABLE `deviation_implementation`
  ADD CONSTRAINT `deviation_implementation_ibfk_1` FOREIGN KEY (`deviation_id`) REFERENCES `deviations` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `deviation_logs`
--
ALTER TABLE `deviation_logs`
  ADD CONSTRAINT `deviation_logs_ibfk_1` FOREIGN KEY (`deviation_id`) REFERENCES `deviations` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `deviation_materials`
--
ALTER TABLE `deviation_materials`
  ADD CONSTRAINT `deviation_materials_ibfk_1` FOREIGN KEY (`deviation_id`) REFERENCES `deviations` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `deviation_method_rows`
--
ALTER TABLE `deviation_method_rows`
  ADD CONSTRAINT `deviation_method_rows_ibfk_1` FOREIGN KEY (`deviation_id`) REFERENCES `deviations` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

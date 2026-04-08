-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Apr 08, 2026 at 10:49 AM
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
-- Database: `dschools`
--

-- --------------------------------------------------------

--
-- Table structure for table `academic_term`
--

CREATE TABLE `academic_term` (
  `term_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `term_name` varchar(30) NOT NULL COMMENT 'e.g. Term 1',
  `academic_year` year(4) NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `is_current` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `academic_term`
--

INSERT INTO `academic_term` (`term_id`, `school_id`, `term_name`, `academic_year`, `start_date`, `end_date`, `is_current`, `created_at`) VALUES
(1, 1, 'Term 1', '2026', NULL, NULL, 1, '2026-04-08 05:05:06');

-- --------------------------------------------------------

--
-- Table structure for table `activity`
--

CREATE TABLE `activity` (
  `activity_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `activity_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `is_archived` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `activity_log`
--

CREATE TABLE `activity_log` (
  `log_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `actor_type` varchar(20) NOT NULL DEFAULT 'admin',
  `actor_name` varchar(100) NOT NULL,
  `action` varchar(100) NOT NULL,
  `detail` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `activity_log`
--

INSERT INTO `activity_log` (`log_id`, `school_id`, `actor_type`, `actor_name`, `action`, `detail`, `created_at`) VALUES
(1, 1, 'admin', 'WAMONO CHARLES', 'Created class', 'P.1', '2026-04-08 05:05:47'),
(2, 1, 'admin', 'WAMONO CHARLES', 'Added subject', 'MATH', '2026-04-08 05:06:06'),
(3, 1, 'admin', 'WAMONO CHARLES', 'Added subject', 'SST', '2026-04-08 05:06:10'),
(4, 1, 'admin', 'WAMONO CHARLES', 'Added subject', 'ENG', '2026-04-08 05:06:13'),
(5, 1, 'admin', 'WAMONO CHARLES', 'Added subject', 'SCI', '2026-04-08 05:06:16'),
(6, 1, 'admin', 'WAMONO CHARLES', 'Registered student', 'WAMONO CHARLES (STU/P1/2026/0001)', '2026-04-08 05:12:03'),
(7, 1, 'admin', 'WAMONO CHARLES', 'Updated student', 'WAMONO CHARLES', '2026-04-08 05:16:18'),
(8, 1, 'admin', 'WAMONO CHARLES', 'Updated student', 'WAMONO CHARLES', '2026-04-08 05:17:39'),
(9, 1, 'admin', 'WAMONO CHARLES', 'Updated student', 'WAMONO CHARLES', '2026-04-08 05:18:13'),
(10, 1, 'admin', 'WAMONO CHARLES', 'Registered student', 'OCHWO EDWARD MUTWE (STU/P1/2026/0002)', '2026-04-08 05:20:29'),
(11, 1, 'admin', 'WAMONO CHARLES', 'Updated student', 'OCHWO EDWARD MUTWE', '2026-04-08 05:20:54'),
(12, 1, 'admin', 'WAMONO CHARLES', 'Registered teacher', 'WANDWASI BONNY (TCH-TCH/2026/001)', '2026-04-08 05:26:21'),
(13, 1, 'admin', 'WAMONO CHARLES', 'Created class', 'P.2', '2026-04-08 05:29:06'),
(14, 1, 'admin', 'WAMONO CHARLES', 'Created stream', 'A', '2026-04-08 05:29:13'),
(15, 1, 'admin', 'WAMONO CHARLES', 'Created stream', 'B', '2026-04-08 05:29:18'),
(16, 1, 'admin', 'WAMONO CHARLES', 'Added subject', 'RE', '2026-04-08 05:32:31'),
(17, 1, 'admin', 'WAMONO CHARLES', 'Added subject', 'RE', '2026-04-08 05:33:09'),
(18, 1, 'admin', 'WAMONO CHARLES', 'Updated student subjects', 'ID 2', '2026-04-08 05:38:08'),
(19, 1, 'admin', 'WAMONO CHARLES', 'Updated student subjects', 'ID 1', '2026-04-08 05:38:38'),
(20, 1, 'admin', 'WAMONO CHARLES', 'Updated student', 'OCHWO EDWARD MUTWE', '2026-04-08 05:39:15'),
(21, 1, 'admin', 'WAMONO CHARLES', 'Updated student', 'OCHWO EDWARD MUTWE', '2026-04-08 05:40:05'),
(22, 1, 'admin', 'WAMONO CHARLES', 'Registered student', 'WAMONO CHARLES (STU/B/P2/2026/0003)', '2026-04-08 05:41:28'),
(23, 1, 'admin', 'WAMONO CHARLES', 'Created exam session', 'BOT ', '2026-04-08 05:43:13'),
(24, 1, 'admin', 'WAMONO CHARLES', 'Launched exam session', 'ID 1', '2026-04-08 05:43:17'),
(25, 1, 'teacher', 'WANDWASI BONNY', 'Submitted marks', '1 student(s) — subject ID 1', '2026-04-08 05:44:07'),
(26, 1, 'admin', 'WAMONO CHARLES', 'Approved results', 'Session 1', '2026-04-08 05:45:23'),
(27, 1, 'admin', 'WAMONO CHARLES', 'Closed exam session', 'ID 1', '2026-04-08 05:49:24'),
(28, 1, 'admin', 'WAMONO CHARLES', 'Registered teacher', 'NAMUTOSI MERCY (TCH-TCH/2026/002)', '2026-04-08 06:13:23'),
(29, 1, 'admin', 'WAMONO CHARLES', 'Launched exam session', 'ID 1', '2026-04-08 06:27:35'),
(30, 1, 'admin', 'WAMONO CHARLES', 'Closed exam session', 'ID 1', '2026-04-08 06:28:47'),
(31, 1, 'admin', 'WAMONO CHARLES', 'Launched exam session', 'ID 1', '2026-04-08 06:29:05'),
(32, 1, 'admin', 'WAMONO CHARLES', 'Awarded marks', '0 student(s)', '2026-04-08 06:54:03'),
(33, 1, 'admin', 'WAMONO CHARLES', 'Awarded marks', '1 student(s)', '2026-04-08 06:55:14');

-- --------------------------------------------------------

--
-- Table structure for table `admin`
--

CREATE TABLE `admin` (
  `admin_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `last_pw_change` date DEFAULT NULL,
  `login_attempts` int(11) DEFAULT 0,
  `locked_until` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin`
--

INSERT INTO `admin` (`admin_id`, `school_id`, `first_name`, `last_name`, `username`, `password`, `photo`, `last_pw_change`, `login_attempts`, `locked_until`, `created_at`, `updated_at`) VALUES
(1, 1, 'WAMONO', 'CHARLES', 'BU001', '$2y$10$do.qolYFgtFrxYqP4RVG4OsGHh7T7yHqs/JIDO9WoV/JGqY0OeE..', 'schools/1_bunamubi_primary_school/uploads/admins/admin_wamono_charles_bunamubi_primary_school.jpeg', NULL, 0, NULL, '2026-04-08 05:04:32', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `class`
--

CREATE TABLE `class` (
  `class_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `class_name` varchar(50) NOT NULL,
  `level` enum('PRIMARY','O_LEVEL','A_LEVEL') NOT NULL DEFAULT 'PRIMARY',
  `sort_order` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `class`
--

INSERT INTO `class` (`class_id`, `school_id`, `class_name`, `level`, `sort_order`, `created_at`) VALUES
(1, 1, 'P.1', 'PRIMARY', 0, '2026-04-08 05:05:47'),
(2, 1, 'P.2', 'PRIMARY', 0, '2026-04-08 05:29:06');

-- --------------------------------------------------------

--
-- Table structure for table `class_subject`
--

CREATE TABLE `class_subject` (
  `class_subject_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `stream_id` int(11) DEFAULT NULL,
  `subject_id` int(11) NOT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `is_compulsory` tinyint(1) DEFAULT 1,
  `papers` tinyint(4) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `class_subject`
--

INSERT INTO `class_subject` (`class_subject_id`, `school_id`, `class_id`, `stream_id`, `subject_id`, `teacher_id`, `is_compulsory`, `papers`) VALUES
(1, 1, 1, NULL, 3, NULL, 1, 1),
(2, 1, 1, NULL, 1, 1, 1, 1),
(3, 1, 1, NULL, 4, NULL, 1, 1),
(4, 1, 1, NULL, 2, NULL, 1, 1),
(5, 1, 2, NULL, 3, NULL, 1, 1),
(6, 1, 2, NULL, 1, 1, 1, 1),
(7, 1, 2, NULL, 4, 1, 1, 1),
(8, 1, 2, 1, 6, 1, 0, 1);

-- --------------------------------------------------------

--
-- Table structure for table `exam_session`
--

CREATE TABLE `exam_session` (
  `session_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `term_id` int(11) NOT NULL,
  `exam_type` enum('BOT','MOT','EOT','OTHER') NOT NULL DEFAULT 'EOT',
  `custom_name` varchar(100) DEFAULT NULL COMMENT 'Used when exam_type=OTHER or for display override',
  `display_name` varchar(150) DEFAULT NULL COMMENT 'What appears on report card e.g. End of Term Exam',
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `extended_end` date DEFAULT NULL COMMENT 'Late upload deadline',
  `is_launched` tinyint(1) DEFAULT 0,
  `report_visible_students` tinyint(1) DEFAULT 0 COMMENT 'Admin allows students to see report card',
  `report_visible_teachers` tinyint(1) DEFAULT 1,
  `scope` varchar(50) DEFAULT 'all' COMMENT 'all, or class_id, or stream_id',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `exam_session`
--

INSERT INTO `exam_session` (`session_id`, `school_id`, `term_id`, `exam_type`, `custom_name`, `display_name`, `start_date`, `end_date`, `extended_end`, `is_launched`, `report_visible_students`, `report_visible_teachers`, `scope`, `created_at`) VALUES
(1, 1, 1, 'BOT', '', '', '2026-04-08', '2026-04-10', NULL, 1, 1, 1, 'all', '2026-04-08 05:43:13');

-- --------------------------------------------------------

--
-- Table structure for table `notice`
--

CREATE TABLE `notice` (
  `notice_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `body` text DEFAULT NULL,
  `audience` enum('all','teachers','students') NOT NULL DEFAULT 'all',
  `posted_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `result`
--

CREATE TABLE `result` (
  `result_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `session_id` int(11) DEFAULT NULL COMMENT 'Which exam session',
  `term_id` int(11) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `stream_id` int(11) DEFAULT NULL,
  `paper` varchar(5) DEFAULT NULL COMMENT 'P1, P2 etc',
  `marks` decimal(5,2) DEFAULT NULL,
  `max_marks` decimal(5,2) DEFAULT 100.00,
  `grade` varchar(5) DEFAULT NULL,
  `entered_by` int(11) DEFAULT NULL COMMENT 'teacher_id or admin_id',
  `entered_by_type` varchar(10) DEFAULT 'admin',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `approved` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `result`
--

INSERT INTO `result` (`result_id`, `school_id`, `student_id`, `subject_id`, `session_id`, `term_id`, `class_id`, `stream_id`, `paper`, `marks`, `max_marks`, `grade`, `entered_by`, `entered_by_type`, `created_at`, `updated_at`, `approved`) VALUES
(1, 1, 1, 1, 1, 1, 1, NULL, NULL, 72.00, 100.00, 'C3', 1, 'teacher', '2026-04-08 05:44:07', '2026-04-08 05:45:23', 1),
(2, 1, 1, 4, 1, 1, 1, NULL, NULL, 0.00, 100.00, 'F9', 1, 'admin', '2026-04-08 06:55:14', NULL, 1);

-- --------------------------------------------------------

--
-- Table structure for table `school`
--

CREATE TABLE `school` (
  `school_id` int(11) NOT NULL,
  `school_name` varchar(100) NOT NULL,
  `school_type` varchar(50) DEFAULT 'Primary',
  `location` varchar(150) DEFAULT NULL,
  `motto` varchar(255) DEFAULT NULL,
  `badge` varchar(255) DEFAULT NULL,
  `p_o_box` varchar(50) DEFAULT NULL,
  `student_prefix` varchar(10) DEFAULT NULL COMMENT 'Admin-defined prefix for student reg numbers',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `school`
--

INSERT INTO `school` (`school_id`, `school_name`, `school_type`, `location`, `motto`, `badge`, `p_o_box`, `student_prefix`, `status`, `created_at`, `updated_at`) VALUES
(1, 'BUNAMUBI PRIMARY SCHOOL', 'Primary', 'Bududa', 'GOD ABOVE ALL', 'assets/uploads/badges/school_1775624671.png', 'P.O.BOX 1212', NULL, 'active', '2026-04-08 05:04:31', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `stream`
--

CREATE TABLE `stream` (
  `stream_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `stream_name` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `stream`
--

INSERT INTO `stream` (`stream_id`, `class_id`, `stream_name`) VALUES
(1, 2, 'A'),
(2, 2, 'B');

-- --------------------------------------------------------

--
-- Table structure for table `student`
--

CREATE TABLE `student` (
  `student_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `stream_id` int(11) DEFAULT NULL,
  `student_number` varchar(30) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `gender` varchar(10) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `date_joined` date DEFAULT curdate(),
  `parent_name` varchar(100) DEFAULT NULL,
  `parent_phone` varchar(30) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `mother_name` varchar(100) DEFAULT NULL,
  `mother_phone` varchar(30) DEFAULT NULL,
  `former_school` varchar(150) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student`
--

INSERT INTO `student` (`student_id`, `school_id`, `class_id`, `stream_id`, `student_number`, `first_name`, `last_name`, `gender`, `date_of_birth`, `date_joined`, `parent_name`, `parent_phone`, `photo`, `password`, `deleted_at`, `created_at`, `updated_at`, `mother_name`, `mother_phone`, `former_school`) VALUES
(1, 1, 1, NULL, 'STU/P1/2026/0001', 'CHARLES', 'WAMONO', NULL, '2024-09-19', '2026-04-08', 'nanyiri paul', '09995566ss', 'schools/1_bunamubi_primary_school/uploads/students/stu_1_1775625493.jpg', '$2y$10$f.BNYLKle5a6BQ8C4nQKaubBjjPbdjIVgVnJLt5bw2ZLoV4ATnJ9.', NULL, '2026-04-08 05:12:03', '2026-04-08 05:18:13', 'khainza mary', '3222', 'agap44qqqss'),
(2, 1, 2, 1, 'STU/P1/2026/0002', 'MUTWE', 'OCHWO EDWARD', NULL, '2024-11-08', '2026-04-08', 'okello', '1234', 'schools/1_bunamubi_primary_school/uploads/students/stu_2_1775625654.jpg', '$2y$10$QKv3XTc/9q4ddoMGt4uVnuVAdfuhikryOTIFloR09pay3Z6vg8US.', NULL, '2026-04-08 05:20:29', '2026-04-08 05:39:15', 'nyako', '1234', 'army'),
(3, 1, 2, 2, 'STU/B/P2/2026/0003', 'CHARLES', 'WAMONO', NULL, '2025-02-05', '2026-04-08', 'okello', '1234', '', '$2y$10$3qzcmcGpFboRngTIfQybzepCX47lNgPidRm7THFsuGpkiwLImZ1xi', NULL, '2026-04-08 05:41:28', NULL, 'nyako', '3222', 'army');

-- --------------------------------------------------------

--
-- Table structure for table `student_subject`
--

CREATE TABLE `student_subject` (
  `id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `paper` varchar(5) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_subject`
--

INSERT INTO `student_subject` (`id`, `school_id`, `student_id`, `subject_id`, `paper`) VALUES
(9, 1, 2, 3, NULL),
(10, 1, 2, 1, NULL),
(11, 1, 2, 4, NULL),
(12, 1, 2, 2, NULL),
(13, 1, 1, 3, NULL),
(14, 1, 1, 1, NULL),
(15, 1, 1, 4, NULL),
(16, 1, 1, 2, NULL),
(17, 1, 3, 3, NULL),
(18, 1, 3, 1, NULL),
(19, 1, 3, 4, NULL),
(20, 1, 3, 6, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `subject`
--

CREATE TABLE `subject` (
  `subject_id` int(11) NOT NULL,
  `school_id` int(11) DEFAULT NULL COMMENT 'NULL = global, set = this school only',
  `subject_name` varchar(100) NOT NULL,
  `level` enum('PRIMARY','O_LEVEL','A_LEVEL') NOT NULL DEFAULT 'PRIMARY',
  `is_compulsory` tinyint(1) DEFAULT 1,
  `max_papers` tinyint(4) DEFAULT 1 COMMENT 'Number of papers e.g. P1,P2',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `subject`
--

INSERT INTO `subject` (`subject_id`, `school_id`, `subject_name`, `level`, `is_compulsory`, `max_papers`, `created_at`) VALUES
(1, 1, 'MATH', 'PRIMARY', 1, 1, '2026-04-08 05:06:06'),
(2, 1, 'SST', 'PRIMARY', 1, 1, '2026-04-08 05:06:10'),
(3, 1, 'ENG', 'PRIMARY', 1, 1, '2026-04-08 05:06:13'),
(4, 1, 'SCI', 'PRIMARY', 1, 1, '2026-04-08 05:06:16'),
(6, 1, 'RE', 'PRIMARY', 0, 1, '2026-04-08 05:33:09');

-- --------------------------------------------------------

--
-- Table structure for table `super_admin`
--

CREATE TABLE `super_admin` (
  `super_admin_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `teacher`
--

CREATE TABLE `teacher` (
  `teacher_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `initials` varchar(10) DEFAULT NULL COMMENT 'e.g. JD — auto-derived or admin-set',
  `teacher_number` varchar(30) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `teacher`
--

INSERT INTO `teacher` (`teacher_id`, `school_id`, `first_name`, `last_name`, `initials`, `teacher_number`, `email`, `phone`, `photo`, `password`, `created_at`, `updated_at`) VALUES
(1, 1, 'WANDWASI', 'BONNY', 'WB', 'TCH-TCH/2026/001', 'wjk@gmail.com', '2555', 'schools/1_bunamubi_primary_school/uploads/teachers/tch_1_1775626001.jpg', '$2y$10$1jRYEpi2649Ism.NM4uQq.DN1T9vbP7OqNYDmERj1Z6Fhqn1cKBJq', '2026-04-08 05:26:21', '2026-04-08 05:26:41'),
(2, 1, 'NAMUTOSI', 'MERCY', 'NM', 'TCH-TCH/2026/002', 'BU001@gmail.com', '2555', '', '$2y$10$gtEawsNqy/Fp0jhZ4u3VO.KhCTAQKM7u9g7bFg5u86Sy5jpRT4NUe', '2026-04-08 06:13:23', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `used_reg_numbers`
--

CREATE TABLE `used_reg_numbers` (
  `id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `reg_type` enum('student','teacher') NOT NULL DEFAULT 'student',
  `reg_number` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `used_reg_numbers`
--

INSERT INTO `used_reg_numbers` (`id`, `school_id`, `reg_type`, `reg_number`, `created_at`) VALUES
(1, 1, 'student', 'STU/P1/2026/0001', '2026-04-08 05:12:03'),
(2, 1, 'student', 'STU/P1/2026/0002', '2026-04-08 05:20:29'),
(3, 1, 'teacher', 'TCH-TCH/2026/001', '2026-04-08 05:26:21'),
(4, 1, 'student', 'STU/B/P2/2026/0003', '2026-04-08 05:41:28'),
(5, 1, 'teacher', 'TCH-TCH/2026/002', '2026-04-08 06:13:23');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `academic_term`
--
ALTER TABLE `academic_term`
  ADD PRIMARY KEY (`term_id`),
  ADD UNIQUE KEY `uq_term` (`school_id`,`term_name`,`academic_year`);

--
-- Indexes for table `activity`
--
ALTER TABLE `activity`
  ADD PRIMARY KEY (`activity_id`),
  ADD KEY `activity_ibfk_school` (`school_id`);

--
-- Indexes for table `activity_log`
--
ALTER TABLE `activity_log`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `idx_school_log` (`school_id`,`created_at`);

--
-- Indexes for table `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `uq_admin` (`school_id`,`username`);

--
-- Indexes for table `class`
--
ALTER TABLE `class`
  ADD PRIMARY KEY (`class_id`),
  ADD UNIQUE KEY `uq_class` (`school_id`,`class_name`);

--
-- Indexes for table `class_subject`
--
ALTER TABLE `class_subject`
  ADD PRIMARY KEY (`class_subject_id`),
  ADD UNIQUE KEY `uq_cs` (`class_id`,`stream_id`,`subject_id`),
  ADD KEY `cs_ibfk_subject` (`subject_id`),
  ADD KEY `cs_ibfk_teacher` (`teacher_id`);

--
-- Indexes for table `exam_session`
--
ALTER TABLE `exam_session`
  ADD PRIMARY KEY (`session_id`),
  ADD KEY `exam_ibfk_term` (`term_id`),
  ADD KEY `exam_ibfk_school` (`school_id`);

--
-- Indexes for table `notice`
--
ALTER TABLE `notice`
  ADD PRIMARY KEY (`notice_id`),
  ADD KEY `notice_ibfk_school` (`school_id`);

--
-- Indexes for table `result`
--
ALTER TABLE `result`
  ADD PRIMARY KEY (`result_id`),
  ADD UNIQUE KEY `uq_result` (`school_id`,`student_id`,`subject_id`,`session_id`,`paper`),
  ADD KEY `idx_result_class` (`class_id`,`stream_id`,`session_id`),
  ADD KEY `idx_result_student` (`student_id`,`term_id`),
  ADD KEY `result_ibfk_subject` (`subject_id`),
  ADD KEY `result_ibfk_session` (`session_id`);

--
-- Indexes for table `school`
--
ALTER TABLE `school`
  ADD PRIMARY KEY (`school_id`);

--
-- Indexes for table `stream`
--
ALTER TABLE `stream`
  ADD PRIMARY KEY (`stream_id`),
  ADD UNIQUE KEY `uq_stream` (`class_id`,`stream_name`);

--
-- Indexes for table `student`
--
ALTER TABLE `student`
  ADD PRIMARY KEY (`student_id`),
  ADD UNIQUE KEY `uq_student` (`school_id`,`student_number`),
  ADD KEY `idx_class` (`class_id`),
  ADD KEY `idx_stream` (`stream_id`);

--
-- Indexes for table `student_subject`
--
ALTER TABLE `student_subject`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_stu_sub` (`student_id`,`subject_id`,`paper`),
  ADD KEY `ss_ibfk_subject` (`subject_id`);

--
-- Indexes for table `subject`
--
ALTER TABLE `subject`
  ADD PRIMARY KEY (`subject_id`),
  ADD UNIQUE KEY `uq_subject` (`school_id`,`subject_name`,`level`);

--
-- Indexes for table `super_admin`
--
ALTER TABLE `super_admin`
  ADD PRIMARY KEY (`super_admin_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `teacher`
--
ALTER TABLE `teacher`
  ADD PRIMARY KEY (`teacher_id`),
  ADD UNIQUE KEY `uq_teacher` (`school_id`,`teacher_number`);

--
-- Indexes for table `used_reg_numbers`
--
ALTER TABLE `used_reg_numbers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_reg` (`school_id`,`reg_type`,`reg_number`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `academic_term`
--
ALTER TABLE `academic_term`
  MODIFY `term_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `activity`
--
ALTER TABLE `activity`
  MODIFY `activity_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `activity_log`
--
ALTER TABLE `activity_log`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;

--
-- AUTO_INCREMENT for table `admin`
--
ALTER TABLE `admin`
  MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `class`
--
ALTER TABLE `class`
  MODIFY `class_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `class_subject`
--
ALTER TABLE `class_subject`
  MODIFY `class_subject_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `exam_session`
--
ALTER TABLE `exam_session`
  MODIFY `session_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `notice`
--
ALTER TABLE `notice`
  MODIFY `notice_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `result`
--
ALTER TABLE `result`
  MODIFY `result_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `school`
--
ALTER TABLE `school`
  MODIFY `school_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `stream`
--
ALTER TABLE `stream`
  MODIFY `stream_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `student`
--
ALTER TABLE `student`
  MODIFY `student_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `student_subject`
--
ALTER TABLE `student_subject`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `subject`
--
ALTER TABLE `subject`
  MODIFY `subject_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `super_admin`
--
ALTER TABLE `super_admin`
  MODIFY `super_admin_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `teacher`
--
ALTER TABLE `teacher`
  MODIFY `teacher_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `used_reg_numbers`
--
ALTER TABLE `used_reg_numbers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `academic_term`
--
ALTER TABLE `academic_term`
  ADD CONSTRAINT `term_ibfk_school` FOREIGN KEY (`school_id`) REFERENCES `school` (`school_id`) ON DELETE CASCADE;

--
-- Constraints for table `activity`
--
ALTER TABLE `activity`
  ADD CONSTRAINT `activity_ibfk_school` FOREIGN KEY (`school_id`) REFERENCES `school` (`school_id`) ON DELETE CASCADE;

--
-- Constraints for table `admin`
--
ALTER TABLE `admin`
  ADD CONSTRAINT `admin_ibfk_1` FOREIGN KEY (`school_id`) REFERENCES `school` (`school_id`) ON DELETE CASCADE;

--
-- Constraints for table `class`
--
ALTER TABLE `class`
  ADD CONSTRAINT `class_ibfk_1` FOREIGN KEY (`school_id`) REFERENCES `school` (`school_id`) ON DELETE CASCADE;

--
-- Constraints for table `class_subject`
--
ALTER TABLE `class_subject`
  ADD CONSTRAINT `cs_ibfk_class` FOREIGN KEY (`class_id`) REFERENCES `class` (`class_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `cs_ibfk_subject` FOREIGN KEY (`subject_id`) REFERENCES `subject` (`subject_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `cs_ibfk_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teacher` (`teacher_id`) ON DELETE SET NULL;

--
-- Constraints for table `exam_session`
--
ALTER TABLE `exam_session`
  ADD CONSTRAINT `exam_ibfk_school` FOREIGN KEY (`school_id`) REFERENCES `school` (`school_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `exam_ibfk_term` FOREIGN KEY (`term_id`) REFERENCES `academic_term` (`term_id`) ON DELETE CASCADE;

--
-- Constraints for table `notice`
--
ALTER TABLE `notice`
  ADD CONSTRAINT `notice_ibfk_school` FOREIGN KEY (`school_id`) REFERENCES `school` (`school_id`) ON DELETE CASCADE;

--
-- Constraints for table `result`
--
ALTER TABLE `result`
  ADD CONSTRAINT `result_ibfk_school` FOREIGN KEY (`school_id`) REFERENCES `school` (`school_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `result_ibfk_session` FOREIGN KEY (`session_id`) REFERENCES `exam_session` (`session_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `result_ibfk_student` FOREIGN KEY (`student_id`) REFERENCES `student` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `result_ibfk_subject` FOREIGN KEY (`subject_id`) REFERENCES `subject` (`subject_id`) ON DELETE CASCADE;

--
-- Constraints for table `stream`
--
ALTER TABLE `stream`
  ADD CONSTRAINT `stream_ibfk_1` FOREIGN KEY (`class_id`) REFERENCES `class` (`class_id`) ON DELETE CASCADE;

--
-- Constraints for table `student`
--
ALTER TABLE `student`
  ADD CONSTRAINT `student_ibfk_class` FOREIGN KEY (`class_id`) REFERENCES `class` (`class_id`),
  ADD CONSTRAINT `student_ibfk_school` FOREIGN KEY (`school_id`) REFERENCES `school` (`school_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `student_ibfk_stream` FOREIGN KEY (`stream_id`) REFERENCES `stream` (`stream_id`) ON DELETE SET NULL;

--
-- Constraints for table `student_subject`
--
ALTER TABLE `student_subject`
  ADD CONSTRAINT `ss_ibfk_student` FOREIGN KEY (`student_id`) REFERENCES `student` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ss_ibfk_subject` FOREIGN KEY (`subject_id`) REFERENCES `subject` (`subject_id`) ON DELETE CASCADE;

--
-- Constraints for table `teacher`
--
ALTER TABLE `teacher`
  ADD CONSTRAINT `teacher_ibfk_1` FOREIGN KEY (`school_id`) REFERENCES `school` (`school_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

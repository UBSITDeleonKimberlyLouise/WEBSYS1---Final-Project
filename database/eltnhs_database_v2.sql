CREATE DATABASE IF NOT EXISTS `eltnhs_database_v2` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `eltnhs_database_v2`;

-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 09, 2026 at 04:14 PM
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
-- Database: `eltnhs_database_v2`
--

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `announcement_id` int(11) NOT NULL,
  `title` varchar(160) NOT NULL,
  `content` text NOT NULL,
  `announcement_category` enum('Enrollment','School','Scholarship','General') NOT NULL DEFAULT 'General',
  `target_audience` enum('All','Students','Teachers','Registrar','Subject Teachers','Teacher Advisers','Office Staff','School Head') NOT NULL DEFAULT 'All',
  `visibility` enum('Public','Internal') NOT NULL DEFAULT 'Internal',
  `publish_date` datetime NOT NULL,
  `expiry_date` datetime DEFAULT NULL,
  `announcement_status` enum('Draft','Published','Archived') NOT NULL DEFAULT 'Draft',
  `posted_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `announcements`
--

INSERT INTO `announcements` (`announcement_id`, `title`, `content`, `announcement_category`, `target_audience`, `visibility`, `publish_date`, `expiry_date`, `announcement_status`, `posted_by`, `created_at`) VALUES
(1, 'Scholarship: Angat Buhay Scholarship (deadline Dec 29)', 'The Angat Buhay Scholarship scholarship is now accepting applications from December 10, 2026 until December 29, 2026.\n\nWho can apply:\n- Grade level: any\n- General average of at least 85.00 in the last school year\n- Officially enrolled this school year\n\nBenefits: 5,000 pesos allowance per term\n\nOpen Scholarships in the student portal to check your eligibility and apply.', 'Scholarship', 'Students', 'Internal', '2026-12-09 22:33:22', '2026-12-29 23:59:59', 'Published', 15, '2026-12-09 14:33:22');

-- --------------------------------------------------------

--
-- Table structure for table `assistance_distributions`
--

CREATE TABLE `assistance_distributions` (
  `distribution_id` int(11) NOT NULL,
  `award_id` int(11) NOT NULL,
  `distribution_date` date NOT NULL,
  `assistance_description` varchar(180) NOT NULL,
  `quantity_or_coverage` varchar(120) DEFAULT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `class_sections`
--

CREATE TABLE `class_sections` (
  `section_id` int(11) NOT NULL,
  `school_year_id` int(11) NOT NULL,
  `grade_level` enum('Grade 7','Grade 8','Grade 9','Grade 10','Grade 11','Grade 12') NOT NULL,
  `shs_track` enum('Academic','TechPro') DEFAULT NULL,
  `section_name` varchar(50) NOT NULL,
  `capacity` smallint(5) UNSIGNED NOT NULL,
  `adviser_teacher_id` int(11) DEFAULT NULL,
  `section_status` enum('Open','Full','Closed') NOT NULL DEFAULT 'Open'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `class_sections`
--

INSERT INTO `class_sections` (`section_id`, `school_year_id`, `grade_level`, `shs_track`, `section_name`, `capacity`, `adviser_teacher_id`, `section_status`) VALUES
(1, 1, 'Grade 7', NULL, 'A', 40, 4, 'Open'),
(2, 1, 'Grade 8', NULL, 'A', 40, NULL, 'Open'),
(3, 1, 'Grade 11', 'Academic', 'A', 40, 5, 'Open'),
(4, 1, 'Grade 9', NULL, 'A', 40, NULL, 'Open'),
(5, 1, 'Grade 10', NULL, 'A', 40, NULL, 'Open'),
(6, 1, 'Grade 12', 'Academic', 'A', 40, NULL, 'Open');

-- --------------------------------------------------------

--
-- Table structure for table `class_time_slots`
--

CREATE TABLE `class_time_slots` (
  `slot_id` int(11) NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `class_time_slots`
--

INSERT INTO `class_time_slots` (`slot_id`, `start_time`, `end_time`) VALUES
(1, '07:30:00', '08:30:00'),
(2, '08:30:00', '09:30:00'),
(3, '09:45:00', '10:45:00'),
(4, '10:45:00', '11:45:00'),
(5, '13:00:00', '14:00:00'),
(6, '14:00:00', '15:00:00'),
(7, '15:00:00', '16:00:00'),
(8, '16:00:00', '17:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `elective_clusters`
--

CREATE TABLE `elective_clusters` (
  `cluster_id` int(11) NOT NULL,
  `cluster_name` varchar(120) NOT NULL,
  `track` enum('Academic','TechPro') NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `enrollments`
--

CREATE TABLE `enrollments` (
  `enrollment_id` int(11) NOT NULL,
  `student_lrn` varchar(15) NOT NULL,
  `school_year_id` int(11) NOT NULL,
  `grade_level` enum('Grade 7','Grade 8','Grade 9','Grade 10','Grade 11','Grade 12') NOT NULL,
  `enrollment_category` enum('Incoming','Returning','Transferee','Balik-Aral') NOT NULL,
  `shs_track` enum('Academic','TechPro') DEFAULT NULL,
  `last_grade_level_completed` varchar(20) DEFAULT NULL,
  `last_school_attended` varchar(180) DEFAULT NULL,
  `last_school_year_completed` varchar(20) DEFAULT NULL,
  `last_school_id` varchar(30) DEFAULT NULL,
  `section_id` int(11) DEFAULT NULL,
  `enrollment_date` date NOT NULL,
  `enrollment_status` enum('Pending','Incomplete Requirements','For Verification','Temporarily Enrolled','For Guidance Approval','Officially Enrolled','Rejected','Withdrawn','Completed') NOT NULL DEFAULT 'Pending',
  `final_result` enum('Passed','Failed','INC','DRP/Dropped') DEFAULT NULL,
  `guidance_assessment_status` enum('Not Required','Pending','Passed','Failed') NOT NULL DEFAULT 'Pending',
  `guidance_assessment_date` date DEFAULT NULL,
  `guidance_assessment_remarks` varchar(500) DEFAULT NULL,
  `guidance_assessed_by` int(11) DEFAULT NULL,
  `guidance_approval_status` enum('Not Required','Pending','Approved','Not Approved') NOT NULL DEFAULT 'Pending',
  `guidance_approved_by` int(11) DEFAULT NULL,
  `guidance_approved_at` datetime DEFAULT NULL,
  `processed_by` int(11) DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `enrollments`
--

INSERT INTO `enrollments` (`enrollment_id`, `student_lrn`, `school_year_id`, `grade_level`, `enrollment_category`, `shs_track`, `last_grade_level_completed`, `last_school_attended`, `last_school_year_completed`, `last_school_id`, `section_id`, `enrollment_date`, `enrollment_status`, `final_result`, `guidance_assessment_status`, `guidance_assessment_date`, `guidance_assessment_remarks`, `guidance_assessed_by`, `guidance_approval_status`, `guidance_approved_by`, `guidance_approved_at`, `processed_by`, `remarks`, `created_at`, `updated_at`) VALUES
(1, '202612345678', 1, 'Grade 11', 'Incoming', 'Academic', NULL, NULL, NULL, NULL, 3, '2026-12-08', 'Temporarily Enrolled', NULL, 'Pending', NULL, NULL, NULL, 'Pending', NULL, NULL, 9, NULL, '2026-12-08 12:02:30', '2026-12-08 12:05:43'),
(2, '202612345677', 1, 'Grade 7', 'Incoming', NULL, NULL, NULL, NULL, NULL, 1, '2026-12-08', 'Officially Enrolled', NULL, 'Passed', '2026-12-09', NULL, 12, 'Approved', 12, '2026-12-09 21:09:56', 12, NULL, '2026-12-08 13:01:01', '2026-12-09 13:09:56'),
(3, '202612345676', 1, 'Grade 11', 'Returning', 'Academic', NULL, NULL, NULL, NULL, NULL, '2026-12-09', 'Pending', NULL, 'Not Required', NULL, NULL, NULL, 'Not Required', NULL, NULL, 9, NULL, '2026-12-09 12:53:51', '2026-12-09 12:53:51');

-- --------------------------------------------------------

--
-- Table structure for table `enrollment_documents`
--

CREATE TABLE `enrollment_documents` (
  `enrollment_document_id` int(11) NOT NULL,
  `enrollment_id` int(11) NOT NULL,
  `document_name` varchar(120) NOT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT 1,
  `file_path` varchar(255) DEFAULT NULL,
  `verification_status` enum('Not Submitted','Pending','Accepted','Rejected','Not Required') NOT NULL DEFAULT 'Not Submitted',
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `remarks` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `enrollment_documents`
--

INSERT INTO `enrollment_documents` (`enrollment_document_id`, `enrollment_id`, `document_name`, `is_required`, `file_path`, `verification_status`, `verified_by`, `verified_at`, `remarks`) VALUES
(1, 1, 'PSA Birth Certificate', 1, NULL, 'Not Submitted', NULL, NULL, NULL),
(2, 1, 'SF9 / Report Card', 1, NULL, 'Not Submitted', NULL, NULL, NULL),
(3, 1, 'Certificate of Good Moral Character', 1, NULL, 'Not Submitted', NULL, NULL, NULL),
(4, 1, 'Certificate of Transfer / Form 137', 0, NULL, 'Not Submitted', NULL, NULL, NULL),
(5, 1, '2x2 ID Picture', 0, NULL, 'Not Submitted', NULL, NULL, NULL),
(6, 2, 'PSA Birth Certificate', 1, NULL, 'Not Submitted', NULL, NULL, NULL),
(7, 2, 'SF9 / Report Card', 1, NULL, 'Not Submitted', NULL, NULL, NULL),
(8, 2, 'Certificate of Good Moral Character', 1, NULL, 'Not Submitted', NULL, NULL, NULL),
(9, 2, 'Certificate of Transfer / Form 137', 0, NULL, 'Not Submitted', NULL, NULL, NULL),
(10, 2, '2x2 ID Picture', 0, NULL, 'Not Submitted', NULL, NULL, NULL),
(11, 3, 'PSA Birth Certificate', 1, NULL, 'Not Submitted', NULL, NULL, NULL),
(12, 3, 'SF9 / Report Card', 1, NULL, 'Not Submitted', NULL, NULL, NULL),
(13, 3, 'Certificate of Good Moral Character', 0, NULL, 'Not Submitted', NULL, NULL, NULL),
(14, 3, 'Certificate of Transfer / Form 137', 0, NULL, 'Not Submitted', NULL, NULL, NULL),
(15, 3, '2x2 ID Picture', 0, NULL, 'Not Submitted', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `grades`
--

CREATE TABLE `grades` (
  `grade_id` int(11) NOT NULL,
  `enrollment_id` int(11) NOT NULL,
  `section_subject_id` int(11) NOT NULL,
  `grading_period` enum('Prelim','Midterm','Finals','Term 1','Term 2','Term 3') NOT NULL,
  `grade_value` decimal(5,2) DEFAULT NULL,
  `remarks` varchar(100) DEFAULT NULL,
  `result_status` enum('Passed','Failed','INC','DRP/Dropped') DEFAULT NULL,
  `encoded_by` int(11) DEFAULT NULL,
  `encoded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `grade_correction_requests`
--

CREATE TABLE `grade_correction_requests` (
  `request_id` int(11) NOT NULL,
  `grade_id` int(11) NOT NULL,
  `requested_by` int(11) NOT NULL,
  `proposed_grade` decimal(5,2) NOT NULL,
  `reason` varchar(500) NOT NULL,
  `old_grade` decimal(5,2) DEFAULT NULL,
  `old_status` varchar(30) DEFAULT NULL,
  `request_status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `requested_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `grade_period_locks`
--

CREATE TABLE `grade_period_locks` (
  `lock_id` int(11) NOT NULL,
  `section_subject_id` int(11) NOT NULL,
  `grading_period` enum('Prelim','Midterm','Finals','Term 1','Term 2','Term 3') NOT NULL,
  `locked_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `locked_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `grading_schedules`
--

CREATE TABLE `grading_schedules` (
  `school_year_id` int(11) NOT NULL,
  `term` tinyint(3) UNSIGNED NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `manually_closed` tinyint(4) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `grading_schedule_history`
--

CREATE TABLE `grading_schedule_history` (
  `history_id` int(11) NOT NULL,
  `school_year_id` int(11) NOT NULL,
  `changed_by` int(11) NOT NULL,
  `old_schedule` text NOT NULL,
  `new_schedule` text NOT NULL,
  `reason` varchar(500) NOT NULL,
  `changed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `guidance_records`
--

CREATE TABLE `guidance_records` (
  `guide_id` int(11) NOT NULL,
  `enrollment_id` int(11) NOT NULL,
  `interview_status` enum('Pending','Passed','Failed') NOT NULL DEFAULT 'Pending',
  `notes` varchar(500) DEFAULT NULL,
  `assessed_by` int(11) NOT NULL,
  `assessed_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `guidance_records`
--

INSERT INTO `guidance_records` (`guide_id`, `enrollment_id`, `interview_status`, `notes`, `assessed_by`, `assessed_at`) VALUES
(1, 2, 'Passed', NULL, 12, '2026-12-09 21:09:56');

-- --------------------------------------------------------

--
-- Table structure for table `learner_movements`
--

CREATE TABLE `learner_movements` (
  `movement_id` int(11) NOT NULL,
  `enrollment_id` int(11) NOT NULL,
  `movement_type` enum('Transferred In','Transferred Out','Dropped Out') NOT NULL,
  `movement_date` date NOT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `attempt_id` int(11) NOT NULL,
  `username` varchar(100) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `attempted_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `official_daily_attendance`
--

CREATE TABLE `official_daily_attendance` (
  `attendance_id` int(11) NOT NULL,
  `enrollment_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `attendance_status` enum('Present','Absent','Tardy','Excused') NOT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `recorded_by` int(11) NOT NULL,
  `recorded_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `password_reset_requests`
--

CREATE TABLE `password_reset_requests` (
  `request_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `request_status` enum('Pending','Completed','Rejected') NOT NULL DEFAULT 'Pending',
  `requested_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `registrar_note` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reenrollment_requests`
--

CREATE TABLE `reenrollment_requests` (
  `request_id` int(11) NOT NULL,
  `student_lrn` varchar(15) NOT NULL,
  `school_year_id` int(11) NOT NULL,
  `requested_by` int(11) NOT NULL,
  `request_status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `scholarship_applications`
--

CREATE TABLE `scholarship_applications` (
  `application_id` int(11) NOT NULL,
  `program_id` int(11) NOT NULL,
  `student_lrn` varchar(15) NOT NULL,
  `application_date` date NOT NULL,
  `application_status` enum('Pending','For Verification','Verified','Submitted to Provider','Approved','Rejected','Withdrawn') NOT NULL DEFAULT 'Pending',
  `decision_date` date DEFAULT NULL,
  `decision_reference` varchar(100) DEFAULT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `processed_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `scholarship_application_documents`
--

CREATE TABLE `scholarship_application_documents` (
  `application_document_id` int(11) NOT NULL,
  `application_id` int(11) NOT NULL,
  `document_name` varchar(120) NOT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `verification_status` enum('Not Submitted','Pending','Accepted','Rejected') NOT NULL DEFAULT 'Pending',
  `remarks` varchar(255) DEFAULT NULL,
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `scholarship_awards`
--

CREATE TABLE `scholarship_awards` (
  `award_id` int(11) NOT NULL,
  `application_id` int(11) NOT NULL,
  `award_start_date` date DEFAULT NULL,
  `award_end_date` date DEFAULT NULL,
  `award_status` enum('Active','For Renewal','Renewed','Completed','Discontinued') NOT NULL DEFAULT 'Active',
  `renewal_eligibility` enum('Pending','Eligible','Not Eligible','Not Applicable') NOT NULL DEFAULT 'Pending',
  `renewal_note` varchar(255) DEFAULT NULL,
  `renewal_checked_at` datetime DEFAULT NULL,
  `academic_performance_remarks` varchar(500) DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `scholarship_programs`
--

CREATE TABLE `scholarship_programs` (
  `program_id` int(11) NOT NULL,
  `provider_id` int(11) NOT NULL,
  `program_name` varchar(160) NOT NULL,
  `description` text DEFAULT NULL,
  `eligibility_criteria` text DEFAULT NULL,
  `eligible_grades` varchar(120) DEFAULT NULL,
  `min_general_average` decimal(5,2) DEFAULT NULL,
  `requires_4ps` tinyint(1) NOT NULL DEFAULT 0,
  `renewal_min_average` decimal(5,2) DEFAULT NULL,
  `required_documents` text DEFAULT NULL,
  `benefits` text DEFAULT NULL,
  `available_slots` smallint(5) UNSIGNED DEFAULT NULL,
  `application_start` date DEFAULT NULL,
  `application_deadline` date DEFAULT NULL,
  `application_method` enum('School Managed','External Provider') NOT NULL DEFAULT 'School Managed',
  `external_application_url` varchar(255) DEFAULT NULL,
  `program_status` enum('Draft','Published','Closed','Archived') NOT NULL DEFAULT 'Draft',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `scholarship_programs`
--

INSERT INTO `scholarship_programs` (`program_id`, `provider_id`, `program_name`, `description`, `eligibility_criteria`, `eligible_grades`, `min_general_average`, `requires_4ps`, `renewal_min_average`, `required_documents`, `benefits`, `available_slots`, `application_start`, `application_deadline`, `application_method`, `external_application_url`, `program_status`, `created_by`, `created_at`) VALUES
(1, 1, 'Angat Buhay Scholarship', NULL, NULL, NULL, 85.00, 0, 85.00, 'PSA Birth Certificate\nCopy of Report Card', '5,000 pesos allowance per term', 10, '2026-12-10', '2026-12-29', 'School Managed', NULL, 'Published', 15, '2026-12-09 14:33:22');

-- --------------------------------------------------------

--
-- Table structure for table `scholarship_providers`
--

CREATE TABLE `scholarship_providers` (
  `provider_id` int(11) NOT NULL,
  `provider_name` varchar(180) NOT NULL,
  `provider_type` varchar(80) DEFAULT NULL,
  `contact_person` varchar(120) DEFAULT NULL,
  `contact_number` varchar(30) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `website_url` varchar(255) DEFAULT NULL,
  `provider_status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `scholarship_providers`
--

INSERT INTO `scholarship_providers` (`provider_id`, `provider_name`, `provider_type`, `contact_person`, `contact_number`, `email`, `website_url`, `provider_status`, `created_by`, `created_at`) VALUES
(1, 'Angat Buhay', 'NGO', 'Lanie Reyes', '0958745816', 'angatbuhayreyes@gmail.com', NULL, 'Active', 15, '2026-12-09 14:03:56');

-- --------------------------------------------------------

--
-- Table structure for table `school_years`
--

CREATE TABLE `school_years` (
  `school_year_id` int(11) NOT NULL,
  `school_year_name` varchar(20) NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `year_status` enum('Upcoming','Current','Completed') NOT NULL DEFAULT 'Upcoming',
  `closed_at` datetime DEFAULT NULL,
  `closed_by` int(11) DEFAULT NULL,
  `open_grading_term` tinyint(3) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `school_years`
--

INSERT INTO `school_years` (`school_year_id`, `school_year_name`, `start_date`, `end_date`, `year_status`, `closed_at`, `closed_by`, `open_grading_term`) VALUES
(1, '2027-2028', '2027-06-07', '2028-05-08', 'Current', NULL, NULL, 0);

-- --------------------------------------------------------

--
-- Table structure for table `section_subjects`
--

CREATE TABLE `section_subjects` (
  `section_subject_id` int(11) NOT NULL,
  `section_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `schedule_days` varchar(40) DEFAULT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `room` varchar(40) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `section_subjects`
--

INSERT INTO `section_subjects` (`section_subject_id`, `section_id`, `subject_id`, `teacher_id`, `schedule_days`, `start_time`, `end_time`, `room`) VALUES
(1, 1, 17, 5, 'M,T,W', '07:30:00', '08:30:00', NULL),
(2, 1, 9, 4, 'M,T', '08:30:00', '09:30:00', NULL),
(3, 1, 21, 3, 'M,T,W,Th', '09:45:00', '10:45:00', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `section_transfer_grade_history`
--

CREATE TABLE `section_transfer_grade_history` (
  `history_id` int(11) NOT NULL,
  `transfer_id` int(11) NOT NULL,
  `grade_id` int(11) NOT NULL,
  `from_section_subject_id` int(11) NOT NULL,
  `to_section_subject_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `section_transfer_history`
--

CREATE TABLE `section_transfer_history` (
  `transfer_id` int(11) NOT NULL,
  `enrollment_id` int(11) NOT NULL,
  `from_section_id` int(11) NOT NULL,
  `to_section_id` int(11) NOT NULL,
  `reason` varchar(500) NOT NULL,
  `transferred_by` int(11) DEFAULT NULL,
  `transferred_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff_profiles`
--

CREATE TABLE `staff_profiles` (
  `user_id` int(11) NOT NULL,
  `employee_number` varchar(30) NOT NULL,
  `first_name` varchar(60) NOT NULL,
  `middle_name` varchar(60) DEFAULT NULL,
  `last_name` varchar(60) NOT NULL,
  `house_no` varchar(60) DEFAULT NULL,
  `street_sitio` varchar(120) DEFAULT NULL,
  `barangay` varchar(120) DEFAULT NULL,
  `municipality` varchar(120) DEFAULT NULL,
  `province` varchar(120) DEFAULT NULL,
  `zip_code` varchar(4) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `contact_number` varchar(20) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `emergency_contact_name` varchar(120) DEFAULT NULL,
  `emergency_contact_relationship` varchar(60) DEFAULT NULL,
  `emergency_contact_number` varchar(20) DEFAULT NULL,
  `employment_status` enum('Active','Inactive','Resigned') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `staff_profiles`
--

INSERT INTO `staff_profiles` (`user_id`, `employee_number`, `first_name`, `middle_name`, `last_name`, `house_no`, `street_sitio`, `barangay`, `municipality`, `province`, `zip_code`, `address`, `contact_number`, `email`, `emergency_contact_name`, `emergency_contact_relationship`, `emergency_contact_number`, `employment_status`, `created_at`) VALUES
(1, 'ADMIN-01', 'Alex', NULL, 'Rivera', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Active', '2026-11-20 02:17:14'),
(7, '123456789', 'Maria', 'Santos', 'Gomez', NULL, NULL, NULL, NULL, NULL, NULL, 'Crystal Cave', '123456', 'mariagomez@gmail.com', NULL, NULL, NULL, 'Active', '2026-12-08 09:25:26'),
(8, '987654321', 'Grace', 'Lopez', 'Garcia', NULL, NULL, NULL, NULL, NULL, NULL, 'Monticello Rd, Lower West', '0922156384', 'gracegarcia@gmail.com', NULL, NULL, NULL, 'Active', '2026-12-08 09:29:15'),
(9, '112233445566', 'Evelyn', 'Munoz', 'Reyes', NULL, NULL, NULL, NULL, NULL, NULL, '555 Beckel, La Trinidad', '098754261458', 'ereyes@gmail.com', NULL, NULL, NULL, 'Active', '2026-12-08 12:00:25'),
(11, '77889944522', 'Paula', 'Hernandez', 'Bautista', NULL, NULL, NULL, NULL, NULL, NULL, '11 Beckel, La Trinidad', '09564821475', 'pbautista@gmail.com', NULL, NULL, NULL, 'Active', '2026-12-08 12:07:33'),
(12, '2233554466', 'Andy', 'Miranda', 'Cruz', NULL, NULL, NULL, NULL, NULL, NULL, '254 Beckel, La Trinidad', '09874563221', 'acruz@gmail.com', NULL, NULL, NULL, 'Active', '2026-12-08 12:17:19'),
(14, '22554477881', 'Hydi', 'Santos', 'Toyeng', '78', 'Sitio Street', 'Beckel', 'La Trinidad', 'Benguet', '2156', '78, Sitio Street, Beckel, La Trinidad, Benguet 2156', '09578456628', 'htoyeng@gmail.com', 'Mina Toyeng', 'Mother', '095478521454', 'Active', '2026-12-09 11:21:36'),
(15, '22448751847', 'Linda', 'Basta', 'Manga', '65', 'KM 6', 'Ambiong', 'La Trinidad', 'Benguet', '2145', '65, KM 6, Ambiong, La Trinidad, Benguet 2145', '09854785524', 'lmanga@gmail.com', 'Noel Manga', 'Spouse', '09532145878', 'Active', '2026-12-09 13:52:09');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `student_lrn` varchar(15) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `psa_birth_certificate_no` varchar(40) DEFAULT NULL,
  `last_name` varchar(60) NOT NULL,
  `first_name` varchar(60) NOT NULL,
  `middle_name` varchar(60) DEFAULT NULL,
  `extension_name` varchar(15) DEFAULT NULL,
  `birth_date` date NOT NULL,
  `sex` enum('Male','Female') NOT NULL,
  `place_of_birth` varchar(120) DEFAULT NULL,
  `religion` varchar(80) DEFAULT NULL,
  `mother_tongue` varchar(80) DEFAULT NULL,
  `is_ip_member` tinyint(1) NOT NULL DEFAULT 0,
  `is_4ps_beneficiary` tinyint(1) NOT NULL DEFAULT 0,
  `current_house_no` varchar(80) DEFAULT NULL,
  `current_street_sitio` varchar(120) DEFAULT NULL,
  `current_barangay` varchar(100) DEFAULT NULL,
  `current_municipality` varchar(100) DEFAULT NULL,
  `current_province` varchar(100) DEFAULT NULL,
  `current_country` varchar(80) DEFAULT 'Philippines',
  `current_zip_code` varchar(10) DEFAULT NULL,
  `permanent_same_as_current` tinyint(1) NOT NULL DEFAULT 1,
  `permanent_house_no` varchar(80) DEFAULT NULL,
  `permanent_street_sitio` varchar(120) DEFAULT NULL,
  `permanent_barangay` varchar(100) DEFAULT NULL,
  `permanent_municipality` varchar(100) DEFAULT NULL,
  `permanent_province` varchar(100) DEFAULT NULL,
  `permanent_country` varchar(80) DEFAULT NULL,
  `permanent_zip_code` varchar(10) DEFAULT NULL,
  `father_last_name` varchar(60) DEFAULT NULL,
  `father_first_name` varchar(60) DEFAULT NULL,
  `father_middle_name` varchar(60) DEFAULT NULL,
  `father_contact_number` varchar(20) DEFAULT NULL,
  `mother_maiden_last_name` varchar(60) DEFAULT NULL,
  `mother_maiden_first_name` varchar(60) DEFAULT NULL,
  `mother_maiden_middle_name` varchar(60) DEFAULT NULL,
  `mother_contact_number` varchar(20) DEFAULT NULL,
  `guardian_last_name` varchar(60) DEFAULT NULL,
  `guardian_first_name` varchar(60) DEFAULT NULL,
  `guardian_middle_name` varchar(60) DEFAULT NULL,
  `guardian_contact_number` varchar(20) DEFAULT NULL,
  `student_email` varchar(120) DEFAULT NULL,
  `student_contact_number` varchar(20) DEFAULT NULL,
  `parent_guardian_name` varchar(160) DEFAULT NULL,
  `parent_guardian_relationship` varchar(80) DEFAULT NULL,
  `parent_guardian_contact` varchar(20) DEFAULT NULL,
  `parent_guardian_email` varchar(120) DEFAULT NULL,
  `previous_school` varchar(180) DEFAULT NULL,
  `last_grade_completed` varchar(30) DEFAULT NULL,
  `last_school_year_attended` varchar(20) DEFAULT NULL,
  `health_conditions` varchar(500) DEFAULT NULL,
  `allergies` varchar(500) DEFAULT NULL,
  `current_medications` varchar(500) DEFAULT NULL,
  `special_medical_concerns` varchar(500) DEFAULT NULL,
  `emergency_contact_name` varchar(120) DEFAULT NULL,
  `emergency_contact_relationship` varchar(60) DEFAULT NULL,
  `emergency_contact_number` varchar(20) DEFAULT NULL,
  `student_status` enum('Active','Transferred','Dropped','Graduated','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`student_lrn`, `user_id`, `psa_birth_certificate_no`, `last_name`, `first_name`, `middle_name`, `extension_name`, `birth_date`, `sex`, `place_of_birth`, `religion`, `mother_tongue`, `is_ip_member`, `is_4ps_beneficiary`, `current_house_no`, `current_street_sitio`, `current_barangay`, `current_municipality`, `current_province`, `current_country`, `current_zip_code`, `permanent_same_as_current`, `permanent_house_no`, `permanent_street_sitio`, `permanent_barangay`, `permanent_municipality`, `permanent_province`, `permanent_country`, `permanent_zip_code`, `father_last_name`, `father_first_name`, `father_middle_name`, `father_contact_number`, `mother_maiden_last_name`, `mother_maiden_first_name`, `mother_maiden_middle_name`, `mother_contact_number`, `guardian_last_name`, `guardian_first_name`, `guardian_middle_name`, `guardian_contact_number`, `student_email`, `student_contact_number`, `parent_guardian_name`, `parent_guardian_relationship`, `parent_guardian_contact`, `parent_guardian_email`, `previous_school`, `last_grade_completed`, `last_school_year_attended`, `health_conditions`, `allergies`, `current_medications`, `special_medical_concerns`, `emergency_contact_name`, `emergency_contact_relationship`, `emergency_contact_number`, `student_status`, `created_at`, `updated_at`) VALUES
('202612345676', NULL, '11001-20035011-1', 'Fernandez', 'Alana', 'Munoz', NULL, '2013-06-11', 'Female', 'La Trinidad', 'Roman Catholic', 'Filipino', 0, 1, '57', 'Sitio Street', 'Beckel', 'La Trinidad', 'Benguet', 'Philippines', '2156', 1, '57', 'Sitio Street', 'Beckel', 'La Trinidad', 'Benguet', NULL, '2156', 'Fernandez', 'Manuel', 'Garcia', '09875412658', 'Fernandez', 'Miriam', 'Munoz', '09754824581', NULL, NULL, NULL, NULL, 'afernandez@gmail.com', '09875624585', 'Manuel Garcia Fernandez', 'Father', '09875412658', 'mfernandez@yahoo.com', 'Eastern La Trinidad National High School', 'Grade 10', '2025', NULL, NULL, NULL, NULL, 'Manuel Garcia Fernandez', 'Father', '09875412658', 'Active', '2026-12-09 12:13:49', '2026-12-09 12:13:49'),
('202612345677', 13, '11001-20035011-2', 'Lopez', 'Nadine', 'Paguia', NULL, '2013-06-08', 'Female', 'Baguio City', 'Roman Catholic', 'Ilocano', 0, 0, '5568', 'Sitio Street', 'Beckel', 'La Trinidad', 'Benguet', 'Philippines', '2156', 1, '5568', 'Sitio Street', 'Beckel', 'La Trinidad', 'Benguet', NULL, '2156', 'Lopez', 'Juan', 'Garcia', '09785448425', 'Lopez', 'Maria', 'Santos', '09568487958', NULL, NULL, NULL, NULL, 'nlustre@gmail.com', '09584251447', 'Maria Santos Lopez', 'Mother', '09568487958', 'mariasantos@yahoo.com', 'La Tri Elementary School', 'Grade 6', '2025', NULL, NULL, NULL, NULL, 'Maria Santos Lopez', 'Mother', '09568487958', 'Active', '2026-12-08 13:00:49', '2026-12-08 13:03:12'),
('202612345678', 10, '11001-20035011-3', 'Lopez', 'John', 'Santos', NULL, '2009-02-10', 'Male', 'La Trinidad', 'Roman Catholic', 'Ilocano', 0, 1, '12345', 'Sitio Street', 'Beckel', 'La Trinidad', 'Benguet', 'Philippines', '2156', 1, '12345', 'Sitio Street', 'Beckel', 'La Trinidad', 'Benguet', NULL, '2156', 'Lopez', 'Juan', 'Garcia', '09785448425', 'Lopez', 'Maria', 'Santos', '09568487958', NULL, NULL, NULL, NULL, 'jlopez@gmail.com', '09445816211', 'Maria Santos Lopez', 'Mother', '09568487958', 'mariasantos@yahoo.com', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Maria Santos Lopez', 'Mother', '09568487958', 'Active', '2026-12-08 12:01:30', '2026-12-08 12:05:44');

-- --------------------------------------------------------

--
-- Table structure for table `student_electives`
--

CREATE TABLE `student_electives` (
  `enrollment_id` int(11) NOT NULL,
  `section_subject_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_files`
--

CREATE TABLE `student_files` (
  `file_id` int(11) NOT NULL,
  `student_lrn` varchar(15) NOT NULL,
  `document_name` varchar(120) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `verification_status` enum('Pending','Accepted','Rejected') NOT NULL DEFAULT 'Pending',
  `remarks` varchar(255) DEFAULT NULL,
  `uploaded_by` int(11) DEFAULT NULL,
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `student_files`
--

INSERT INTO `student_files` (`file_id`, `student_lrn`, `document_name`, `file_path`, `verification_status`, `remarks`, `uploaded_by`, `verified_by`, `verified_at`, `uploaded_at`) VALUES
(1, '202612345678', 'PSA Birth Certificate', 'storage/student_documents/202612345678/01ad98364fc46cf9f28f9614b11060ce.png', 'Pending', NULL, NULL, NULL, NULL, '2026-12-08 11:58:41'),
(2, '202612345678', 'SF9 / Report Card', 'storage/student_documents/202612345678/be815f5af320dcc6c4e0f3d6f365a9d0.png', 'Pending', NULL, NULL, NULL, NULL, '2026-12-08 11:58:41'),
(3, '202612345677', 'PSA Birth Certificate', 'storage/student_documents/202612345677/a364dec77d4ba44f30fec8ddc1f5bb17.png', 'Pending', NULL, NULL, NULL, NULL, '2026-12-08 13:00:32'),
(4, '202612345677', 'SF9 / Report Card', 'storage/student_documents/202612345677/b298839f52f7b8e343e6251ec11c5fad.png', 'Pending', NULL, NULL, NULL, NULL, '2026-12-08 13:00:32'),
(5, '202612345676', 'PSA Birth Certificate', 'storage/student_documents/202612345676/3284d248ee9c6561832438af97ebc971.png', 'Pending', NULL, NULL, NULL, NULL, '2026-12-09 12:13:32'),
(6, '202612345676', 'SF9 / Report Card', 'storage/student_documents/202612345676/20b06498b3be0f9c6987a03ea2f5a635.png', 'Pending', NULL, NULL, NULL, NULL, '2026-12-09 12:13:32');

-- --------------------------------------------------------

--
-- Table structure for table `student_registration_applications`
--

CREATE TABLE `student_registration_applications` (
  `application_id` int(11) NOT NULL,
  `student_lrn` varchar(15) NOT NULL,
  `enrollment_category` enum('Incoming','Returning','Transferee','Balik-Aral') NOT NULL,
  `application_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`application_data`)),
  `application_status` enum('For Verification','Approved','Rejected') NOT NULL DEFAULT 'For Verification',
  `registrar_notes` varchar(500) DEFAULT NULL,
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `student_registration_applications`
--

INSERT INTO `student_registration_applications` (`application_id`, `student_lrn`, `enrollment_category`, `application_data`, `application_status`, `registrar_notes`, `submitted_at`, `reviewed_by`, `reviewed_at`) VALUES
(1, '202612345678', 'Incoming', '{\"psa_birth_certificate_no\":\"11001-20035011-3\",\"first_name\":\"John\",\"middle_name\":\"Santos\",\"last_name\":\"Lopez\",\"extension_name\":\"\",\"birth_date\":\"2009-02-10\",\"sex\":\"Male\",\"place_of_birth\":\"La Trinidad\",\"religion\":\"Roman Catholic\",\"mother_tongue\":\"Ilocano\",\"is_ip_member\":\"\",\"is_4ps_beneficiary\":\"1\",\"student_email\":\"jlopez@gmail.com\",\"student_contact_number\":\"09445816211\",\"current_house_no\":\"12345\",\"current_street_sitio\":\"Sitio Street\",\"current_barangay\":\"Beckel\",\"current_municipality\":\"La Trinidad\",\"current_province\":\"Benguet\",\"current_zip_code\":\"2156\",\"permanent_same_as_current\":\"1\",\"permanent_house_no\":\"12345\",\"permanent_street_sitio\":\"Sitio Street\",\"permanent_barangay\":\"Beckel\",\"permanent_municipality\":\"La Trinidad\",\"permanent_province\":\"Benguet\",\"permanent_zip_code\":\"2156\",\"father_first_name\":\"Juan\",\"father_middle_name\":\"Garcia\",\"father_last_name\":\"Lopez\",\"father_contact_number\":\"09785448425\",\"mother_maiden_first_name\":\"Maria\",\"mother_maiden_middle_name\":\"Santos\",\"mother_maiden_last_name\":\"Lopez\",\"mother_contact_number\":\"09568487958\",\"guardian_first_name\":\"\",\"guardian_middle_name\":\"\",\"guardian_last_name\":\"\",\"guardian_contact_number\":\"\",\"guardian_relationship\":\"\",\"parent_email\":\"mariasantos@yahoo.com\",\"medical_conditions\":\"\",\"current_medications\":\"\",\"special_medical_concerns\":\"\",\"emergency_contact_name\":\"Maria Santos Lopez\",\"emergency_contact_relationship\":\"Mother\",\"emergency_contact_number\":\"09568487958\",\"previous_school\":\"\",\"last_grade_completed\":\"\",\"last_school_year_attended\":\"\",\"primary_contact\":\"Mother\",\"parent_name\":\"Maria Santos Lopez\",\"parent_relationship\":\"Mother\",\"parent_contact\":\"09568487958\",\"distance_learning\":[\"Blended \\/ Combination\"],\"certified\":1,\"privacy_consent\":1,\"privacy_consent_signed_by\":\"John Lopez\",\"privacy_consent_signer_role\":\"Student\",\"privacy_consent_signed_at\":\"2026-12-08 19:58:41\",\"guidance_interview_required\":1}', 'Approved', '', '2026-12-08 11:58:41', 9, '2026-12-08 20:01:30'),
(2, '202612345677', 'Incoming', '{\"psa_birth_certificate_no\":\"11001-20035011-2\",\"first_name\":\"Nadine\",\"middle_name\":\"Paguia\",\"last_name\":\"Lopez\",\"extension_name\":\"\",\"birth_date\":\"2013-06-08\",\"sex\":\"Female\",\"place_of_birth\":\"Baguio City\",\"religion\":\"Roman Catholic\",\"mother_tongue\":\"Ilocano\",\"is_ip_member\":\"\",\"is_4ps_beneficiary\":\"\",\"student_email\":\"nlustre@gmail.com\",\"student_contact_number\":\"09584251447\",\"current_house_no\":\"5568\",\"current_street_sitio\":\"Sitio Street\",\"current_barangay\":\"Beckel\",\"current_municipality\":\"La Trinidad\",\"current_province\":\"Benguet\",\"current_zip_code\":\"2156\",\"permanent_same_as_current\":\"1\",\"permanent_house_no\":\"5568\",\"permanent_street_sitio\":\"Sitio Street\",\"permanent_barangay\":\"Beckel\",\"permanent_municipality\":\"La Trinidad\",\"permanent_province\":\"Benguet\",\"permanent_zip_code\":\"2156\",\"father_first_name\":\"Juan\",\"father_middle_name\":\"Garcia\",\"father_last_name\":\"Lopez\",\"father_contact_number\":\"09785448425\",\"mother_maiden_first_name\":\"Maria\",\"mother_maiden_middle_name\":\"Santos\",\"mother_maiden_last_name\":\"Lopez\",\"mother_contact_number\":\"09568487958\",\"guardian_first_name\":\"\",\"guardian_middle_name\":\"\",\"guardian_last_name\":\"\",\"guardian_contact_number\":\"\",\"guardian_relationship\":\"\",\"parent_email\":\"mariasantos@yahoo.com\",\"medical_conditions\":\"\",\"current_medications\":\"\",\"special_medical_concerns\":\"\",\"emergency_contact_name\":\"Maria Santos Lopez\",\"emergency_contact_relationship\":\"Mother\",\"emergency_contact_number\":\"09568487958\",\"previous_school\":\"La Tri Elementary School\",\"last_grade_completed\":\"Grade 6\",\"last_school_year_attended\":\"2025\",\"primary_contact\":\"Mother\",\"parent_name\":\"Maria Santos Lopez\",\"parent_relationship\":\"Mother\",\"parent_contact\":\"09568487958\",\"distance_learning\":[\"Blended \\/ Combination\"],\"certified\":1,\"privacy_consent\":1,\"privacy_consent_signed_by\":\"Maria Lopez\",\"privacy_consent_signer_role\":\"Parent\",\"privacy_consent_signed_at\":\"2026-12-08 21:00:32\",\"guidance_interview_required\":1}', 'Approved', '', '2026-12-08 13:00:32', 9, '2026-12-08 21:00:49'),
(3, '202612345676', 'Returning', '{\"psa_birth_certificate_no\":\"11001-20035011-1\",\"first_name\":\"Alana\",\"middle_name\":\"Munoz\",\"last_name\":\"Fernandez\",\"extension_name\":\"\",\"birth_date\":\"2013-06-11\",\"sex\":\"Female\",\"place_of_birth\":\"La Trinidad\",\"religion\":\"Roman Catholic\",\"mother_tongue\":\"Filipino\",\"is_ip_member\":\"\",\"is_4ps_beneficiary\":\"1\",\"student_email\":\"afernandez@gmail.com\",\"student_contact_number\":\"09875624585\",\"current_house_no\":\"57\",\"current_street_sitio\":\"Sitio Street\",\"current_barangay\":\"Beckel\",\"current_municipality\":\"La Trinidad\",\"current_province\":\"Benguet\",\"current_zip_code\":\"2156\",\"permanent_same_as_current\":\"1\",\"permanent_house_no\":\"57\",\"permanent_street_sitio\":\"Sitio Street\",\"permanent_barangay\":\"Beckel\",\"permanent_municipality\":\"La Trinidad\",\"permanent_province\":\"Benguet\",\"permanent_zip_code\":\"2156\",\"father_first_name\":\"Manuel\",\"father_middle_name\":\"Garcia\",\"father_last_name\":\"Fernandez\",\"father_contact_number\":\"09875412658\",\"mother_maiden_first_name\":\"Miriam\",\"mother_maiden_middle_name\":\"Munoz\",\"mother_maiden_last_name\":\"Fernandez\",\"mother_contact_number\":\"09754824581\",\"guardian_first_name\":\"\",\"guardian_middle_name\":\"\",\"guardian_last_name\":\"\",\"guardian_contact_number\":\"\",\"guardian_relationship\":\"\",\"parent_email\":\"mfernandez@yahoo.com\",\"medical_conditions\":\"\",\"current_medications\":\"\",\"special_medical_concerns\":\"\",\"emergency_contact_name\":\"Manuel Garcia Fernandez\",\"emergency_contact_relationship\":\"Father\",\"emergency_contact_number\":\"09875412658\",\"previous_school\":\"Eastern La Trinidad National High School\",\"last_grade_completed\":\"Grade 10\",\"last_school_year_attended\":\"2025\",\"primary_contact\":\"Father\",\"parent_name\":\"Manuel Garcia Fernandez\",\"parent_relationship\":\"Father\",\"parent_contact\":\"09875412658\",\"distance_learning\":[\"Blended \\/ Combination\"],\"certified\":1,\"privacy_consent\":1,\"privacy_consent_signed_by\":\"Alana Fernandez\",\"privacy_consent_signer_role\":\"Student\",\"privacy_consent_signed_at\":\"2026-12-09 20:13:32\",\"guidance_interview_required\":0}', 'Approved', '', '2026-12-09 12:13:32', 9, '2026-12-09 20:13:49');

-- --------------------------------------------------------

--
-- Table structure for table `subjects`
--

CREATE TABLE `subjects` (
  `subject_id` int(11) NOT NULL,
  `subject_code` varchar(20) NOT NULL,
  `subject_name` varchar(120) NOT NULL,
  `grade_level` enum('Grade 7','Grade 8','Grade 9','Grade 10','Grade 11','Grade 12') NOT NULL,
  `subject_status` enum('Active','Inactive','Resigned') NOT NULL DEFAULT 'Active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `subjects`
--

INSERT INTO `subjects` (`subject_id`, `subject_code`, `subject_name`, `grade_level`, `subject_status`) VALUES
(1, 'ENG7', 'English 7', 'Grade 7', 'Active'),
(2, 'ENG8', 'English 8', 'Grade 8', 'Active'),
(3, 'ENG9', 'English 9', 'Grade 9', 'Active'),
(4, 'ENG10', 'English 10', 'Grade 10', 'Active'),
(5, 'FIL7', 'Filipino 7', 'Grade 7', 'Active'),
(6, 'FIL8', 'Filipino 8', 'Grade 8', 'Active'),
(7, 'FIL9', 'Filipino 9', 'Grade 9', 'Active'),
(8, 'FIL10', 'Filipino 10', 'Grade 10', 'Active'),
(9, 'MATH7', 'Mathematics 7', 'Grade 7', 'Active'),
(10, 'MATH8', 'Mathematics 8', 'Grade 8', 'Active'),
(11, 'MATH9', 'Mathematics 9', 'Grade 9', 'Active'),
(12, 'MATH10', 'Mathematics 10', 'Grade 10', 'Active'),
(13, 'SCI7', 'Science 7', 'Grade 7', 'Active'),
(14, 'SCI8', 'Science 8', 'Grade 8', 'Active'),
(15, 'SCI9', 'Science 9', 'Grade 9', 'Active'),
(16, 'SCI10', 'Science 10', 'Grade 10', 'Active'),
(17, 'AP7', 'Araling Panlipunan 7', 'Grade 7', 'Active'),
(18, 'AP8', 'Araling Panlipunan 8', 'Grade 8', 'Active'),
(19, 'AP9', 'Araling Panlipunan 9', 'Grade 9', 'Active'),
(20, 'AP10', 'Araling Panlipunan 10', 'Grade 10', 'Active'),
(21, 'VE7', 'Values Education 7', 'Grade 7', 'Active'),
(22, 'VE8', 'Values Education 8', 'Grade 8', 'Active'),
(23, 'VE9', 'Values Education 9', 'Grade 9', 'Active'),
(24, 'VE10', 'Values Education 10', 'Grade 10', 'Active'),
(25, 'TLE7', 'TLE 7', 'Grade 7', 'Active'),
(26, 'TLE8', 'TLE 8', 'Grade 8', 'Active'),
(27, 'TLE9', 'TLE 9', 'Grade 9', 'Active'),
(28, 'TLE10', 'TLE 10', 'Grade 10', 'Active'),
(29, 'MAPEH7', 'MAPEH 7', 'Grade 7', 'Active'),
(30, 'MAPEH8', 'MAPEH 8', 'Grade 8', 'Active'),
(31, 'MAPEH9', 'MAPEH 9', 'Grade 9', 'Active'),
(32, 'MAPEH10', 'MAPEH 10', 'Grade 10', 'Active');

-- --------------------------------------------------------

--
-- Table structure for table `subject_elective_clusters`
--

CREATE TABLE `subject_elective_clusters` (
  `subject_id` int(11) NOT NULL,
  `cluster_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `teachers`
--

CREATE TABLE `teachers` (
  `teacher_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `employee_number` varchar(30) NOT NULL,
  `first_name` varchar(60) NOT NULL,
  `middle_name` varchar(60) DEFAULT NULL,
  `last_name` varchar(60) NOT NULL,
  `contact_number` varchar(20) DEFAULT NULL,
  `email` varchar(120) DEFAULT NULL,
  `employment_status` enum('Active','Inactive','Resigned') NOT NULL DEFAULT 'Active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `teachers`
--

INSERT INTO `teachers` (`teacher_id`, `user_id`, `employee_number`, `first_name`, `middle_name`, `last_name`, `contact_number`, `email`, `employment_status`) VALUES
(3, 7, '123456789', 'Maria', 'Santos', 'Gomez', '123456', 'mariagomez@gmail.com', 'Active'),
(4, 8, '987654321', 'Grace', 'Lopez', 'Garcia', '0922156384', 'gracegarcia@gmail.com', 'Active'),
(5, 11, '77889944522', 'Paula', 'Hernandez', 'Bautista', '09564821475', 'pbautista@gmail.com', 'Active'),
(6, 14, '22554477881', 'Hydi', 'Santos', 'Toyeng', '09578456628', 'htoyeng@gmail.com', 'Active');

-- --------------------------------------------------------

--
-- Table structure for table `teacher_subjects`
--

CREATE TABLE `teacher_subjects` (
  `teacher_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `assigned_by` int(11) DEFAULT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `teacher_subjects`
--

INSERT INTO `teacher_subjects` (`teacher_id`, `subject_id`, `assigned_by`, `assigned_at`) VALUES
(3, 21, 1, '2026-12-08 13:02:02'),
(3, 25, 1, '2026-12-08 13:02:02'),
(4, 1, 1, '2026-12-08 13:01:54'),
(4, 9, 1, '2026-12-08 13:01:54'),
(4, 29, 1, '2026-12-08 13:01:54'),
(5, 9, 1, '2026-12-08 13:01:30'),
(5, 17, 1, '2026-12-08 13:01:30');

-- --------------------------------------------------------

--
-- Table structure for table `tle_components`
--

CREATE TABLE `tle_components` (
  `component_id` int(11) NOT NULL,
  `component_name` varchar(120) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tle_groups`
--

CREATE TABLE `tle_groups` (
  `group_id` int(11) NOT NULL,
  `section_id` int(11) NOT NULL,
  `group_name` varchar(60) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tle_group_members`
--

CREATE TABLE `tle_group_members` (
  `enrollment_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tle_group_rotations`
--

CREATE TABLE `tle_group_rotations` (
  `rotation_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `term_no` tinyint(3) UNSIGNED NOT NULL,
  `component_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tle_term_grades`
--

CREATE TABLE `tle_term_grades` (
  `enrollment_id` int(11) NOT NULL,
  `rotation_id` int(11) NOT NULL,
  `grade_value` decimal(5,2) DEFAULT NULL,
  `encoded_by` int(11) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('System Administrator','School Head','School Registrar','Administrative Officer','Administrative Assistant','Subject Teacher','Teacher Adviser','Guidance Counselor','Clinic Personnel','Scholarship Coordinator','Student') NOT NULL,
  `account_status` enum('Active','Inactive','Locked','Alumni') NOT NULL DEFAULT 'Active',
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `credentials_issued_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `username`, `password_hash`, `role`, `account_status`, `must_change_password`, `credentials_issued_at`, `created_by`, `created_at`) VALUES
(1, 'demo_admin', '$2y$10$O78E54grBtQXFZ8SvqVYVORKJbM2DXQQe4XYoC6SBvJ5FcUA72Ray', 'System Administrator', 'Active', 0, '2026-12-08 14:34:47', NULL, '2026-12-08 06:34:47'),
(7, 'demo_teacher1', '$2y$10$hwWAWT2D7.VMHOUKtbuv2OUs56fTJ9bD9hMpJryf.6lBHfPiQE3li', 'Subject Teacher', 'Active', 0, '2026-12-08 17:25:26', 1, '2026-12-08 09:25:26'),
(8, 'demo_adviser1', '$2y$10$K4Qm2VS9HsQ45GiTEaLtw.96isnCnsmXlHrhpRQCQoTYh3FfwqMVm', 'Teacher Adviser', 'Active', 0, '2026-12-08 17:29:15', 1, '2026-12-08 09:29:15'),
(9, 'demo_registrar', '$2y$10$UcF.XNil7FrUeo2viOPgoOXVWtQcIgbXLbMEFmuIsgoOvphnHntji', 'School Registrar', 'Active', 0, '2026-12-08 20:00:25', 1, '2026-12-08 12:00:25'),
(10, '202612345678', '$2y$10$8NQUeofs2.O4pYl0u0yUMuGqHZHrDJ5ve8LcCRrx.3MTYaViooWFq', 'Student', 'Active', 1, '2026-12-08 20:05:44', 9, '2026-12-08 12:05:44'),
(11, 'demo_teacher2', '$2y$10$6TkayeJkGcXoyt5MZaVgLOp5mtXoFUukwDNcpV1lNxBBz1bpO2iiO', 'Teacher Adviser', 'Active', 0, '2026-12-08 20:07:33', 1, '2026-12-08 12:07:33'),
(12, 'demo_guidance', '$2y$10$fDyZf.tDH4QF5MJwAKnBkuIyR3HV5kuDbRf47/B43HXQgeNnkTjeu', 'Guidance Counselor', 'Active', 0, '2026-12-08 20:17:19', 1, '2026-12-08 12:17:19'),
(13, '202612345677', '$2y$10$N9DcsDYo1Bxy3/HYlJLEiOv4dJFCA/Jhj27lZ2JR.7dhdWxwr3srG', 'Student', 'Active', 0, '2026-12-09 20:54:32', 8, '2026-12-08 13:03:12'),
(14, 'demo_teacher3', '$2y$10$M0XtgabXJs/XV1NLpvqDkepBIl5H2CZ874D8K0rkUVXaaBOOiacGq', 'Subject Teacher', 'Active', 0, '2026-12-09 19:21:36', 1, '2026-12-09 11:21:36'),
(15, 'demo_scoordinator', '$2y$10$IA7OPqInHZ4zFO9QKH41Keq8H.PBfbRZsnRlQ6cFg71DyuXPZncMC', 'Scholarship Coordinator', 'Active', 0, '2026-12-09 21:52:09', 1, '2026-12-09 13:52:09');

-- --------------------------------------------------------

--
-- Table structure for table `user_notifications`
--

CREATE TABLE `user_notifications` (
  `notification_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(160) NOT NULL,
  `message` varchar(500) NOT NULL,
  `notification_type` enum('Announcement','Password Reset','System') NOT NULL DEFAULT 'System',
  `related_url` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `user_notifications`
--

INSERT INTO `user_notifications` (`notification_id`, `user_id`, `title`, `message`, `notification_type`, `related_url`, `is_read`, `created_at`) VALUES
(1, 13, 'You are officially enrolled', 'You are officially enrolled in Grade 7 – A for School Year 2027-2028.', 'System', '../shared/dashboard.php', 0, '2026-12-09 13:09:56'),
(2, 9, 'Guidance interview approved', 'Guidance approved Lopez, Nadine after the interview. The learner is now Officially Enrolled.', 'System', '../registrar/registrar_requirements.php?enrollment_id=2', 0, '2026-12-09 13:09:56');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`announcement_id`),
  ADD KEY `posted_by` (`posted_by`);

--
-- Indexes for table `assistance_distributions`
--
ALTER TABLE `assistance_distributions`
  ADD PRIMARY KEY (`distribution_id`),
  ADD KEY `idx_assistance_award` (`award_id`);

--
-- Indexes for table `class_sections`
--
ALTER TABLE `class_sections`
  ADD PRIMARY KEY (`section_id`),
  ADD UNIQUE KEY `uq_section_year_grade_name` (`school_year_id`,`grade_level`,`section_name`),
  ADD KEY `adviser_teacher_id` (`adviser_teacher_id`);

--
-- Indexes for table `class_time_slots`
--
ALTER TABLE `class_time_slots`
  ADD PRIMARY KEY (`slot_id`),
  ADD UNIQUE KEY `uq_class_time_slot` (`start_time`,`end_time`);

--
-- Indexes for table `elective_clusters`
--
ALTER TABLE `elective_clusters`
  ADD PRIMARY KEY (`cluster_id`),
  ADD UNIQUE KEY `uq_track_cluster` (`track`,`cluster_name`);

--
-- Indexes for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD PRIMARY KEY (`enrollment_id`),
  ADD UNIQUE KEY `uq_enrollment_student_year` (`student_lrn`,`school_year_id`),
  ADD KEY `section_id` (`section_id`),
  ADD KEY `processed_by` (`processed_by`),
  ADD KEY `guidance_assessed_by` (`guidance_assessed_by`),
  ADD KEY `guidance_approved_by` (`guidance_approved_by`),
  ADD KEY `idx_enrollments_year_grade` (`school_year_id`,`grade_level`),
  ADD KEY `idx_enrollments_status` (`enrollment_status`);

--
-- Indexes for table `enrollment_documents`
--
ALTER TABLE `enrollment_documents`
  ADD PRIMARY KEY (`enrollment_document_id`),
  ADD KEY `enrollment_id` (`enrollment_id`),
  ADD KEY `verified_by` (`verified_by`);

--
-- Indexes for table `grades`
--
ALTER TABLE `grades`
  ADD PRIMARY KEY (`grade_id`),
  ADD UNIQUE KEY `enrollment_id` (`enrollment_id`,`section_subject_id`,`grading_period`),
  ADD KEY `section_subject_id` (`section_subject_id`),
  ADD KEY `encoded_by` (`encoded_by`),
  ADD KEY `idx_grades_period` (`grading_period`);

--
-- Indexes for table `grade_correction_requests`
--
ALTER TABLE `grade_correction_requests`
  ADD PRIMARY KEY (`request_id`),
  ADD KEY `grade_id` (`grade_id`),
  ADD KEY `requested_by` (`requested_by`),
  ADD KEY `reviewed_by` (`reviewed_by`);

--
-- Indexes for table `grade_period_locks`
--
ALTER TABLE `grade_period_locks`
  ADD PRIMARY KEY (`lock_id`),
  ADD UNIQUE KEY `section_subject_id` (`section_subject_id`,`grading_period`),
  ADD KEY `locked_by` (`locked_by`);

--
-- Indexes for table `grading_schedules`
--
ALTER TABLE `grading_schedules`
  ADD PRIMARY KEY (`school_year_id`,`term`);

--
-- Indexes for table `grading_schedule_history`
--
ALTER TABLE `grading_schedule_history`
  ADD PRIMARY KEY (`history_id`);

--
-- Indexes for table `guidance_records`
--
ALTER TABLE `guidance_records`
  ADD PRIMARY KEY (`guide_id`),
  ADD KEY `enrollment_id` (`enrollment_id`),
  ADD KEY `assessed_by` (`assessed_by`);

--
-- Indexes for table `learner_movements`
--
ALTER TABLE `learner_movements`
  ADD PRIMARY KEY (`movement_id`),
  ADD KEY `idx_movement_date` (`movement_date`,`movement_type`),
  ADD KEY `idx_movement_enrollment` (`enrollment_id`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`attempt_id`),
  ADD KEY `idx_login_attempts_user` (`username`,`attempted_at`),
  ADD KEY `idx_login_attempts_ip` (`ip_address`,`attempted_at`);

--
-- Indexes for table `official_daily_attendance`
--
ALTER TABLE `official_daily_attendance`
  ADD PRIMARY KEY (`attendance_id`),
  ADD UNIQUE KEY `uq_official_enrollment_date` (`enrollment_id`,`attendance_date`),
  ADD KEY `idx_official_date` (`attendance_date`);

--
-- Indexes for table `password_reset_requests`
--
ALTER TABLE `password_reset_requests`
  ADD PRIMARY KEY (`request_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `reviewed_by` (`reviewed_by`),
  ADD KEY `idx_reset_status` (`request_status`,`requested_at`);

--
-- Indexes for table `reenrollment_requests`
--
ALTER TABLE `reenrollment_requests`
  ADD PRIMARY KEY (`request_id`),
  ADD UNIQUE KEY `uq_reenroll_student_year` (`student_lrn`,`school_year_id`),
  ADD KEY `idx_reenroll_year_status` (`school_year_id`,`request_status`);

--
-- Indexes for table `scholarship_applications`
--
ALTER TABLE `scholarship_applications`
  ADD PRIMARY KEY (`application_id`),
  ADD UNIQUE KEY `uq_scholarship_application` (`program_id`,`student_lrn`),
  ADD KEY `idx_scholarship_applications_lrn` (`student_lrn`);

--
-- Indexes for table `scholarship_application_documents`
--
ALTER TABLE `scholarship_application_documents`
  ADD PRIMARY KEY (`application_document_id`),
  ADD KEY `idx_scholarship_documents_application` (`application_id`);

--
-- Indexes for table `scholarship_awards`
--
ALTER TABLE `scholarship_awards`
  ADD PRIMARY KEY (`award_id`),
  ADD UNIQUE KEY `uq_scholarship_award_application` (`application_id`);

--
-- Indexes for table `scholarship_programs`
--
ALTER TABLE `scholarship_programs`
  ADD PRIMARY KEY (`program_id`),
  ADD KEY `idx_scholarship_programs_provider` (`provider_id`);

--
-- Indexes for table `scholarship_providers`
--
ALTER TABLE `scholarship_providers`
  ADD PRIMARY KEY (`provider_id`);

--
-- Indexes for table `school_years`
--
ALTER TABLE `school_years`
  ADD PRIMARY KEY (`school_year_id`),
  ADD UNIQUE KEY `school_year_name` (`school_year_name`);

--
-- Indexes for table `section_subjects`
--
ALTER TABLE `section_subjects`
  ADD PRIMARY KEY (`section_subject_id`),
  ADD UNIQUE KEY `uq_section_subject` (`section_id`,`subject_id`),
  ADD KEY `subject_id` (`subject_id`),
  ADD KEY `teacher_id` (`teacher_id`);

--
-- Indexes for table `section_transfer_grade_history`
--
ALTER TABLE `section_transfer_grade_history`
  ADD PRIMARY KEY (`history_id`),
  ADD KEY `idx_transfer_grade_transfer` (`transfer_id`),
  ADD KEY `fk_transfer_grade_grade` (`grade_id`);

--
-- Indexes for table `section_transfer_history`
--
ALTER TABLE `section_transfer_history`
  ADD PRIMARY KEY (`transfer_id`),
  ADD KEY `idx_transfer_enrollment` (`enrollment_id`),
  ADD KEY `fk_transfer_from_section` (`from_section_id`),
  ADD KEY `fk_transfer_to_section` (`to_section_id`),
  ADD KEY `fk_transfer_user` (`transferred_by`);

--
-- Indexes for table `staff_profiles`
--
ALTER TABLE `staff_profiles`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `employee_number` (`employee_number`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`student_lrn`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD KEY `idx_students_name` (`last_name`,`first_name`);

--
-- Indexes for table `student_electives`
--
ALTER TABLE `student_electives`
  ADD PRIMARY KEY (`enrollment_id`,`section_subject_id`),
  ADD KEY `section_subject_id` (`section_subject_id`);

--
-- Indexes for table `student_files`
--
ALTER TABLE `student_files`
  ADD PRIMARY KEY (`file_id`),
  ADD UNIQUE KEY `unique_student_document` (`student_lrn`,`document_name`),
  ADD KEY `idx_student_files_lrn` (`student_lrn`);

--
-- Indexes for table `student_registration_applications`
--
ALTER TABLE `student_registration_applications`
  ADD PRIMARY KEY (`application_id`),
  ADD KEY `idx_registration_lrn_status` (`student_lrn`,`application_status`),
  ADD KEY `idx_registration_status_date` (`application_status`,`submitted_at`),
  ADD KEY `reviewed_by` (`reviewed_by`);

--
-- Indexes for table `subjects`
--
ALTER TABLE `subjects`
  ADD PRIMARY KEY (`subject_id`),
  ADD UNIQUE KEY `subject_code` (`subject_code`);

--
-- Indexes for table `subject_elective_clusters`
--
ALTER TABLE `subject_elective_clusters`
  ADD PRIMARY KEY (`subject_id`,`cluster_id`),
  ADD KEY `cluster_id` (`cluster_id`);

--
-- Indexes for table `teachers`
--
ALTER TABLE `teachers`
  ADD PRIMARY KEY (`teacher_id`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD UNIQUE KEY `employee_number` (`employee_number`);

--
-- Indexes for table `teacher_subjects`
--
ALTER TABLE `teacher_subjects`
  ADD PRIMARY KEY (`teacher_id`,`subject_id`),
  ADD KEY `idx_teacher_subjects_subject` (`subject_id`);

--
-- Indexes for table `tle_components`
--
ALTER TABLE `tle_components`
  ADD PRIMARY KEY (`component_id`),
  ADD UNIQUE KEY `component_name` (`component_name`);

--
-- Indexes for table `tle_groups`
--
ALTER TABLE `tle_groups`
  ADD PRIMARY KEY (`group_id`),
  ADD UNIQUE KEY `uq_section_group` (`section_id`,`group_name`);

--
-- Indexes for table `tle_group_members`
--
ALTER TABLE `tle_group_members`
  ADD PRIMARY KEY (`enrollment_id`),
  ADD KEY `group_id` (`group_id`);

--
-- Indexes for table `tle_group_rotations`
--
ALTER TABLE `tle_group_rotations`
  ADD PRIMARY KEY (`rotation_id`),
  ADD UNIQUE KEY `uq_group_term` (`group_id`,`term_no`),
  ADD KEY `component_id` (`component_id`),
  ADD KEY `teacher_id` (`teacher_id`);

--
-- Indexes for table `tle_term_grades`
--
ALTER TABLE `tle_term_grades`
  ADD PRIMARY KEY (`enrollment_id`,`rotation_id`),
  ADD KEY `rotation_id` (`rotation_id`),
  ADD KEY `encoded_by` (`encoded_by`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `user_notifications`
--
ALTER TABLE `user_notifications`
  ADD PRIMARY KEY (`notification_id`),
  ADD KEY `idx_user_notifications` (`user_id`,`is_read`,`created_at`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `announcement_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `assistance_distributions`
--
ALTER TABLE `assistance_distributions`
  MODIFY `distribution_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `class_sections`
--
ALTER TABLE `class_sections`
  MODIFY `section_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `class_time_slots`
--
ALTER TABLE `class_time_slots`
  MODIFY `slot_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=33;

--
-- AUTO_INCREMENT for table `elective_clusters`
--
ALTER TABLE `elective_clusters`
  MODIFY `cluster_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `enrollments`
--
ALTER TABLE `enrollments`
  MODIFY `enrollment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `enrollment_documents`
--
ALTER TABLE `enrollment_documents`
  MODIFY `enrollment_document_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `grades`
--
ALTER TABLE `grades`
  MODIFY `grade_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `grade_correction_requests`
--
ALTER TABLE `grade_correction_requests`
  MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `grade_period_locks`
--
ALTER TABLE `grade_period_locks`
  MODIFY `lock_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `grading_schedule_history`
--
ALTER TABLE `grading_schedule_history`
  MODIFY `history_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `guidance_records`
--
ALTER TABLE `guidance_records`
  MODIFY `guide_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `learner_movements`
--
ALTER TABLE `learner_movements`
  MODIFY `movement_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `attempt_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `official_daily_attendance`
--
ALTER TABLE `official_daily_attendance`
  MODIFY `attendance_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `password_reset_requests`
--
ALTER TABLE `password_reset_requests`
  MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reenrollment_requests`
--
ALTER TABLE `reenrollment_requests`
  MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `scholarship_applications`
--
ALTER TABLE `scholarship_applications`
  MODIFY `application_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `scholarship_application_documents`
--
ALTER TABLE `scholarship_application_documents`
  MODIFY `application_document_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `scholarship_awards`
--
ALTER TABLE `scholarship_awards`
  MODIFY `award_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `scholarship_programs`
--
ALTER TABLE `scholarship_programs`
  MODIFY `program_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `scholarship_providers`
--
ALTER TABLE `scholarship_providers`
  MODIFY `provider_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `school_years`
--
ALTER TABLE `school_years`
  MODIFY `school_year_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `section_subjects`
--
ALTER TABLE `section_subjects`
  MODIFY `section_subject_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `section_transfer_grade_history`
--
ALTER TABLE `section_transfer_grade_history`
  MODIFY `history_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `section_transfer_history`
--
ALTER TABLE `section_transfer_history`
  MODIFY `transfer_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `student_files`
--
ALTER TABLE `student_files`
  MODIFY `file_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `student_registration_applications`
--
ALTER TABLE `student_registration_applications`
  MODIFY `application_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `subjects`
--
ALTER TABLE `subjects`
  MODIFY `subject_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=33;

--
-- AUTO_INCREMENT for table `teachers`
--
ALTER TABLE `teachers`
  MODIFY `teacher_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `tle_components`
--
ALTER TABLE `tle_components`
  MODIFY `component_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tle_groups`
--
ALTER TABLE `tle_groups`
  MODIFY `group_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tle_group_rotations`
--
ALTER TABLE `tle_group_rotations`
  MODIFY `rotation_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `user_notifications`
--
ALTER TABLE `user_notifications`
  MODIFY `notification_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `announcements`
--
ALTER TABLE `announcements`
  ADD CONSTRAINT `announcements_ibfk_1` FOREIGN KEY (`posted_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `assistance_distributions`
--
ALTER TABLE `assistance_distributions`
  ADD CONSTRAINT `fk_assistance_award` FOREIGN KEY (`award_id`) REFERENCES `scholarship_awards` (`award_id`);

--
-- Constraints for table `class_sections`
--
ALTER TABLE `class_sections`
  ADD CONSTRAINT `class_sections_ibfk_1` FOREIGN KEY (`school_year_id`) REFERENCES `school_years` (`school_year_id`),
  ADD CONSTRAINT `class_sections_ibfk_2` FOREIGN KEY (`adviser_teacher_id`) REFERENCES `teachers` (`teacher_id`) ON DELETE SET NULL;

--
-- Constraints for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD CONSTRAINT `enrollments_ibfk_1` FOREIGN KEY (`student_lrn`) REFERENCES `students` (`student_lrn`),
  ADD CONSTRAINT `enrollments_ibfk_2` FOREIGN KEY (`school_year_id`) REFERENCES `school_years` (`school_year_id`),
  ADD CONSTRAINT `enrollments_ibfk_3` FOREIGN KEY (`section_id`) REFERENCES `class_sections` (`section_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `enrollments_ibfk_4` FOREIGN KEY (`processed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `enrollments_ibfk_5` FOREIGN KEY (`guidance_assessed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `enrollments_ibfk_6` FOREIGN KEY (`guidance_approved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `enrollment_documents`
--
ALTER TABLE `enrollment_documents`
  ADD CONSTRAINT `enrollment_documents_ibfk_1` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`enrollment_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `enrollment_documents_ibfk_2` FOREIGN KEY (`verified_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `grades`
--
ALTER TABLE `grades`
  ADD CONSTRAINT `grades_ibfk_1` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`enrollment_id`),
  ADD CONSTRAINT `grades_ibfk_2` FOREIGN KEY (`section_subject_id`) REFERENCES `section_subjects` (`section_subject_id`),
  ADD CONSTRAINT `grades_ibfk_3` FOREIGN KEY (`encoded_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `grade_correction_requests`
--
ALTER TABLE `grade_correction_requests`
  ADD CONSTRAINT `grade_correction_requests_ibfk_1` FOREIGN KEY (`grade_id`) REFERENCES `grades` (`grade_id`),
  ADD CONSTRAINT `grade_correction_requests_ibfk_2` FOREIGN KEY (`requested_by`) REFERENCES `users` (`user_id`),
  ADD CONSTRAINT `grade_correction_requests_ibfk_3` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `grade_period_locks`
--
ALTER TABLE `grade_period_locks`
  ADD CONSTRAINT `grade_period_locks_ibfk_1` FOREIGN KEY (`section_subject_id`) REFERENCES `section_subjects` (`section_subject_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `grade_period_locks_ibfk_2` FOREIGN KEY (`locked_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `grading_schedules`
--
ALTER TABLE `grading_schedules`
  ADD CONSTRAINT `grading_schedules_ibfk_1` FOREIGN KEY (`school_year_id`) REFERENCES `school_years` (`school_year_id`);

--
-- Constraints for table `guidance_records`
--
ALTER TABLE `guidance_records`
  ADD CONSTRAINT `guidance_records_ibfk_1` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`enrollment_id`),
  ADD CONSTRAINT `guidance_records_ibfk_2` FOREIGN KEY (`assessed_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `learner_movements`
--
ALTER TABLE `learner_movements`
  ADD CONSTRAINT `fk_movement_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`enrollment_id`);

--
-- Constraints for table `official_daily_attendance`
--
ALTER TABLE `official_daily_attendance`
  ADD CONSTRAINT `fk_official_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`enrollment_id`);

--
-- Constraints for table `password_reset_requests`
--
ALTER TABLE `password_reset_requests`
  ADD CONSTRAINT `password_reset_requests_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `password_reset_requests_ibfk_2` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `scholarship_applications`
--
ALTER TABLE `scholarship_applications`
  ADD CONSTRAINT `fk_scholarship_applications_program` FOREIGN KEY (`program_id`) REFERENCES `scholarship_programs` (`program_id`);

--
-- Constraints for table `scholarship_application_documents`
--
ALTER TABLE `scholarship_application_documents`
  ADD CONSTRAINT `fk_scholarship_documents_application` FOREIGN KEY (`application_id`) REFERENCES `scholarship_applications` (`application_id`) ON DELETE CASCADE;

--
-- Constraints for table `scholarship_awards`
--
ALTER TABLE `scholarship_awards`
  ADD CONSTRAINT `fk_scholarship_awards_application` FOREIGN KEY (`application_id`) REFERENCES `scholarship_applications` (`application_id`);

--
-- Constraints for table `scholarship_programs`
--
ALTER TABLE `scholarship_programs`
  ADD CONSTRAINT `fk_scholarship_programs_provider` FOREIGN KEY (`provider_id`) REFERENCES `scholarship_providers` (`provider_id`);

--
-- Constraints for table `section_subjects`
--
ALTER TABLE `section_subjects`
  ADD CONSTRAINT `section_subjects_ibfk_1` FOREIGN KEY (`section_id`) REFERENCES `class_sections` (`section_id`),
  ADD CONSTRAINT `section_subjects_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`),
  ADD CONSTRAINT `section_subjects_ibfk_3` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`teacher_id`) ON DELETE SET NULL;

--
-- Constraints for table `section_transfer_grade_history`
--
ALTER TABLE `section_transfer_grade_history`
  ADD CONSTRAINT `fk_transfer_grade_grade` FOREIGN KEY (`grade_id`) REFERENCES `grades` (`grade_id`),
  ADD CONSTRAINT `fk_transfer_grade_transfer` FOREIGN KEY (`transfer_id`) REFERENCES `section_transfer_history` (`transfer_id`) ON DELETE CASCADE;

--
-- Constraints for table `section_transfer_history`
--
ALTER TABLE `section_transfer_history`
  ADD CONSTRAINT `fk_transfer_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`enrollment_id`),
  ADD CONSTRAINT `fk_transfer_from_section` FOREIGN KEY (`from_section_id`) REFERENCES `class_sections` (`section_id`),
  ADD CONSTRAINT `fk_transfer_to_section` FOREIGN KEY (`to_section_id`) REFERENCES `class_sections` (`section_id`),
  ADD CONSTRAINT `fk_transfer_user` FOREIGN KEY (`transferred_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `staff_profiles`
--
ALTER TABLE `staff_profiles`
  ADD CONSTRAINT `staff_profiles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `students_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `student_electives`
--
ALTER TABLE `student_electives`
  ADD CONSTRAINT `student_electives_ibfk_1` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`enrollment_id`),
  ADD CONSTRAINT `student_electives_ibfk_2` FOREIGN KEY (`section_subject_id`) REFERENCES `section_subjects` (`section_subject_id`);

--
-- Constraints for table `student_registration_applications`
--
ALTER TABLE `student_registration_applications`
  ADD CONSTRAINT `student_registration_applications_ibfk_1` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `subject_elective_clusters`
--
ALTER TABLE `subject_elective_clusters`
  ADD CONSTRAINT `subject_elective_clusters_ibfk_1` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`),
  ADD CONSTRAINT `subject_elective_clusters_ibfk_2` FOREIGN KEY (`cluster_id`) REFERENCES `elective_clusters` (`cluster_id`);

--
-- Constraints for table `teachers`
--
ALTER TABLE `teachers`
  ADD CONSTRAINT `teachers_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `teacher_subjects`
--
ALTER TABLE `teacher_subjects`
  ADD CONSTRAINT `fk_teacher_subjects_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_teacher_subjects_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`teacher_id`) ON DELETE CASCADE;

--
-- Constraints for table `tle_groups`
--
ALTER TABLE `tle_groups`
  ADD CONSTRAINT `tle_groups_ibfk_1` FOREIGN KEY (`section_id`) REFERENCES `class_sections` (`section_id`);

--
-- Constraints for table `tle_group_members`
--
ALTER TABLE `tle_group_members`
  ADD CONSTRAINT `tle_group_members_ibfk_1` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`enrollment_id`),
  ADD CONSTRAINT `tle_group_members_ibfk_2` FOREIGN KEY (`group_id`) REFERENCES `tle_groups` (`group_id`);

--
-- Constraints for table `tle_group_rotations`
--
ALTER TABLE `tle_group_rotations`
  ADD CONSTRAINT `tle_group_rotations_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `tle_groups` (`group_id`),
  ADD CONSTRAINT `tle_group_rotations_ibfk_2` FOREIGN KEY (`component_id`) REFERENCES `tle_components` (`component_id`),
  ADD CONSTRAINT `tle_group_rotations_ibfk_3` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`teacher_id`);

--
-- Constraints for table `tle_term_grades`
--
ALTER TABLE `tle_term_grades`
  ADD CONSTRAINT `tle_term_grades_ibfk_1` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`enrollment_id`),
  ADD CONSTRAINT `tle_term_grades_ibfk_2` FOREIGN KEY (`rotation_id`) REFERENCES `tle_group_rotations` (`rotation_id`),
  ADD CONSTRAINT `tle_term_grades_ibfk_3` FOREIGN KEY (`encoded_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `user_notifications`
--
ALTER TABLE `user_notifications`
  ADD CONSTRAINT `user_notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

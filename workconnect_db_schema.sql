-- ============================================================================
-- WorkConnect Database Schema
-- Job Portal for Valenzuela City
-- ============================================================================
-- Complete database backup for recovery after accidental deletion
-- Created: April 29, 2026
-- Updated: August 10, 2026 (added jobseeker_profiles.certifications)
-- ============================================================================

-- Drop existing database if it exists (optional - comment out if you want to preserve data)
-- DROP DATABASE IF EXISTS `workconnect_db`;

-- Create database
CREATE DATABASE IF NOT EXISTS `workconnect_db`;
USE `workconnect_db`;

-- ============================================================================
-- TABLE 1: users (Core Authentication & User Management)
-- ============================================================================
CREATE TABLE `users` (
  `id` INT PRIMARY KEY AUTO_INCREMENT COMMENT 'User identifier',
  `email` VARCHAR(255) UNIQUE NOT NULL COMMENT 'Login credential',
  `password` VARCHAR(255) NOT NULL COMMENT 'bcrypt hashed password',
  `first_name` VARCHAR(100) COMMENT 'Jobseeker first name',
  `last_name` VARCHAR(100) COMMENT 'Jobseeker last name',
  `company_name` VARCHAR(255) COMMENT 'Employer display name',
  `role` ENUM('jobseeker', 'employer', 'admin') NOT NULL DEFAULT 'jobseeker' COMMENT 'User role for access control',
  `is_verified` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Email verification status',
  `account_status` VARCHAR(50) NOT NULL DEFAULT 'active' COMMENT 'active, suspended, banned',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Registration date',
  
  INDEX `idx_email` (`email`),
  INDEX `idx_role` (`role`),
  INDEX `idx_account_status` (`account_status`),
  INDEX `idx_is_verified` (`is_verified`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE 2: jobseeker_profiles (Jobseeker Detailed Profile)
-- ============================================================================
CREATE TABLE `jobseeker_profiles` (
  `user_id` INT PRIMARY KEY COMMENT 'FK to users.id',
  `phone` VARCHAR(20) NOT NULL COMMENT 'Contact number',
  `education` VARCHAR(255) COMMENT 'Highest educational attainment',
  `experience` TEXT COMMENT 'Work/internship history',
  `skills` TEXT COMMENT 'Comma-separated technical skills',
  `certifications` TEXT NULL COMMENT 'Certifications/credentials earned',
  `preferred_industry` VARCHAR(100) COMMENT 'Targeted industry for job notifications',
  `employment_status` VARCHAR(100) NOT NULL DEFAULT 'Unemployed' COMMENT 'Unemployed, Employed (Full-Time), Employed (Part-Time/Contract)',
  `cv_path` VARCHAR(255) COMMENT 'Path to uploaded resume',
  `profile_picture` VARCHAR(255) COMMENT 'Path to profile photo',
  
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  INDEX `idx_employment_status` (`employment_status`),
  INDEX `idx_preferred_industry` (`preferred_industry`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE 3: employer_profiles (Employer Company Details)
-- ============================================================================
CREATE TABLE `employer_profiles` (
  `user_id` INT PRIMARY KEY COMMENT 'FK to users.id',
  `company_name` VARCHAR(255) NOT NULL COMMENT 'Legal company name',
  `company_description` TEXT COMMENT 'About the company',
  `website` VARCHAR(255) COMMENT 'Company website URL',
  `logo_path` VARCHAR(255) COMMENT 'Path to company logo',
  `dti_sec_doc` VARCHAR(255) NOT NULL COMMENT 'DTI/SEC registration document',
  `mayors_permit_doc` VARCHAR(255) NOT NULL COMMENT 'Business permit document',
  `bir_doc` VARCHAR(255) NOT NULL COMMENT 'Tax registration document',
  
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE 4: jobs (Job Postings)
-- ============================================================================
CREATE TABLE `jobs` (
  `id` INT PRIMARY KEY AUTO_INCREMENT COMMENT 'Job identifier',
  `employer_id` INT NOT NULL COMMENT 'FK to users.id - job owner',
  `title` VARCHAR(255) NOT NULL COMMENT 'Job title',
  `category` VARCHAR(100) NOT NULL COMMENT 'Industry category',
  `description` TEXT NOT NULL COMMENT 'Full job description',
  `requirements` TEXT NOT NULL COMMENT 'Comma-separated required skills',
  `location` VARCHAR(255) NOT NULL COMMENT 'Job location',
  `type` VARCHAR(50) NOT NULL COMMENT 'Full-Time, Part-Time, Contract, Internship',
  `salary` VARCHAR(100) COMMENT 'Salary range',
  `is_archived` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0=active, 1=archived',
  `status` VARCHAR(50) NOT NULL DEFAULT 'active' COMMENT 'active/inactive',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Posted date',
  
  FOREIGN KEY (`employer_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  INDEX `idx_employer_id` (`employer_id`),
  INDEX `idx_is_archived` (`is_archived`),
  INDEX `idx_status` (`status`),
  INDEX `idx_category` (`category`),
  INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE 5: applications (Job Applications)
-- ============================================================================
CREATE TABLE `applications` (
  `id` INT PRIMARY KEY AUTO_INCREMENT COMMENT 'Application ID',
  `job_id` INT NOT NULL COMMENT 'FK to jobs.id - applied-to job',
  `jobseeker_id` INT NOT NULL COMMENT 'FK to users.id - applicant',
  `cover_letter` TEXT NOT NULL COMMENT 'Application letter',
  `application_resume_path` VARCHAR(255) COMMENT 'Application-specific resume path',
  `status` VARCHAR(50) NOT NULL DEFAULT 'Pending' COMMENT 'Pending, Under Review, Shortlisted, Hired, Rejected, Resigned',
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Application date',
  s
  FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`jobseeker_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `unique_application` (`jobseeker_id`, `job_id`),
  INDEX `idx_job_id` (`job_id`),
  INDEX `idx_jobseeker_id` (`jobseeker_id`),
  INDEX `idx_status` (`status`),
  INDEX `idx_applied_at` (`applied_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE 6: messages (In-App Messaging)
-- ============================================================================
CREATE TABLE `messages` (
  `id` INT PRIMARY KEY AUTO_INCREMENT COMMENT 'Message ID',
  `sender_id` INT NOT NULL COMMENT 'FK to users.id - who sent',
  `receiver_id` INT NOT NULL COMMENT 'FK to users.id - who receives',
  `message_body` TEXT NOT NULL COMMENT 'Message content',
  `is_read` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Read status',
  `sent_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Sent date',
  
  FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`receiver_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  INDEX `idx_sender_id` (`sender_id`),
  INDEX `idx_receiver_id` (`receiver_id`),
  INDEX `idx_is_read` (`is_read`),
  INDEX `idx_sent_at` (`sent_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE 7: reports (Moderation & Appeals System)
-- ============================================================================
CREATE TABLE `reports` (
  `id` INT PRIMARY KEY AUTO_INCREMENT COMMENT 'Report ticket ID',
  `reporter_id` INT NOT NULL COMMENT 'FK to users.id - who filed report',
  `reported_type` VARCHAR(50) NOT NULL COMMENT 'Bug, Jobseeker, Employer, Job',
  `reported_id` INT COMMENT 'Target entity ID (user or job)',
  `reason` TEXT NOT NULL COMMENT 'Complaint/issue details',
  `status` VARCHAR(50) NOT NULL DEFAULT 'Pending' COMMENT 'Pending, Resolved, Dismissed',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Report date',
  
  FOREIGN KEY (`reporter_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  INDEX `idx_reporter_id` (`reporter_id`),
  INDEX `idx_reported_type` (`reported_type`),
  INDEX `idx_reported_id` (`reported_id`),
  INDEX `idx_status` (`status`),
  INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE 8: saved_jobs (Bookmark/Watchlist)
-- ============================================================================
CREATE TABLE `saved_jobs` (
  `jobseeker_id` INT NOT NULL COMMENT 'FK to users.id',
  `job_id` INT NOT NULL COMMENT 'FK to jobs.id',
  `saved_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Bookmark date',
  
  PRIMARY KEY (`jobseeker_id`, `job_id`),
  FOREIGN KEY (`jobseeker_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE CASCADE,
  INDEX `idx_jobseeker_id` (`jobseeker_id`),
  INDEX `idx_job_id` (`job_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SAMPLE DATA (Optional - uncomment to populate with test data)
-- ============================================================================

-- Sample Admin User
-- INSERT INTO `users` (`email`, `password`, `first_name`, `last_name`, `role`, `is_verified`, `account_status`) 
-- VALUES ('admin@workconnect.com', '$2y$10$...', 'Admin', 'User', 'admin', 1, 'active');

-- Sample Employer
-- INSERT INTO `users` (`email`, `password`, `company_name`, `role`, `is_verified`, `account_status`) 
-- VALUES ('employer@company.com', '$2y$10$...', 'Tech Company Inc.', 'employer', 1, 'active');

-- Sample Jobseeker
-- INSERT INTO `users` (`email`, `password`, `first_name`, `last_name`, `role`, `is_verified`, `account_status`) 
-- VALUES ('jobseeker@example.com', '$2y$10$...', 'John', 'Doe', 'jobseeker', 1, 'active');

-- ============================================================================
-- MIGRATION LOG
-- ============================================================================
-- 2026-08-10: Added `certifications` column to `jobseeker_profiles`
-- Run this against an existing/live database instead of recreating tables:
--
-- ALTER TABLE `jobseeker_profiles` ADD COLUMN `certifications` TEXT NULL AFTER `skills`;
--
-- ============================================================================
-- END OF SCHEMA
-- ============================================================================
-- Notes:
-- 1. All passwords should be hashed using bcrypt with PASSWORD_DEFAULT
-- 2. File upload directories must be created: /uploads/resumes/, /uploads/profile_pictures/, 
--    /uploads/employer_documents/, /uploads/application_resumes/
-- 3. InnoDB engine ensures referential integrity with foreign keys
-- 4. UTF8MB4 collation supports full Unicode including emojis
-- 5. Indexes optimize common query patterns for performance
-- ============================================================================
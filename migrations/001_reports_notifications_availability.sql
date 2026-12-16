-- ------------------------------------------------------------------
-- Migration 001: reports, cancellation notifications, doctor availability
--
-- Safe to run on an existing `edoc` database: it only ADDS tables
-- (CREATE TABLE IF NOT EXISTS) and never changes or deletes existing data.
--
-- How to run (XAMPP):
--   phpMyAdmin -> select database `edoc` -> Import -> choose this file -> Go
-- or from a terminal:
--   C:\xampp\mysql\bin\mysql.exe -uroot edoc < migrations\001_reports_notifications_availability.sql
-- ------------------------------------------------------------------

-- In-app notifications shown to doctors and patients
-- (e.g. "Your appointment was cancelled by the doctor").
CREATE TABLE IF NOT EXISTS `notification` (
  `nid` int(11) NOT NULL AUTO_INCREMENT,
  `recipient_email` varchar(255) NOT NULL,
  `recipient_type` char(1) NOT NULL,          -- 'd' = doctor, 'p' = patient
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`nid`),
  KEY `recipient` (`recipient_email`, `is_read`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- History of cancelled appointments. The appointment row itself is deleted
-- on cancellation, so this keeps the record for the admin report.
CREATE TABLE IF NOT EXISTS `cancellation_log` (
  `cid` int(11) NOT NULL AUTO_INCREMENT,
  `appoid` int(11) NOT NULL,
  `pid` int(11) DEFAULT NULL,
  `docid` int(11) DEFAULT NULL,
  `scheduleid` int(11) DEFAULT NULL,
  `session_title` varchar(255) DEFAULT NULL,
  `scheduledate` date DEFAULT NULL,
  `scheduletime` time DEFAULT NULL,
  `apponum` int(3) DEFAULT NULL,
  `cancelled_by` char(1) NOT NULL,            -- 'a' = admin, 'd' = doctor, 'p' = patient
  `cancelled_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`cid`),
  KEY `docid` (`docid`),
  KEY `scheduledate` (`scheduledate`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- Weekly availability timetable for each doctor (one row per weekday).
CREATE TABLE IF NOT EXISTS `doctor_availability` (
  `avid` int(11) NOT NULL AUTO_INCREMENT,
  `docid` int(11) NOT NULL,
  `day_of_week` tinyint(1) NOT NULL,          -- 1 = Monday ... 7 = Sunday
  `is_available` tinyint(1) NOT NULL DEFAULT 0,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  PRIMARY KEY (`avid`),
  UNIQUE KEY `doc_day` (`docid`, `day_of_week`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

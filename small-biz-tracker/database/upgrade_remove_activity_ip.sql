-- Remove unused IP address collection from an existing database.
USE small_biz_tracker;
ALTER TABLE activity_logs DROP COLUMN ip_address;

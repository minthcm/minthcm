-- Migration: remove Google Calendar synchronization leftovers (#188326).
--
-- 4.3.4 drops Google Calendar sync (SuiteCRM 7.15 replaced GoogleSync with CalendarSync,
-- which MintHCM does not take over). The code is gone, so on upgraded instances:
--   - schedulers running function::syncGoogleCalendar (and their queued jobs) would try to
--     call a non-existent function,
--   - GoogleSync user preferences and meetings.gsync_* columns are dead data.
--
-- Idempotent: safe to re-run after an interrupted upgrade.

UPDATE schedulers
SET deleted = 1, status = 'Inactive', date_modified = UTC_TIMESTAMP()
WHERE job = 'function::syncGoogleCalendar' AND deleted = 0;

UPDATE job_queue
SET deleted = 1, date_modified = UTC_TIMESTAMP()
WHERE target = 'function::syncGoogleCalendar' AND deleted = 0;

DELETE FROM user_preferences
WHERE category = 'GoogleSync';

-- MySQL 8.0 has no DROP COLUMN IF EXISTS - check information_schema first.
SET @col_exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'meetings' AND COLUMN_NAME = 'gsync_id'
);
SET @sql := IF(@col_exists > 0, 'ALTER TABLE meetings DROP COLUMN gsync_id', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'meetings' AND COLUMN_NAME = 'gsync_lastsync'
);
SET @sql := IF(@col_exists > 0, 'ALTER TABLE meetings DROP COLUMN gsync_lastsync', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

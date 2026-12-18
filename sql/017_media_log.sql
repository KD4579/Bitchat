-- What happens when people are asked for the microphone/camera, and errors in calls (both sides).
-- Written by xhr/bc_media_log.php, read by admin-panel/pages/call-problems. Rows older than 30 days are removed by the handler.
CREATE TABLE IF NOT EXISTS Wo_Bc_Media_Log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL DEFAULT 0,
  time INT UNSIGNED NOT NULL DEFAULT 0,
  kind VARCHAR(16) NOT NULL DEFAULT '',
  event VARCHAR(32) NOT NULL DEFAULT '',
  result VARCHAR(40) NOT NULL DEFAULT '',
  side VARCHAR(10) NOT NULL DEFAULT '',
  wherein VARCHAR(10) NOT NULL DEFAULT '',
  device VARCHAR(40) NOT NULL DEFAULT '',
  detail VARCHAR(255) NOT NULL DEFAULT '',
  KEY time_idx (time),
  KEY user_time (user_id, time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

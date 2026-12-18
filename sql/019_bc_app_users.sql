-- Who uses the Android app, and which version (filled by Bc_TrackAppUser, read by tools/app_release.php)
CREATE TABLE IF NOT EXISTS Wo_Bc_App_Users (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  version VARCHAR(16) NOT NULL DEFAULT '',
  first_seen INT UNSIGNED NOT NULL DEFAULT 0,
  last_seen INT UNSIGNED NOT NULL DEFAULT 0,
  KEY idx_version (version),
  KEY idx_last_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

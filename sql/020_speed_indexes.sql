-- Speed: follower counts (the most expensive query overall) and per-user post counts by type
-- Both are online in MySQL 8 (no table lock for reads/writes).
ALTER TABLE Wo_Followers ADD INDEX idx_following_active (following_id, active), ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE Wo_Posts ADD INDEX idx_user_posttype (user_id, postType), ALGORITHM=INPLACE, LOCK=NONE;

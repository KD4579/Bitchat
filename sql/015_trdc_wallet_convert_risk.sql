-- 2026-12-18: one TRDC wallet, USDT/BNB -> TRDC conversion, withdrawal risk filter
-- Safe to run more than once.

CREATE TABLE IF NOT EXISTS `Wo_TRDC_Conversions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `from_token` varchar(10) NOT NULL,
  `from_amount` decimal(24,8) NOT NULL,
  `token_usd` decimal(24,10) NOT NULL,
  `trdc_usd` decimal(24,12) NOT NULL,
  `usd_value` decimal(20,6) NOT NULL,
  `fee_percent` decimal(5,2) NOT NULL DEFAULT '0.00',
  `trdc_amount` decimal(30,8) NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_created` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Risk columns on withdrawal claims (MySQL 8 has no ADD COLUMN IF NOT EXISTS: guarded below)
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Wo_TRDC_Withdrawals' AND COLUMN_NAME = 'risk_score');
SET @s := IF(@c = 0, 'ALTER TABLE `Wo_TRDC_Withdrawals` ADD COLUMN `risk_score` tinyint unsigned NOT NULL DEFAULT 0 AFTER `status`, ADD COLUMN `risk_flags` text NULL AFTER `risk_score`, ADD KEY `idx_status_risk` (`status`,`risk_score`)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

INSERT INTO `Wo_Config` (`name`, `value`)
SELECT * FROM (
  SELECT 'trdc_convert_enabled' AS n, '1' AS v UNION ALL
  SELECT 'trdc_convert_fee_percent', '1' UNION ALL
  SELECT 'trdc_convert_min_usd', '1' UNION ALL
  SELECT 'trdc_convert_max_usd_day', '1000' UNION ALL
  SELECT 'trdc_withdrawal_auto_approve', '0' UNION ALL
  SELECT 'trdc_withdrawal_auto_max', '1000' UNION ALL
  SELECT 'trdc_risk_min_account_days', '7' UNION ALL
  SELECT 'trdc_risk_cluster_seconds', '120' UNION ALL
  SELECT 'trdc_risk_cluster_min', '3' UNION ALL
  SELECT 'trdc_risk_shared_ip_min', '2' UNION ALL
  SELECT 'trdc_risk_large_amount', '10000' UNION ALL
  SELECT 'trdc_risk_referrals_week', '5'
) t
WHERE NOT EXISTS (SELECT 1 FROM `Wo_Config` c WHERE c.`name` = t.n);

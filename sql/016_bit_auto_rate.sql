-- 2026-12-18: automatic BIT rate that follows the TRDC price. Safe to run more than once.
CREATE TABLE IF NOT EXISTS `Wo_TRDC_Price_Samples` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `price` decimal(24,12) NOT NULL,
  `source` varchar(30) NOT NULL DEFAULT '',
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `Wo_BIT_Rate_Log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `old_rate` decimal(14,2) NOT NULL,
  `new_rate` decimal(14,2) NOT NULL,
  `avg_price` decimal(24,12) NOT NULL,
  `samples` int unsigned NOT NULL DEFAULT 0,
  `note` varchar(100) NOT NULL DEFAULT '',
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `Wo_Config` (`name`, `value`)
SELECT * FROM (
  SELECT 'bit_auto_rate' AS n, '1' AS v UNION ALL
  SELECT 'bit_usd_target', '0.000001' UNION ALL
  SELECT 'bit_rate_min', '10' UNION ALL
  SELECT 'bit_rate_max', '100000' UNION ALL
  SELECT 'bit_rate_max_change_pct', '25' UNION ALL
  SELECT 'bit_rate_reference', '100' UNION ALL
  SELECT 'bit_rate_last_update', '0'
) t
WHERE NOT EXISTS (SELECT 1 FROM `Wo_Config` c WHERE c.`name` = t.n);

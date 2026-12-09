-- Replay protection for payment gateway callbacks (see Wo_ClaimPaymentTxn).
CREATE TABLE IF NOT EXISTS `Wo_Payment_Txn_Claims` (
  `gateway` VARCHAR(32) NOT NULL,
  `txn_id` VARCHAR(128) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `created` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`gateway`, `txn_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

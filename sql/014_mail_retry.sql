-- Full mailboxes are tried again later (functions_bc_mail_rules.php)
ALTER TABLE `Wo_Mail_Campaign_Queue`
  ADD COLUMN `tries` tinyint unsigned NOT NULL DEFAULT '0',
  ADD COLUMN `retry_at` int unsigned NOT NULL DEFAULT '0';

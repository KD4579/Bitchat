-- 2026-12-18: a claim the sender refunded gets its own status, so the admin page can never
-- approve or refund it a second time (it used to share 'failed' with never-refunded claims).
ALTER TABLE `Wo_TRDC_Withdrawals`
  MODIFY `status` enum('pending','approved','processing','completed','failed','cancelled','refunded') NOT NULL DEFAULT 'pending';

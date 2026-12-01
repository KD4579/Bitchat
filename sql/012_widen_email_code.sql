-- Codes saved in Wo_Users.email_code are up to 64 characters (SHA-256 hashes and reset or
-- activation tokens). At VARCHAR(32) they were silently cut in half, so password reset,
-- account activation, login codes and email-change codes could never match.
-- Applied to the live database on 2026-12-01.
ALTER TABLE Wo_Users MODIFY email_code VARCHAR(128) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL DEFAULT '';

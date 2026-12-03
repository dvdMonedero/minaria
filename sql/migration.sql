-- Run this once in the same MySQL database as Minaria.
-- Adds email verification fields to aa_usuario; does not create user tables.
ALTER TABLE aa_usuario
  ADD COLUMN verification_token_hash CHAR(64) NULL,
  ADD COLUMN verification_expires_at DATETIME NULL;

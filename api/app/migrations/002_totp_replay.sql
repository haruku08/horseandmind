-- TOTP replay protection: the last accepted 30-second step per user; codes at or before it are refused.
ALTER TABLE users ADD COLUMN totp_last_step BIGINT NOT NULL DEFAULT -1;

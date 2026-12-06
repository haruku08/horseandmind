-- Rundmails: who gets it. NULL = all contacts; else JSON list of contact ids picked in the CRM.
ALTER TABLE mailings ADD COLUMN audience TEXT NULL

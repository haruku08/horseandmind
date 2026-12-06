-- Rundmails (info mails to all contacts, e.g. the move to the Svevatoka Hof, Dec 2026): one row per mail,
-- one outbox row per recipient (kind 'mailing'), sent throttled by jobs/send-mail.php.
CREATE TABLE mailings (
  id {{id}},
  subject VARCHAR(250) NOT NULL,
  preheader VARCHAR(250) NOT NULL DEFAULT '',
  body TEXT NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  recipients INTEGER NOT NULL DEFAULT 0,
  test_sent_at VARCHAR(20) NULL,
  queued_at VARCHAR(20) NULL,
  created_by {{ref}} NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT mailings_user FOREIGN KEY (created_by) REFERENCES users (id)
) {{table}};

ALTER TABLE mail_outbox ADD COLUMN mailing_id {{ref}} NULL;
ALTER TABLE mail_outbox ADD COLUMN contact_id {{ref}} NULL;
CREATE INDEX mail_outbox_mailing ON mail_outbox (mailing_id, status);
CREATE INDEX mail_outbox_contact ON mail_outbox (contact_id)

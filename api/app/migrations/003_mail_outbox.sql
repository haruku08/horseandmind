-- Outbox for emails (notifications V1): rows are written in the same transaction as the booking,
-- then sent right after the commit; jobs/send-mail.php retries what is still pending.
CREATE TABLE mail_outbox (
  id {{id}},
  kind VARCHAR(30) NOT NULL,
  booking_id {{ref}} NULL,
  to_email VARCHAR(190) NOT NULL,
  to_name VARCHAR(200) NOT NULL DEFAULT '',
  reply_to VARCHAR(190) NOT NULL DEFAULT '',
  subject VARCHAR(250) NOT NULL,
  body_text TEXT NOT NULL,
  body_html TEXT NOT NULL,
  attachments TEXT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'pending',
  attempts INTEGER NOT NULL DEFAULT 0,
  next_at VARCHAR(20) NOT NULL,
  last_error VARCHAR(500) NULL,
  sent_at VARCHAR(20) NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT mail_outbox_booking FOREIGN KEY (booking_id) REFERENCES bookings (id)
) {{table}};

CREATE INDEX mail_outbox_due ON mail_outbox (status, next_at);

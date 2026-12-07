-- «Passwort vergessen?» on the CRM login: one-time link by e-mail, valid 1 hour. Only a hash of the token is stored.
-- Setting the new password also needs the current code from the authenticator app.
CREATE TABLE password_resets (
  id {{id}},
  user_id {{ref}} NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at VARCHAR(20) NOT NULL,
  used_at VARCHAR(20) NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT password_resets_token UNIQUE (token_hash),
  CONSTRAINT password_resets_user FOREIGN KEY (user_id) REFERENCES users (id)
) {{table}};

-- Invitations to the CRM (Konto → Zugänge): one-time link by e-mail, valid 7 days. Only a hash of the token is stored.
CREATE TABLE invitations (
  id {{id}},
  email VARCHAR(190) NOT NULL,
  name VARCHAR(100) NOT NULL DEFAULT '',
  token_hash CHAR(64) NOT NULL,
  invited_by {{ref}} NULL,
  expires_at VARCHAR(20) NOT NULL,
  accepted_at VARCHAR(20) NULL,
  revoked_at VARCHAR(20) NULL,
  user_id {{ref}} NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT invitations_token UNIQUE (token_hash),
  CONSTRAINT invitations_by FOREIGN KEY (invited_by) REFERENCES users (id),
  CONSTRAINT invitations_user FOREIGN KEY (user_id) REFERENCES users (id)
) {{table}};

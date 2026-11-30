-- Initial schema (spec/SPEC-backend-core.md → Data model).
-- Portable SQL: {{id}}, {{ref}}, {{table}} are replaced per database by Db::sql().
-- Timestamps are ISO strings: created_at/updated_at in UTC, appointment start in Swiss local time.

CREATE TABLE contacts (
  id {{id}},
  first_name VARCHAR(100) NOT NULL DEFAULT '',
  last_name VARCHAR(100) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(40) NOT NULL DEFAULT '',
  street VARCHAR(150) NOT NULL DEFAULT '',
  zip VARCHAR(10) NOT NULL DEFAULT '',
  city VARCHAR(100) NOT NULL DEFAULT '',
  source VARCHAR(60) NOT NULL DEFAULT '',
  zoho_id VARCHAR(40) NULL,
  bexio_contact_id VARCHAR(40) NULL,
  deleted_at VARCHAR(20) NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT contacts_email UNIQUE (email)
) {{table}};

CREATE TABLE children (
  id {{id}},
  contact_id {{ref}} NOT NULL,
  name VARCHAR(100) NOT NULL,
  birth_year INTEGER NULL,
  notes TEXT NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT children_contact FOREIGN KEY (contact_id) REFERENCES contacts (id)
) {{table}};

CREATE TABLE offers (
  id {{id}},
  slug VARCHAR(80) NOT NULL,
  type VARCHAR(10) NOT NULL,
  title VARCHAR(150) NOT NULL,
  camp VARCHAR(80) NOT NULL DEFAULT '',
  date_from VARCHAR(10) NULL,
  date_to VARCHAR(10) NULL,
  weekday INTEGER NULL,
  time_from VARCHAR(5) NULL,
  time_to VARCHAR(5) NULL,
  seats INTEGER NULL,
  price_chf INTEGER NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'auto',
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT offers_slug UNIQUE (slug)
) {{table}};

CREATE TABLE bookings (
  id {{id}},
  contact_id {{ref}} NOT NULL,
  kind VARCHAR(12) NOT NULL,
  offer_id {{ref}} NULL,
  service VARCHAR(40) NULL,
  start VARCHAR(16) NULL,
  status VARCHAR(15) NOT NULL DEFAULT 'neu',
  waitlist INTEGER NOT NULL DEFAULT 0,
  source VARCHAR(60) NOT NULL DEFAULT '',
  message TEXT NULL,
  details TEXT NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT bookings_contact FOREIGN KEY (contact_id) REFERENCES contacts (id),
  CONSTRAINT bookings_offer FOREIGN KEY (offer_id) REFERENCES offers (id)
) {{table}};

CREATE INDEX bookings_start ON bookings (start);

CREATE TABLE booking_children (
  booking_id {{ref}} NOT NULL,
  child_id {{ref}} NOT NULL,
  age_at_booking INTEGER NULL,
  PRIMARY KEY (booking_id, child_id),
  CONSTRAINT bc_booking FOREIGN KEY (booking_id) REFERENCES bookings (id),
  CONSTRAINT bc_child FOREIGN KEY (child_id) REFERENCES children (id)
) {{table}};

CREATE TABLE notes (
  id {{id}},
  booking_id {{ref}} NULL,
  contact_id {{ref}} NULL,
  user_id {{ref}} NULL,
  text TEXT NOT NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT notes_booking FOREIGN KEY (booking_id) REFERENCES bookings (id),
  CONSTRAINT notes_contact FOREIGN KEY (contact_id) REFERENCES contacts (id)
) {{table}};

CREATE TABLE availability (
  id {{id}},
  weekday INTEGER NOT NULL,
  time_from VARCHAR(5) NOT NULL,
  time_to VARCHAR(5) NOT NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL
) {{table}};

CREATE TABLE blocked_days (
  id {{id}},
  day VARCHAR(10) NOT NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT blocked_days_day UNIQUE (day)
) {{table}};

CREATE TABLE consents (
  id {{id}},
  contact_id {{ref}} NOT NULL,
  type VARCHAR(20) NOT NULL,
  given_at VARCHAR(20) NOT NULL,
  withdrawn_at VARCHAR(20) NULL,
  double_opt_in_at VARCHAR(20) NULL,
  source VARCHAR(60) NOT NULL DEFAULT '',
  ip_hash VARCHAR(64) NOT NULL DEFAULT '',
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT consents_contact FOREIGN KEY (contact_id) REFERENCES contacts (id)
) {{table}};

CREATE TABLE users (
  id {{id}},
  email VARCHAR(190) NOT NULL,
  name VARCHAR(100) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL,
  totp_secret TEXT NULL,
  recovery_codes TEXT NULL,
  failed_logins INTEGER NOT NULL DEFAULT 0,
  locked_until VARCHAR(20) NULL,
  last_login_at VARCHAR(20) NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT users_email UNIQUE (email)
) {{table}};

CREATE TABLE sessions (
  id {{id}},
  token_hash VARCHAR(64) NOT NULL,
  user_id {{ref}} NOT NULL,
  csrf_token VARCHAR(64) NOT NULL,
  stage VARCHAR(10) NOT NULL DEFAULT 'full',
  ip_hash VARCHAR(64) NOT NULL DEFAULT '',
  last_seen_at VARCHAR(20) NOT NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT sessions_token UNIQUE (token_hash),
  CONSTRAINT sessions_user FOREIGN KEY (user_id) REFERENCES users (id)
) {{table}};

CREATE TABLE rate_limits (
  id {{id}},
  bucket VARCHAR(100) NOT NULL,
  window_start VARCHAR(20) NOT NULL,
  hits INTEGER NOT NULL DEFAULT 0,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT rate_limits_bucket UNIQUE (bucket)
) {{table}};

CREATE TABLE audit_log (
  id {{id}},
  user_id {{ref}} NULL,
  action VARCHAR(40) NOT NULL,
  entity VARCHAR(20) NOT NULL,
  entity_id VARCHAR(40) NOT NULL DEFAULT '',
  before_json TEXT NULL,
  after_json TEXT NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL
) {{table}};

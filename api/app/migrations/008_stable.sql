-- crm-structure step 4: own horses and boarding horses (Pensionäre). Boarding itself is a booking of kind «pension»
-- (owner = the booking's contact, monthly price = amount), so it shows in Buchungen and on the owner's contact.
CREATE TABLE horses (
  id {{id}},
  name VARCHAR(60) NOT NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'pension',
  owner_contact_id {{ref}} NULL,
  born_year INTEGER NULL,
  breed VARCHAR(60) NOT NULL DEFAULT '',
  notes TEXT NULL,
  active INTEGER NOT NULL DEFAULT 1,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT horses_owner FOREIGN KEY (owner_contact_id) REFERENCES contacts (id)
) {{table}};
ALTER TABLE bookings ADD COLUMN horse_id {{ref}} NULL;
ALTER TABLE bookings ADD COLUMN box VARCHAR(40) NULL;
ALTER TABLE bookings ADD COLUMN period_from VARCHAR(10) NULL;
ALTER TABLE bookings ADD COLUMN period_to VARCHAR(10) NULL;
ALTER TABLE tasks ADD COLUMN horse_id {{ref}} NULL;
-- Small settings store (key → value), first entry: places in the stable (owner 6 Dec 2026: 9).
CREATE TABLE settings (
  name VARCHAR(60) NOT NULL PRIMARY KEY,
  value VARCHAR(200) NOT NULL,
  updated_at VARCHAR(20) NOT NULL
) {{table}};
INSERT INTO settings (name, value, updated_at) VALUES ('stable_places', '9', '2026-12-06T00:00:00Z');
-- Our own horses (owner: Starlett and Zappa 15 Nov 2026, Icara 6 Dec 2026)
INSERT INTO horses (name, kind, created_at, updated_at) VALUES ('Starlett', 'eigen', '2026-12-06T00:00:00Z', '2026-12-06T00:00:00Z');
INSERT INTO horses (name, kind, created_at, updated_at) VALUES ('Zappa', 'eigen', '2026-12-06T00:00:00Z', '2026-12-06T00:00:00Z');
INSERT INTO horses (name, kind, created_at, updated_at) VALUES ('Icara', 'eigen', '2026-12-06T00:00:00Z', '2026-12-06T00:00:00Z')

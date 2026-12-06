-- crm-structure step 1: team members (with or without a CRM login) and to-dos with due dates.
CREATE TABLE team_members (
  id {{id}},
  name VARCHAR(100) NOT NULL,
  role VARCHAR(60) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  notes TEXT NULL,
  active INTEGER NOT NULL DEFAULT 1,
  user_id {{ref}} NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT team_members_user UNIQUE (user_id),
  CONSTRAINT team_members_user_fk FOREIGN KEY (user_id) REFERENCES users (id)
) {{table}};

CREATE TABLE tasks (
  id {{id}},
  title VARCHAR(200) NOT NULL,
  type VARCHAR(12) NOT NULL DEFAULT 'aufgabe',
  due_date VARCHAR(10) NOT NULL,
  due_time VARCHAR(5) NULL,
  done_at VARCHAR(20) NULL,
  contact_id {{ref}} NULL,
  booking_id {{ref}} NULL,
  offer_id {{ref}} NULL,
  assignee_id {{ref}} NULL,
  notes TEXT NULL,
  created_by {{ref}} NULL,
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT tasks_contact FOREIGN KEY (contact_id) REFERENCES contacts (id),
  CONSTRAINT tasks_booking FOREIGN KEY (booking_id) REFERENCES bookings (id),
  CONSTRAINT tasks_offer FOREIGN KEY (offer_id) REFERENCES offers (id),
  CONSTRAINT tasks_assignee FOREIGN KEY (assignee_id) REFERENCES team_members (id)
) {{table}};

CREATE INDEX tasks_due ON tasks (done_at, due_date);

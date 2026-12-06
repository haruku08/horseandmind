-- crm-structure step 3: who looks after which camp / group (horses follow in step 4).
CREATE TABLE assignments (
  id {{id}},
  team_member_id {{ref}} NOT NULL,
  offer_id {{ref}} NULL,
  role VARCHAR(60) NOT NULL DEFAULT '',
  created_at VARCHAR(20) NOT NULL,
  updated_at VARCHAR(20) NOT NULL,
  CONSTRAINT assignments_member FOREIGN KEY (team_member_id) REFERENCES team_members (id),
  CONSTRAINT assignments_offer FOREIGN KEY (offer_id) REFERENCES offers (id)
) {{table}};

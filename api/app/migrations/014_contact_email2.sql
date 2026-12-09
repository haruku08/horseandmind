-- Second e-mail address per contact (owner, 9 Dec 2026: bexio and Zoho often have another address of the same person).
-- Forms and imports find the contact by either address; Rundmails and booking mails go to the main address only.
ALTER TABLE contacts ADD COLUMN email2 VARCHAR(190) NOT NULL DEFAULT '';
CREATE INDEX contacts_email2 ON contacts (email2)

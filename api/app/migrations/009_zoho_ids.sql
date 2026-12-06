-- zoho-import: keep the Zoho record id on bookings (contacts have zoho_id since 001) so a second run never duplicates.
ALTER TABLE bookings ADD COLUMN zoho_id VARCHAR(40) NULL;
CREATE INDEX bookings_zoho ON bookings (zoho_id);
CREATE INDEX contacts_zoho ON contacts (zoho_id)

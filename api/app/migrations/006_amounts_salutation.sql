-- crm-structure step 2: what a booking costs and whether it is paid (Zoho «Betrag» on deals), salutation on contacts (Zoho «Anrede»).
-- Amounts in Rappen (integer) – no rounding errors.
ALTER TABLE bookings ADD COLUMN amount_rp INTEGER NULL;
ALTER TABLE bookings ADD COLUMN paid_at VARCHAR(20) NULL;
ALTER TABLE contacts ADD COLUMN salutation VARCHAR(20) NOT NULL DEFAULT '';

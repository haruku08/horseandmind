-- Erstgespräch hours from Calendly (owner, 9 Dec 2026): Mo, Di, Do 14:00–17:00 → 15-minute calls starting 14:00 … 16:30.
-- Only when no hours are set yet; Manuela changes them in the CRM (Kalender → Verfügbarkeit).
INSERT INTO availability (weekday, time_from, time_to, created_at, updated_at)
SELECT d.w, '14:00', '17:00', '2026-12-09T12:00:00Z', '2026-12-09T12:00:00Z'
FROM (SELECT 1 AS w UNION ALL SELECT 2 UNION ALL SELECT 4) d
WHERE NOT EXISTS (SELECT 1 FROM availability);
